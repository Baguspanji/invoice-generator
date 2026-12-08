<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'customer_id',
    'invoice_number',
    'tax_invoice_number',
    'invoice_date',
    'due_date',
    'subtotal',
    'tax_amount',
    'ppn_rate',
    'discount_amount',
    'total_amount',
    'status',
    'cancellation_reason',
    'paid_at',
    'last_reminder_sent_at',
    'pdf_r2_path',
])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'paid_at' => 'datetime',
            'last_reminder_sent_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'ppn_rate' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'status' => InvoiceStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('paid_at')->latest();
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', InvoiceStatus::PAID);
    }

    /**
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->where('status', InvoiceStatus::UNPAID);
    }

    /**
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    public function scopeCancelled(Builder $query): Builder
    {
        return $query->where('status', InvoiceStatus::CANCELLED);
    }

    public function isPaid(): bool
    {
        return $this->status === InvoiceStatus::PAID;
    }

    public function amountPaid(): float
    {
        return (float) $this->payments()->sum('amount');
    }

    public function balanceDue(): float
    {
        return max(0, (float) $this->total_amount - $this->amountPaid());
    }

    public function syncPaymentStatus(): void
    {
        if ($this->status === InvoiceStatus::CANCELLED) {
            return;
        }

        $paid = $this->amountPaid();
        $total = (float) $this->total_amount;

        if ($total > 0 && $paid >= $total) {
            $this->update([
                'status' => InvoiceStatus::PAID,
                'paid_at' => $this->paid_at ?? now(),
            ]);

            return;
        }

        if ($paid > 0) {
            $this->update([
                'status' => InvoiceStatus::PARTIAL,
                'paid_at' => null,
            ]);

            return;
        }

        $this->update([
            'status' => InvoiceStatus::UNPAID,
            'paid_at' => null,
        ]);
    }

    public function markAsPaid(): bool
    {
        return $this->update([
            'status' => InvoiceStatus::PAID,
            'paid_at' => now(),
        ]);
    }

    public function markAsCancelled(?string $reason = null): bool
    {
        return $this->update([
            'status' => InvoiceStatus::CANCELLED,
            'cancellation_reason' => $reason,
        ]);
    }

    public function recalculateTotals(): bool
    {
        $items = $this->items()->get();

        $subtotal = (float) $items->sum(fn (InvoiceItem $item): float => (float) $item->quantity * (float) $item->unit_price);
        $discount = (float) $items->sum('discount_amount');
        $tax = (float) $items->sum('tax_amount');

        return $this->update([
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_amount' => $tax,
            'total_amount' => $subtotal - $discount + $tax,
        ]);
    }
}
