<?php

use App\Enums\InvoiceStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Notifications\InvoiceOverdueReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

test('command mengirim pengingat untuk invoice overdue yang punya email pelanggan', function () {
    Notification::fake();

    $customer = Customer::factory()->create(['email' => 'customer@example.com']);
    $overdue = Invoice::factory()->create([
        'customer_id' => $customer->id,
        'status' => InvoiceStatus::UNPAID,
        'due_date' => now()->subDays(3)->toDateString(),
        'last_reminder_sent_at' => null,
    ]);

    $this->artisan('invoices:send-overdue-reminders')
        ->assertSuccessful();

    Notification::assertSentOnDemand(InvoiceOverdueReminder::class, function ($notification, array $channels, $notifiable) use ($overdue, $customer) {
        return $notifiable->routes['mail'] === $customer->email
            && $notification->invoice->is($overdue);
    });

    expect($overdue->refresh()->last_reminder_sent_at)->not->toBeNull();
});

test('command tidak mengirim untuk invoice yang belum jatuh tempo, lunas, atau dibatalkan', function () {
    Notification::fake();

    $customer = Customer::factory()->create(['email' => 'customer@example.com']);

    Invoice::factory()->create([
        'customer_id' => $customer->id,
        'status' => InvoiceStatus::UNPAID,
        'due_date' => now()->addDay()->toDateString(),
    ]);
    Invoice::factory()->create([
        'customer_id' => $customer->id,
        'status' => InvoiceStatus::PAID,
        'due_date' => now()->subDays(10)->toDateString(),
    ]);
    Invoice::factory()->create([
        'customer_id' => $customer->id,
        'status' => InvoiceStatus::CANCELLED,
        'due_date' => now()->subDays(10)->toDateString(),
    ]);

    $this->artisan('invoices:send-overdue-reminders')->assertSuccessful();

    Notification::assertNothingSent();
});

test('command menghormati cooldown dan opsi force', function () {
    Notification::fake();

    $customer = Customer::factory()->create(['email' => 'customer@example.com']);
    $invoice = Invoice::factory()->create([
        'customer_id' => $customer->id,
        'status' => InvoiceStatus::PARTIAL,
        'due_date' => now()->subDays(5)->toDateString(),
        'last_reminder_sent_at' => now()->subHours(2),
    ]);

    $this->artisan('invoices:send-overdue-reminders')->assertSuccessful();
    Notification::assertNothingSent();

    $this->artisan('invoices:send-overdue-reminders --force')->assertSuccessful();
    Notification::assertSentOnDemand(InvoiceOverdueReminder::class);
});
