<?php

namespace App\Mcp\Tools;

use App\Models\Customer;
use App\Services\DirectInvoiceService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\Types\Type;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Create an invoice directly from explicit line items for a customer, without a project or task. Use list-customers to find customer_id. For billing project tasks, use generate-invoice instead.')]
class CreateInvoice extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request, DirectInvoiceService $service): Response
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'min:1'],
            'invoice_date' => ['sometimes', 'nullable', 'date'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'tax_invoice_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'ppn_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_name' => ['required', 'string', 'max:255'],
            'items.*.category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'items.*.tax_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ]);

        try {
            $customer = Customer::findOrFail($validated['customer_id']);
        } catch (ModelNotFoundException) {
            return Response::error('Customer not found.');
        }

        try {
            $invoice = $service->create($customer, $validated);
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }

        $invoice->load('items');

        return Response::json([
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'customer_id' => $invoice->customer_id,
            'tax_invoice_number' => $invoice->tax_invoice_number,
            'ppn_rate' => $invoice->ppn_rate !== null ? (float) $invoice->ppn_rate : null,
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'subtotal' => (float) $invoice->subtotal,
            'discount_amount' => (float) $invoice->discount_amount,
            'tax_amount' => (float) $invoice->tax_amount,
            'total_amount' => (float) $invoice->total_amount,
            'status' => $invoice->status->value,
            'items' => $invoice->items->map(fn ($item) => [
                'item_name' => $item->item_name,
                'category' => $item->category,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount_amount' => (float) $item->discount_amount,
                'tax_amount' => (float) $item->tax_amount,
                'total_price' => (float) $item->total_price,
            ])->values()->all(),
        ]);
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()->description('ID of the customer to invoice (see list-customers)')->required()->min(1),
            'invoice_date' => $schema->string()->description('Invoice date (YYYY-MM-DD, default today)'),
            'due_date' => $schema->string()->description('Payment due date (YYYY-MM-DD, default 14 days after invoice_date)'),
            'tax_invoice_number' => $schema->string()->description('Tax invoice number (nomor faktur pajak), if any')->max(100),
            'ppn_rate' => $schema->number()->description('PPN rate percent (0-100), if any')->min(0)->max(100),
            'items' => $schema->array()
                ->description('Line items to invoice')
                ->required()
                ->min(1)
                ->items($schema->object([
                    'item_name' => $schema->string()->description('Line item name')->required()->max(255),
                    'category' => $schema->string()->description('Category, e.g. Produk, Jasa, Lisensi, Konsultasi, Maintenance')->max(100),
                    'quantity' => $schema->integer()->description('Quantity')->required()->min(1),
                    'unit_price' => $schema->number()->description('Unit price in IDR')->required()->min(0),
                    'discount_amount' => $schema->number()->description('Discount amount for this line in IDR')->min(0),
                    'tax_amount' => $schema->number()->description('Tax amount for this line in IDR')->min(0),
                ])),
        ];
    }
}
