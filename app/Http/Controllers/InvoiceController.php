<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Exports\InvoiceItemsExport;
use App\Exports\InvoicesExport;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\InvoicePdfService;
use App\Support\ExcelDownload;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $invoices = $this->filteredQuery($request)
            ->latest('invoice_date')
            ->paginate(10)
            ->withQueryString();

        return view('invoices.index', ['invoices' => $invoices]);
    }

    public function export(Request $request): StreamedResponse
    {
        $invoices = $this->filteredQuery($request)
            ->orderBy('invoice_date')
            ->get();

        return ExcelDownload::stream(
            InvoicesExport::spreadsheet($invoices),
            'daftar-invoice-'.now()->format('Ymd-His').'.xlsx'
        );
    }

    public function create(): View
    {
        return view('invoices.create', [
            'customers' => Customer::orderBy('name')->get(),
            'categories' => ['Produk', 'Jasa', 'Lisensi', 'Konsultasi', 'Maintenance'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatedInvoiceData($request);

        $invoice = DB::transaction(function () use ($validated) {
            $invoiceDate = Carbon::parse($validated['invoice_date']);

            $invoice = Invoice::create([
                'customer_id' => $validated['customer_id'],
                'invoice_number' => $this->nextInvoiceNumber($invoiceDate),
                'tax_invoice_number' => $validated['tax_invoice_number'] ?? null,
                'ppn_rate' => $validated['ppn_rate'] ?? null,
                'invoice_date' => $validated['invoice_date'],
                'due_date' => $validated['due_date'],
                'status' => InvoiceStatus::UNPAID,
            ]);

            $subtotal = 0;
            $discount = 0;
            $tax = 0;

            foreach ($validated['items'] as $row) {
                $lineSubtotal = $row['quantity'] * $row['unit_price'];
                $lineDiscount = (float) ($row['discount_amount'] ?? 0);
                $lineTax = (float) ($row['tax_amount'] ?? 0);

                $invoice->items()->create([
                    'item_name' => $row['item_name'],
                    'category' => $row['category'] ?? null,
                    'quantity' => $row['quantity'],
                    'unit_price' => $row['unit_price'],
                    'discount_amount' => $lineDiscount,
                    'tax_amount' => $lineTax,
                    'total_price' => $lineSubtotal - $lineDiscount + $lineTax,
                ]);

                $subtotal += $lineSubtotal;
                $discount += $lineDiscount;
                $tax += $lineTax;
            }

            $invoice->update([
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'tax_amount' => $tax,
                'total_amount' => $subtotal - $discount + $tax,
            ]);

            return $invoice;
        });

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', "Invoice {$invoice->invoice_number} berhasil dibuat.");
    }

    public function show(Invoice $invoice): View
    {
        return view('invoices.show', [
            'invoice' => $invoice->load(['customer', 'items', 'payments.user']),
        ]);
    }

    public function edit(Invoice $invoice): View
    {
        return view('invoices.edit', [
            'invoice' => $invoice->load(['customer', 'items']),
            'customers' => Customer::orderBy('name')->get(),
            'categories' => ['Produk', 'Jasa', 'Lisensi', 'Konsultasi', 'Maintenance'],
        ]);
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $validated = $this->validatedInvoiceData($request);

        DB::transaction(function () use ($validated, $invoice): void {
            $invoice->update([
                'customer_id' => $validated['customer_id'],
                'tax_invoice_number' => $validated['tax_invoice_number'] ?? null,
                'ppn_rate' => $validated['ppn_rate'] ?? null,
                'invoice_date' => $validated['invoice_date'],
                'due_date' => $validated['due_date'],
            ]);

            $invoice->items()->delete();

            $subtotal = 0;
            $discount = 0;
            $tax = 0;

            foreach ($validated['items'] as $row) {
                $lineSubtotal = $row['quantity'] * $row['unit_price'];
                $lineDiscount = (float) ($row['discount_amount'] ?? 0);
                $lineTax = (float) ($row['tax_amount'] ?? 0);

                $invoice->items()->create([
                    'item_name' => $row['item_name'],
                    'category' => $row['category'] ?? null,
                    'quantity' => $row['quantity'],
                    'unit_price' => $row['unit_price'],
                    'discount_amount' => $lineDiscount,
                    'tax_amount' => $lineTax,
                    'total_price' => $lineSubtotal - $lineDiscount + $lineTax,
                ]);

                $subtotal += $lineSubtotal;
                $discount += $lineDiscount;
                $tax += $lineTax;
            }

            $invoice->update([
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'tax_amount' => $tax,
                'total_amount' => $subtotal - $discount + $tax,
            ]);
        });

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', "Invoice {$invoice->invoice_number} berhasil diperbarui.");
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $number = $invoice->invoice_number;

        $invoice->delete();

        return redirect()
            ->route('invoices.index')
            ->with('success', "Invoice {$number} berhasil dihapus.");
    }

    public function exportItems(Invoice $invoice): StreamedResponse
    {
        $filename = str_replace(['/', '\\'], '-', $invoice->invoice_number).'.xlsx';

        return ExcelDownload::stream(InvoiceItemsExport::spreadsheet($invoice), $filename);
    }

    public function downloadPdf(Invoice $invoice, InvoicePdfService $pdf): Response
    {
        return response(
            $pdf->bytes($invoice),
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$pdf->filename($invoice).'"',
            ]
        );
    }

    public function markAsPaid(Request $request, Invoice $invoice): RedirectResponse
    {
        if (! in_array($invoice->status, [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL], true)) {
            return back()->withErrors(['status' => 'Hanya invoice berstatus UNPAID atau PARTIAL yang dapat ditandai lunas.']);
        }

        $balance = $invoice->balanceDue();
        if ($balance > 0) {
            $invoice->payments()->create([
                'user_id' => $request->user()->id,
                'amount' => $balance,
                'paid_at' => now()->toDateString(),
                'method' => 'Manual',
                'note' => 'Ditandai lunas manual.',
            ]);
        }

        $invoice->refresh();
        $invoice->update([
            'status' => InvoiceStatus::PAID,
            'paid_at' => now(),
        ]);

        return back()->with('success', "Invoice {$invoice->invoice_number} ditandai lunas.");
    }

    public function markAsCancelled(Request $request, Invoice $invoice): RedirectResponse
    {
        if (! in_array($invoice->status, [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL], true)) {
            return back()->withErrors(['status' => 'Hanya invoice berstatus UNPAID atau PARTIAL yang dapat dibatalkan.']);
        }

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:1000'],
        ]);

        $invoice->markAsCancelled($validated['cancellation_reason']);

        return back()->with('success', "Invoice {$invoice->invoice_number} dibatalkan.");
    }

    public function storePayment(Request $request, Invoice $invoice): RedirectResponse
    {
        if (in_array($invoice->status, [InvoiceStatus::PAID, InvoiceStatus::CANCELLED], true)) {
            return back()->withErrors(['payment' => 'Pembayaran hanya bisa dicatat untuk invoice UNPAID atau PARTIAL.']);
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'paid_at' => ['required', 'date'],
            'method' => ['nullable', 'string', 'max:50'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $invoice->payments()->create([
            'user_id' => $request->user()->id,
            'amount' => $validated['amount'],
            'paid_at' => $validated['paid_at'],
            'method' => $validated['method'] ?? null,
            'reference' => $validated['reference'] ?? null,
            'note' => $validated['note'] ?? null,
        ]);

        $invoice->refresh();
        $invoice->syncPaymentStatus();

        return back()->with('success', 'Pembayaran berhasil dicatat.');
    }

    public function destroyPayment(Invoice $invoice, Payment $payment): RedirectResponse
    {
        if ($payment->invoice_id !== $invoice->id) {
            abort(404);
        }

        if ($invoice->status === InvoiceStatus::CANCELLED) {
            return back()->withErrors(['payment' => 'Pembayaran pada invoice yang dibatalkan tidak dapat diubah.']);
        }

        $payment->delete();
        $invoice->refresh();
        $invoice->syncPaymentStatus();

        return back()->with('success', 'Pembayaran berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedInvoiceData(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'tax_invoice_number' => ['nullable', 'string', 'max:100'],
            'ppn_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:invoice_date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_name' => ['required', 'string', 'max:255'],
            'items.*.category' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_amount' => ['nullable', 'numeric', 'min:0'],
        ]);
    }

    /**
     * @return Builder<Invoice>
     */
    private function filteredQuery(Request $request)
    {
        return Invoice::with('customer')
            ->when($request->query('search'), function ($query, $search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status));
    }

    private function nextInvoiceNumber(Carbon $date): string
    {
        $prefix = sprintf('INV/%s/%02d/', $date->format('Y'), (int) $date->format('m'));

        $last = Invoice::where('invoice_number', 'like', $prefix.'%')
            ->orderByDesc('invoice_number')
            ->value('invoice_number');

        $sequence = $last ? (int) substr($last, -4) + 1 : 1;

        return $prefix.sprintf('%04d', $sequence);
    }
}
