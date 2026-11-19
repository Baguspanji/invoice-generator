@extends('layouts.app')

@section('title', 'Catatan — IceSum')

@section('content')
    <div id="notes-app" data-config='@json($config)'>
        {{-- Skeleton before Vue mounts --}}
        <div class="animate-pulse space-y-4">
            <div class="h-8 w-64 rounded bg-slate-200 dark:bg-slate-800"></div>
            <div class="h-4 w-96 rounded bg-slate-200 dark:bg-slate-800"></div>
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-4">
                <div class="h-96 rounded-xl bg-slate-200 dark:bg-slate-800"></div>
                <div class="space-y-4 lg:col-span-3">
                    <div class="h-40 rounded-xl bg-slate-200 dark:bg-slate-800"></div>
                    <div class="h-32 rounded-xl bg-slate-200 dark:bg-slate-800"></div>
                    <div class="h-32 rounded-xl bg-slate-200 dark:bg-slate-800"></div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @vite(['resources/js/pages/notes.js'])
@endpush
