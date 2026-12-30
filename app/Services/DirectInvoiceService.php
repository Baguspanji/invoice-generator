<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\Customer;
use App\Models\Invoice;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DirectInvoiceService
{
    /**
     * Create an invoice directly from explicit line items, without a project/task.
     *
     * @param  array<string, mixed>  $data  Validated data: customer handled separately,
     *                                      optional invoice_date/due_date/tax_invoice_number/ppn_rate,
     *                                      and items[] rows (item_name, category?, quantity,
     *                                      unit_price, discount_amount?, tax_amount?).
     */
    public function create(Customer $customer, array $data): Invoice
    {
        $invoiceDate = isset($data['invoice_date']) ? Carbon::parse($data['invoice_date']) : Carbon::now();
        $dueDate = isset($data['due_date']) ? Carbon::parse($data['due_date']) : $invoiceDate->copy()->addDays(14);

        if ($dueDate->lt($invoiceDate)) {
            throw new InvalidArgumentException('Due date must be on or after invoice date.');
        }

        return DB::transaction(function () use ($customer, $data, $invoiceDate, $dueDate) {
            $invoice = Invoice::create([
                'customer_id' => $customer->id,
                'invoice_number' => $this->nextInvoiceNumber($invoiceDate),
                'tax_invoice_number' => $data['tax_invoice_number'] ?? null,
                'ppn_rate' => $data['ppn_rate'] ?? null,
                'invoice_date' => $invoiceDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'status' => InvoiceStatus::UNPAID,
                'subtotal' => 0,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'total_amount' => 0,
            ]);

            $subtotal = 0;
            $discount = 0;
            $tax = 0;

            foreach ($data['items'] as $row) {
                $lineSubtotal = (int) $row['quantity'] * (float) $row['unit_price'];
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
