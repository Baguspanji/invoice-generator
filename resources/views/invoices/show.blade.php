@extends('layouts.app')

@section('title', $invoice->invoice_number . ' — IceSum')

@section('content')
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-dark dark:text-white">{{ $invoice->invoice_number }}</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">{{ $invoice->customer->name ?? '-' }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-status-badge :status="$invoice->status" />
            <a href="{{ route('invoices.pdf', $invoice) }}"
                class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-600 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">
                Lihat PDF
            </a>
            <a href="{{ route('invoices.excel', $invoice) }}"
                class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-600 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">
                Export Excel
            </a>
            @php
                $statusValue = $invoice->status instanceof \BackedEnum ? $invoice->status->value : $invoice->status;
            @endphp
            @if ($statusValue === 'UNPAID')
                <a href="{{ route('invoices.edit', $invoice) }}"
                    class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                    Edit
                </a>
            @endif
            @if (in_array($statusValue, ['UNPAID', 'PARTIAL'], true))
                <form method="POST" action="{{ route('invoices.pay', $invoice) }}" class="inline">
                    @csrf
                    <button type="submit"
                        class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700">
                        Tandai Lunas
                    </button>
                </form>
                <form method="POST" action="{{ route('invoices.cancel', $invoice) }}" class="inline"
                    id="cancel-invoice-form">
                    @csrf
                    <input type="hidden" name="cancellation_reason" id="cancellation_reason">
                    <button type="button" onclick="cancelInvoice()"
                        class="rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-600 shadow-sm transition hover:bg-red-50 dark:border-red-900 dark:bg-slate-900 dark:hover:bg-red-950">
                        Batalkan
                    </button>
                </form>
            @endif
            @if ($statusValue === 'UNPAID')
                <form method="POST" action="{{ route('invoices.destroy', $invoice) }}" class="inline"
                    onsubmit="return confirm('Hapus invoice ini? Tindakan ini tidak bisa dibatalkan.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                        class="rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-600 shadow-sm transition hover:bg-red-50 dark:border-red-900 dark:bg-slate-900 dark:hover:bg-red-950">
                        Hapus
                    </button>
                </form>
            @endif
        </div>
    </div>

    @if ($invoice->cancellation_reason)
        <div
            class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
            <span class="font-semibold">Alasan pembatalan:</span> {{ $invoice->cancellation_reason }}
        </div>
    @endif

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Tanggal Terbit</p>
            <p class="mt-1 text-sm font-semibold text-dark dark:text-white">
                {{ $invoice->invoice_date?->format('d M Y') ?? '-' }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jatuh Tempo</p>
            <p
                class="mt-1 text-sm font-semibold {{ $invoice->due_date && $invoice->due_date->isPast() && in_array($invoice->status instanceof \BackedEnum ? $invoice->status->value : $invoice->status, ['UNPAID', 'PARTIAL'], true) ? 'text-red-600 dark:text-red-400' : 'text-dark dark:text-white' }}">
                {{ $invoice->due_date?->format('d M Y') ?? '-' }}
            </p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">No. Faktur Pajak
            </p>
            <p class="mt-1 text-sm font-semibold text-dark dark:text-white">{{ $invoice->tax_invoice_number ?: '-' }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">NPWP Customer / PPN
            </p>
            <p class="mt-1 text-sm font-semibold text-dark dark:text-white">{{ $invoice->customer->npwp ?: '-' }}</p>
            <p class="text-xs text-slate-500 dark:text-slate-400">PPN:
                {{ $invoice->ppn_rate !== null ? rtrim(rtrim(number_format((float) $invoice->ppn_rate, 2, '.', ''), '0'), '.') . '%' : '-' }}
            </p>
        </div>
    </div>

    <div
        class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-800">
                    <tr>
                        <th
                            class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            Item</th>
                        <th
                            class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            Kategori</th>
                        <th
                            class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            Qty</th>
                        <th
                            class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            Harga Satuan</th>
                        <th
                            class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white dark:divide-slate-700 dark:bg-slate-900">
                    @forelse ($invoice->items as $item)
                        <tr>
                            <td class="px-6 py-4 text-sm font-medium text-dark dark:text-white">{{ $item->item_name }}</td>
                            <td class="px-6 py-4 text-sm text-slate-500 dark:text-slate-400">{{ $item->category ?? '-' }}
                            </td>
                            <td class="px-6 py-4 text-right text-sm text-slate-700 dark:text-slate-300">
                                {{ $item->quantity }}</td>
                            <td class="px-6 py-4 text-right text-sm text-slate-700 dark:text-slate-300">Rp
                                {{ number_format($item->unit_price, 0, ',', '.') }}</td>
                            <td class="px-6 py-4 text-right text-sm font-semibold text-dark dark:text-white">Rp
                                {{ number_format($item->total_price, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-8 text-center text-sm text-slate-500 dark:text-slate-400">
                                Tidak ada item.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div
            class="space-y-1 border-t border-slate-200 bg-slate-50 px-6 py-4 text-right text-sm dark:border-slate-700 dark:bg-slate-800">
            <p class="text-slate-500 dark:text-slate-400">Subtotal: <span class="font-semibold text-dark dark:text-white">Rp
                    {{ number_format($invoice->subtotal, 0, ',', '.') }}</span></p>
            <p class="text-slate-500 dark:text-slate-400">Diskon: <span class="font-semibold text-dark dark:text-white">Rp
                    {{ number_format($invoice->discount_amount, 0, ',', '.') }}</span></p>
            <p class="text-slate-500 dark:text-slate-400">PPN: <span class="font-semibold text-dark dark:text-white">Rp
                    {{ number_format($invoice->tax_amount, 0, ',', '.') }}</span></p>
            <p class="text-base font-extrabold text-dark dark:text-white">Total: Rp
                {{ number_format($invoice->total_amount, 0, ',', '.') }}</p>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <h3 class="text-lg font-bold text-dark dark:text-white">Riwayat Pembayaran</h3>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                Dibayar: <span class="font-semibold text-dark dark:text-white">Rp
                    {{ number_format($invoice->amountPaid(), 0, ',', '.') }}</span>
                · Sisa: <span class="font-semibold text-dark dark:text-white">Rp
                    {{ number_format($invoice->balanceDue(), 0, ',', '.') }}</span>
            </p>

            <div class="mt-4 space-y-3">
                @forelse ($invoice->payments as $payment)
                    <div
                        class="flex items-start justify-between gap-3 rounded-lg border border-slate-100 px-3 py-2 dark:border-slate-800">
                        <div>
                            <p class="text-sm font-semibold text-dark dark:text-white">Rp
                                {{ number_format($payment->amount, 0, ',', '.') }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ $payment->paid_at?->format('d M Y') }}{{ $payment->method ? ' · ' . $payment->method : '' }}{{ $payment->reference ? ' · ' . $payment->reference : '' }}
                            </p>
                            @if ($payment->note)
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $payment->note }}</p>
                            @endif
                        </div>
                        @if (($invoice->status instanceof \BackedEnum ? $invoice->status->value : $invoice->status) !== 'CANCELLED')
                            <form method="POST" action="{{ route('invoices.payments.destroy', [$invoice, $payment]) }}"
                                onsubmit="return confirm('Hapus pembayaran ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                    class="text-xs font-medium text-red-600 hover:underline">Hapus</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500 dark:text-slate-400">Belum ada pembayaran.</p>
                @endforelse
            </div>
        </div>

        @if (in_array(
                $invoice->status instanceof \BackedEnum ? $invoice->status->value : $invoice->status,
                ['UNPAID', 'PARTIAL'],
                true))
            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <h3 class="text-lg font-bold text-dark dark:text-white">Catat Pembayaran</h3>
                <form method="POST" action="{{ route('invoices.payments.store', $invoice) }}" class="mt-4 space-y-3">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Jumlah (Rp)</label>
                        <input type="number" name="amount" step="0.01" min="0.01"
                            value="{{ old('amount', $invoice->balanceDue()) }}" required
                            class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                        @error('amount')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Tanggal
                                Bayar</label>
                            <input type="date" name="paid_at" value="{{ old('paid_at', now()->toDateString()) }}"
                                required
                                class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Metode</label>
                            <input type="text" name="method" value="{{ old('method') }}"
                                placeholder="Transfer / Cash / QRIS"
                                class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Referensi</label>
                        <input type="text" name="reference" value="{{ old('reference') }}"
                            placeholder="No. referensi (opsional)"
                            class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Catatan</label>
                        <textarea name="note" rows="2"
                            class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ old('note') }}</textarea>
                    </div>
                    @error('payment')
                        <p class="text-xs text-red-600">{{ $message }}</p>
                    @enderror
                    <div class="flex justify-end">
                        <button type="submit"
                            class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700">Simpan
                            Pembayaran</button>
                    </div>
                </form>
            </div>
        @endif
    </div>

    <a href="{{ route('invoices.index') }}"
        class="mt-4 inline-block text-sm font-medium text-primary hover:text-blue-700">
        &larr; Kembali ke daftar invoice
    </a>
@endsection

@push('scripts')
    <script>
        function cancelInvoice() {
            const reason = window.prompt('Alasan pembatalan invoice:');
            if (reason === null) {
                return;
            }
            const trimmed = reason.trim();
            if (!trimmed) {
                window.alert('Alasan pembatalan wajib diisi.');
                return;
            }
            document.getElementById('cancellation_reason').value = trimmed;
            document.getElementById('cancel-invoice-form').submit();
        }
    </script>
@endpush
