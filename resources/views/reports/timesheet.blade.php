@extends('layouts.app')

@section('title', 'Timesheet — IceSum')

@section('content')
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-dark dark:text-white">Timesheet</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Laporan jam kerja per proyek dan per user.</p>
        </div>
        <a href="{{ route('reports.index') }}" class="text-sm font-medium text-primary hover:text-blue-700">&larr; Kembali ke laporan pendapatan</a>
    </div>

    <div class="mb-6 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <form method="GET" action="{{ route('reports.timesheet') }}" class="grid grid-cols-1 gap-3 md:grid-cols-5">
            <div>
                <label class="block text-xs font-medium text-slate-500 dark:text-slate-400">Dari</label>
                <input type="date" name="from" value="{{ $from }}" class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 dark:text-slate-400">Sampai</label>
                <input type="date" name="to" value="{{ $to }}" class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 dark:text-slate-400">Proyek</label>
                <select name="project_id" class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                    <option value="">Semua Proyek</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 dark:text-slate-400">User</label>
                <select name="user_id" class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                    <option value="">Semua User</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected((string) $userId === (string) $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Terapkan</button>
            </div>
        </form>
    </div>

    <div class="mb-6 grid grid-cols-1 gap-6 md:grid-cols-3">
        <x-summary-card label="Total Jam" :value="$totalHours.' jam'" />
        <x-summary-card label="Total Menit" :value="number_format($totalMinutes, 0, ',', '.').' menit'" />
        <x-summary-card label="Jumlah Log" :value="$logs->count()" />
    </div>

    <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <h3 class="mb-4 text-lg font-bold text-dark dark:text-white">Per Proyek</h3>
            <div class="space-y-3">
                @forelse ($byProject as $row)
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-slate-600 dark:text-slate-300">{{ $row['name'] }}</span>
                        <span class="font-semibold text-dark dark:text-white">{{ $row['hours'] }} jam <span class="font-normal text-slate-400">({{ $row['minutes'] }} mnt)</span></span>
                    </div>
                @empty
                    <p class="text-sm text-slate-500 dark:text-slate-400">Belum ada data.</p>
                @endforelse
            </div>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <h3 class="mb-4 text-lg font-bold text-dark dark:text-white">Per User</h3>
            <div class="space-y-3">
                @forelse ($byUser as $row)
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-slate-600 dark:text-slate-300">{{ $row['name'] }}</span>
                        <span class="font-semibold text-dark dark:text-white">{{ $row['hours'] }} jam <span class="font-normal text-slate-400">({{ $row['minutes'] }} mnt)</span></span>
                    </div>
                @empty
                    <p class="text-sm text-slate-500 dark:text-slate-400">Belum ada data.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <h3 class="border-b border-slate-200 px-6 py-4 text-lg font-bold text-dark dark:border-slate-700 dark:text-white">Detail Time Log</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-800">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Tanggal</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">User</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Proyek</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Task</th>
                        <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Durasi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white dark:divide-slate-700 dark:bg-slate-900">
                    @forelse ($logs as $log)
                        <tr>
                            <td class="whitespace-nowrap px-6 py-3 text-sm text-slate-600 dark:text-slate-300">{{ $log->created_at?->format('d M Y H:i') }}</td>
                            <td class="whitespace-nowrap px-6 py-3 text-sm text-slate-600 dark:text-slate-300">{{ $log->user?->name ?? '-' }}</td>
                            <td class="whitespace-nowrap px-6 py-3 text-sm text-slate-600 dark:text-slate-300">{{ $log->task?->project?->name ?? '-' }}</td>
                            <td class="px-6 py-3 text-sm text-slate-600 dark:text-slate-300">{{ $log->task?->title ?? '-' }}</td>
                            <td class="whitespace-nowrap px-6 py-3 text-right text-sm font-semibold text-dark dark:text-white">{{ $log->minutes }} mnt</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-8 text-center text-sm text-slate-500 dark:text-slate-400">Belum ada time log pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
