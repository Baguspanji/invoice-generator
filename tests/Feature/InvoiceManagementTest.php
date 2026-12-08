<?php

use App\Enums\InvoiceStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('pengguna dapat mengedit invoice unpaid beserta itemnya', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    $newCustomer = Customer::factory()->create();

    $invoice = Invoice::factory()->create([
        'customer_id' => $customer->id,
        'status' => InvoiceStatus::UNPAID,
        'invoice_date' => '2026-12-01',
        'due_date' => '2026-12-15',
        'subtotal' => 100000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 100000,
    ]);

    InvoiceItem::factory()->create([
        'invoice_id' => $invoice->id,
        'item_name' => 'Item Lama',
        'quantity' => 1,
        'unit_price' => 100000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_price' => 100000,
    ]);

    $this->actingAs($user)
        ->get(route('invoices.edit', $invoice))
        ->assertOk();

    $response = $this->actingAs($user)->put(route('invoices.update', $invoice), [
        'customer_id' => $newCustomer->id,
        'invoice_date' => '2026-12-05',
        'due_date' => '2026-12-20',
        'items' => [
            [
                'item_name' => 'Jasa Desain',
                'category' => 'Jasa',
                'quantity' => 2,
                'unit_price' => 150000,
                'discount_amount' => 10000,
                'tax_amount' => 5000,
            ],
        ],
    ]);

    $response->assertRedirect(route('invoices.show', $invoice));

    $invoice->refresh();

    expect($invoice->customer_id)->toBe($newCustomer->id)
        ->and($invoice->invoice_date?->format('Y-m-d'))->toBe('2026-12-05')
        ->and($invoice->due_date?->format('Y-m-d'))->toBe('2026-12-20')
        ->and((float) $invoice->subtotal)->toBe(300000.0)
        ->and((float) $invoice->discount_amount)->toBe(10000.0)
        ->and((float) $invoice->tax_amount)->toBe(5000.0)
        ->and((float) $invoice->total_amount)->toBe(295000.0);

    expect($invoice->items)->toHaveCount(1);
    expect($invoice->items->first()->item_name)->toBe('Jasa Desain');
});

test('invoice paid tidak dapat diedit', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    $invoice = Invoice::factory()->paid()->create(['customer_id' => $customer->id]);

    $this->actingAs($user)
        ->from(route('invoices.show', $invoice))
        ->put(route('invoices.update', $invoice), [
            'customer_id' => $customer->id,
            'invoice_date' => '2026-12-01',
            'due_date' => '2026-12-10',
            'items' => [
                [
                    'item_name' => 'X',
                    'quantity' => 1,
                    'unit_price' => 1000,
                    'discount_amount' => 0,
                    'tax_amount' => 0,
                ],
            ],
        ])
        ->assertRedirect(route('invoices.show', $invoice))
        ->assertSessionHasErrors('status');

    expect($invoice->refresh()->status)->toBe(InvoiceStatus::PAID);
});

test('pengguna dapat menghapus invoice unpaid dan task terkait menjadi belum ditagihkan', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    $project = Project::factory()->create(['customer_id' => $customer->id]);
    $group = TaskGroup::factory()->create(['project_id' => $project->id]);
    $invoice = Invoice::factory()->create([
        'customer_id' => $customer->id,
        'status' => InvoiceStatus::UNPAID,
    ]);
    $task = Task::factory()->create([
        'project_id' => $project->id,
        'task_group_id' => $group->id,
        'invoice_id' => $invoice->id,
        'billable' => true,
    ]);
    InvoiceItem::factory()->create(['invoice_id' => $invoice->id]);

    $response = $this->actingAs($user)->delete(route('invoices.destroy', $invoice));

    $response->assertRedirect(route('invoices.index'));
    $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);
    $this->assertDatabaseMissing('invoice_items', ['invoice_id' => $invoice->id]);
    expect($task->refresh()->invoice_id)->toBeNull();
});

test('invoice paid tidak dapat dihapus', function () {
    $user = User::factory()->create();
    $invoice = Invoice::factory()->paid()->create();

    $this->actingAs($user)
        ->from(route('invoices.show', $invoice))
        ->delete(route('invoices.destroy', $invoice))
        ->assertRedirect(route('invoices.show', $invoice))
        ->assertSessionHasErrors('status');

    $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
});

test('invoice dapat disimpan dengan nomor faktur pajak dan tarif ppn', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();

    $response = $this->actingAs($user)->post(route('invoices.store'), [
        'customer_id' => $customer->id,
        'tax_invoice_number' => '010.000-24.00000001',
        'ppn_rate' => 11,
        'invoice_date' => '2026-12-01',
        'due_date' => '2026-12-15',
        'items' => [
            [
                'item_name' => 'Jasa Konsultasi',
                'category' => 'Jasa',
                'quantity' => 1,
                'unit_price' => 1000000,
                'discount_amount' => 0,
                'tax_amount' => 110000,
            ],
        ],
    ]);

    $invoice = Invoice::query()->where('tax_invoice_number', '010.000-24.00000001')->first();

    expect($invoice)->not->toBeNull();
    expect((float) $invoice->ppn_rate)->toBe(11.0);
    expect((float) $invoice->tax_amount)->toBe(110000.0);
    expect((float) $invoice->total_amount)->toBe(1110000.0);
    $response->assertRedirect(route('invoices.show', $invoice));
});
