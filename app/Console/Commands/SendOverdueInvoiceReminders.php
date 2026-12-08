<?php

namespace App\Console\Commands;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Notifications\InvoiceOverdueReminder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

#[Signature('invoices:send-overdue-reminders {--days=0 : Minimum hari keterlambatan} {--force : Kirim ulang meski sudah pernah diingatkan hari ini}')]
#[Description('Kirim email pengingat untuk invoice UNPAID/PARTIAL yang sudah jatuh tempo')]
class SendOverdueInvoiceReminders extends Command
{
    public function handle(): int
    {
        $days = max(0, (int) $this->option('days'));
        $force = (bool) $this->option('force');
        $cutoff = now()->startOfDay()->subDays($days);

        $invoices = Invoice::query()
            ->with('customer')
            ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $cutoff)
            ->when(! $force, fn ($query) => $query->where(function ($inner) {
                $inner->whereNull('last_reminder_sent_at')
                    ->orWhere('last_reminder_sent_at', '<', now()->subDay());
            }))
            ->get();

        $sent = 0;
        $skipped = 0;

        foreach ($invoices as $invoice) {
            $email = $invoice->customer?->email;

            if (! $email) {
                $skipped++;
                $this->line("Lewati {$invoice->invoice_number}: email pelanggan kosong.");

                continue;
            }

            Notification::route('mail', $email)->notify(new InvoiceOverdueReminder($invoice));
            $invoice->forceFill(['last_reminder_sent_at' => now()])->save();
            $sent++;
            $this->line("Terkirim {$invoice->invoice_number} ke {$email}.");
        }

        $this->info("Selesai. Terkirim: {$sent}, dilewati: {$skipped}.");

        return self::SUCCESS;
    }
}
