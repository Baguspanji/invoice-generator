<?php

namespace App\Notifications;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvoiceOverdueReminder extends Notification
{
    use Queueable;

    public function __construct(public Invoice $invoice) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $invoice = $this->invoice;
        $dueDate = $invoice->due_date?->format('d M Y') ?? '-';
        $amount = 'Rp '.number_format((float) $invoice->total_amount, 0, ',', '.');

        return (new MailMessage)
            ->subject("Pengingat: Invoice {$invoice->invoice_number} jatuh tempo")
            ->greeting('Halo,')
            ->line("Invoice {$invoice->invoice_number} telah jatuh tempo pada {$dueDate}.")
            ->line("Total tagihan: {$amount}.")
            ->line('Mohon segera lakukan pembayaran atau hubungi kami jika sudah membayar.')
            ->line('Terima kasih.');
    }
}
