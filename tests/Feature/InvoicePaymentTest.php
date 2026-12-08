<?php

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('pembayaran parsial mengubah status invoice menjadi partial', function () {
    $user = User::factory()->create();
    $invoice = Invoice::factory()->create([
        'status' => InvoiceStatus::UNPAID,
        'total_amount' => 1000000,
        'paid_at' => null,
    ]);

    $response = $this->actingAs($user)
        ->from(route('invoices.show', $invoice))
        ->post(route('invoices.payments.store', $invoice), [
            'amount' => 400000,
            'paid_at' => '2026-12-08',
            'method' => 'Transfer Bank',
            'reference' => 'TRX-001',
        ]);

    $response->assertRedirect(route('invoices.show', $invoice));

    $invoice->refresh();

    expect($invoice->status)->toBe(InvoiceStatus::PARTIAL)
        ->and((float) $invoice->amountPaid())->toBe(400000.0)
        ->and((float) $invoice->balanceDue())->toBe(600000.0);

    $this->assertDatabaseHas('payments', [
        'invoice_id' => $invoice->id,
        'amount' => 400000.00,
        'reference' => 'TRX-001',
    ]);
});

test('pembayaran lunas mengubah status invoice menjadi paid', function () {
    $user = User::factory()->create();
    $invoice = Invoice::factory()->create([
        'status' => InvoiceStatus::UNPAID,
        'total_amount' => 500000,
        'paid_at' => null,
    ]);

    $this->actingAs($user)->post(route('invoices.payments.store', $invoice), [
        'amount' => 500000,
        'paid_at' => '2026-12-08',
        'method' => 'Cash',
    ])->assertRedirect();

    $invoice->refresh();

    expect($invoice->status)->toBe(InvoiceStatus::PAID)
        ->and($invoice->paid_at)->not->toBeNull()
        ->and((float) $invoice->balanceDue())->toBe(0.0);
});

test('menghapus pembayaran mengembalikan status invoice sesuai sisa', function () {
    $user = User::factory()->create();
    $invoice = Invoice::factory()->create([
        'status' => InvoiceStatus::PARTIAL,
        'total_amount' => 500000,
        'paid_at' => null,
    ]);
    $payment = Payment::factory()->create([
        'invoice_id' => $invoice->id,
        'amount' => 200000,
    ]);

    $this->actingAs($user)
        ->from(route('invoices.show', $invoice))
        ->delete(route('invoices.payments.destroy', [$invoice, $payment]))
        ->assertRedirect(route('invoices.show', $invoice));

    $invoice->refresh();

    expect($invoice->status)->toBe(InvoiceStatus::UNPAID)
        ->and((float) $invoice->amountPaid())->toBe(0.0);
    $this->assertDatabaseMissing('payments', ['id' => $payment->id]);
});
