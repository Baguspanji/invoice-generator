@extends('layouts.app')

@section('title', 'Kalender Task — IceSum')

@section('content')
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-dark dark:text-white">Kalender Task</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Task berdasarkan due date ({{ $monthLabel }}).</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('reports.calendar', ['month' => $prevMonth, 'year' => $prevYear, 'project_id' => $projectId]) }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">&larr;</a>
            <a href="{{ route('reports.calendar', ['month' => now()->month, 'year' => now()->year, 'project_id' => $projectId]) }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">Bulan ini</a>
            <a href="{{ route('reports.calendar', ['month' => $nextMonth, 'year' => $nextYear, 'project_id' => $projectId]) }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">&rarr;</a>
        </div>
    </div>

    <div class="mb-6 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <form method="GET" action="{{ route('reports.calendar') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <input type="hidden" name="month" value="{{ $month }}">
            <input type="hidden" name="year" value="{{ $year }}">
            <div class="flex-1">
                <label class="block text-xs font-medium text-slate-500 dark:text-slate-400">Proyek</label>
                <select name="project_id" class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                    <option value="">Semua Proyek</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Terapkan</button>
        </form>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <div class="grid grid-cols-7 border-b border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800">
            @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $day)
                <div class="px-3 py-2 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ $day }}</div>
            @endforeach
        </div>
        @foreach ($weeks as $week)
            <div class="grid grid-cols-7 border-b border-slate-100 last:border-b-0 dark:border-slate-800">
                @foreach ($week as $day)
                    <div class="min-h-[120px] border-r border-slate-100 p-2 last:border-r-0 dark:border-slate-800 {{ $day['inMonth'] ? '' : 'bg-slate-50/70 dark:bg-slate-950/30' }}">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="inline-flex h-7 w-7 items-center justify-center rounded-full text-xs font-semibold {{ $day['isToday'] ? 'bg-primary text-white' : ($day['inMonth'] ? 'text-slate-700 dark:text-slate-200' : 'text-slate-400') }}">
                                {{ $day['date']->day }}
                            </span>
                        </div>
                        <div class="space-y-1">
                            @foreach ($day['tasks']->take(4) as $task)
                                <a href="{{ route('projects.show', $task->project_id) }}" class="block rounded px-2 py-1 text-[11px] {{ $task->isOverdue() ? 'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300' : ($task->isCompleted() ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' : 'bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300') }}" title="{{ $task->title }}">
                                    <span class="line-clamp-2 font-medium">{{ $task->title }}</span>
                                    <span class="block truncate opacity-75">{{ $task->project?->name }}</span>
                                </a>
                            @endforeach
                            @if ($day['tasks']->count() > 4)
                                <p class="px-1 text-[10px] text-slate-400">+{{ $day['tasks']->count() - 4 }} lagi</p>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
@endsection
