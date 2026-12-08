<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Exports\ReportExport;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Project;
use App\Models\Setting;
use App\Models\Task;
use App\Models\TimeLog;
use App\Models\User;
use App\Support\ExcelDownload;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        return view('reports.index', $this->buildReport($request));
    }

    public function export(Request $request): StreamedResponse
    {
        $data = $this->buildReport($request);
        $filename = sprintf(
            'laporan-pendapatan-%s-%s.csv',
            $data['period'],
            $data['period'] === 'daily' ? $data['year'].'-'.str_pad((string) $data['month'], 2, '0', STR_PAD_LEFT) : $data['year']
        );

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Periode', 'Jumlah Invoice', 'Pendapatan (Rp)']);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [$row['label'], $row['count'], $row['total']]);
            }

            fputcsv($handle, []);
            fputcsv($handle, ['Kategori', 'Pendapatan (Rp)']);

            foreach ($data['categoryTotals'] as $category) {
                fputcsv($handle, [$category['label'], $category['total']]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        $data = $this->buildReport($request);
        $filename = sprintf(
            'laporan-pendapatan-%s-%s.xlsx',
            $data['period'],
            $data['period'] === 'daily' ? $data['year'].'-'.str_pad((string) $data['month'], 2, '0', STR_PAD_LEFT) : $data['year']
        );

        return ExcelDownload::stream(ReportExport::spreadsheet($data), $filename);
    }

    public function recapPdf(Request $request): Response
    {
        $year = (int) $request->query('year', date('Y'));

        $monthly = [];
        $monthLabels = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        foreach (range(1, 12) as $month) {
            $query = Invoice::where('status', InvoiceStatus::PAID)->whereYear('paid_at', $year)->whereMonth('paid_at', $month);
            $monthly[] = [
                'label' => $monthLabels[$month - 1],
                'count' => (clone $query)->count(),
                'total' => (float) (clone $query)->sum('total_amount'),
            ];
        }

        $totalRevenue = array_sum(array_column($monthly, 'total'));
        $totalInvoices = array_sum(array_column($monthly, 'count'));

        $categoryTotals = InvoiceItem::select('category')
            ->selectRaw('SUM(total_price) as total')
            ->whereHas('invoice', fn ($query) => $query->where('status', InvoiceStatus::PAID)->whereYear('paid_at', $year))
            ->groupBy('category')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => ['label' => $row->category ?? 'Tanpa Kategori', 'total' => (float) $row->total])
            ->all();

        $pdf = Pdf::loadView('reports.recap-pdf', [
            'year' => $year,
            'monthly' => $monthly,
            'categoryTotals' => $categoryTotals,
            'totalRevenue' => $totalRevenue,
            'totalInvoices' => $totalInvoices,
            'averageTicket' => $totalInvoices > 0 ? $totalRevenue / $totalInvoices : 0,
            'senderName' => Setting::get('sender_name', config('app.name')),
            'printedAt' => now()->translatedFormat('j F Y H:i'),
        ])->setPaper('a4');

        return $pdf->download("rekap-pendapatan-{$year}.pdf");
    }

    public function timesheet(Request $request): View
    {
        $validated = $request->validate([
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'project_id' => ['sometimes', 'nullable', 'integer', 'exists:projects,id'],
            'user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
        ]);

        $from = $validated['from'] ?? now()->startOfMonth()->toDateString();
        $to = $validated['to'] ?? now()->endOfMonth()->toDateString();
        $projectId = $validated['project_id'] ?? null;
        $userId = $validated['user_id'] ?? null;

        $logs = TimeLog::query()
            ->with(['task.project.customer', 'user'])
            ->whereHas('task', fn ($query) => $query
                ->when($projectId, fn ($inner) => $inner->where('project_id', $projectId)))
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->latest('created_at')
            ->get();

        $byProject = $logs
            ->groupBy(fn (TimeLog $log): string => $log->task?->project?->name ?? 'Tanpa Proyek')
            ->map(fn ($items, string $name): array => [
                'name' => $name,
                'minutes' => (int) $items->sum('minutes'),
                'hours' => round($items->sum('minutes') / 60, 2),
            ])
            ->sortByDesc('minutes')
            ->values()
            ->all();

        $byUser = $logs
            ->groupBy(fn (TimeLog $log): string => $log->user?->name ?? 'Tanpa User')
            ->map(fn ($items, string $name): array => [
                'name' => $name,
                'minutes' => (int) $items->sum('minutes'),
                'hours' => round($items->sum('minutes') / 60, 2),
            ])
            ->sortByDesc('minutes')
            ->values()
            ->all();

        return view('reports.timesheet', [
            'logs' => $logs,
            'from' => $from,
            'to' => $to,
            'projectId' => $projectId,
            'userId' => $userId,
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'users' => User::orderBy('name')->get(['id', 'name']),
            'byProject' => $byProject,
            'byUser' => $byUser,
            'totalMinutes' => (int) $logs->sum('minutes'),
            'totalHours' => round($logs->sum('minutes') / 60, 2),
        ]);
    }

    public function calendar(Request $request): View
    {
        $validated = $request->validate([
            'month' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'year' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
            'project_id' => ['sometimes', 'nullable', 'integer', 'exists:projects,id'],
        ]);

        $month = (int) ($validated['month'] ?? now()->month);
        $year = (int) ($validated['year'] ?? now()->year);
        $projectId = $validated['project_id'] ?? null;

        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $tasks = Task::query()
            ->with(['project', 'assignedUser'])
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [$start->toDateString(), $end->toDateString()])
            ->when($projectId, fn ($query) => $query->where('project_id', $projectId))
            ->orderBy('due_date')
            ->orderBy('title')
            ->get()
            ->groupBy(fn (Task $task): string => $task->due_date?->format('Y-m-d') ?? '');

        $gridStart = $start->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $end->copy()->endOfWeek(Carbon::SUNDAY);

        $weeks = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $date = $cursor->copy();
                $week[] = [
                    'date' => $date,
                    'inMonth' => $date->month === $month,
                    'isToday' => $date->isToday(),
                    'tasks' => $tasks->get($date->toDateString(), collect()),
                ];
                $cursor->addDay();
            }
            $weeks[] = $week;
        }

        $prev = $start->copy()->subMonth();
        $next = $start->copy()->addMonth();

        return view('reports.calendar', [
            'month' => $month,
            'year' => $year,
            'projectId' => $projectId,
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'weeks' => $weeks,
            'monthLabel' => $start->translatedFormat('F Y'),
            'prevMonth' => $prev->month,
            'prevYear' => $prev->year,
            'nextMonth' => $next->month,
            'nextYear' => $next->year,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildReport(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['sometimes', 'in:daily,monthly,yearly'],
            'year' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
            'month' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $period = $validated['period'] ?? 'monthly';
        $year = (int) ($validated['year'] ?? date('Y'));
        $month = (int) ($validated['month'] ?? date('n'));
        $category = $validated['category'] ?? '';

        $invoices = Invoice::with('items')
            ->where('status', InvoiceStatus::PAID)
            ->whereYear('paid_at', $year)
            ->when($period === 'daily', fn ($query) => $query->whereMonth('paid_at', $month))
            ->when($category !== '', fn ($query) => $query->whereHas('items', fn ($items) => $items->where('category', $category)))
            ->orderBy('paid_at')
            ->get();

        $buckets = $this->buckets($period, $year, $month);
        $rows = [];

        foreach ($buckets as $key => $label) {
            $rows[] = ['key' => $key, 'label' => $label, 'count' => 0, 'total' => 0.0];
        }

        $byKey = [];
        foreach ($rows as $index => $row) {
            $byKey[$row['key']] = $index;
        }

        foreach ($invoices as $invoice) {
            $key = $this->bucketKey($period, $invoice->paid_at);

            if (! isset($byKey[$key])) {
                continue;
            }

            $rows[$byKey[$key]]['count']++;
            $rows[$byKey[$key]]['total'] += (float) $invoice->total_amount;
        }

        $categoryTotals = InvoiceItem::select('category')
            ->selectRaw('SUM(total_price) as total')
            ->whereHas('invoice', fn ($query) => $query
                ->where('status', InvoiceStatus::PAID)
                ->whereYear('paid_at', $year)
                ->when($period === 'daily', fn ($inner) => $inner->whereMonth('paid_at', $month)))
            ->groupBy('category')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => [
                'label' => $row->category ?? 'Tanpa Kategori',
                'total' => (float) $row->total,
            ])
            ->all();

        $totalRevenue = array_sum(array_column($rows, 'total'));
        $totalInvoices = array_sum(array_column($rows, 'count'));

        $categories = InvoiceItem::distinct()
            ->orderBy('category')
            ->pluck('category')
            ->filter()
            ->values()
            ->all();

        $aging = $this->agingReport();

        return [
            'period' => $period,
            'year' => $year,
            'month' => $month,
            'category' => $category,
            'years' => $this->availableYears($year),
            'months' => $this->months(),
            'categories' => $categories,
            'rows' => $rows,
            'chartLabels' => array_column($rows, 'label'),
            'chartData' => array_map(fn ($row): float => round($row['total'] / 1000000, 2), $rows),
            'categoryTotals' => $categoryTotals,
            'totalRevenue' => $totalRevenue,
            'totalInvoices' => $totalInvoices,
            'averageTicket' => $totalInvoices > 0 ? $totalRevenue / $totalInvoices : 0,
            'agingBuckets' => $aging['buckets'],
            'agingInvoices' => $aging['invoices'],
            'agingTotal' => $aging['total'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function buckets(string $period, int $year, int $month): array
    {
        if ($period === 'daily') {
            $days = Carbon::create($year, $month, 1)->daysInMonth;
            $buckets = [];

            foreach (range(1, $days) as $day) {
                $buckets[sprintf('%04d-%02d-%02d', $year, $month, $day)] = (string) $day;
            }

            return $buckets;
        }

        if ($period === 'yearly') {
            $buckets = [];

            foreach (range($year - 4, $year) as $y) {
                $buckets[(string) $y] = (string) $y;
            }

            return $buckets;
        }

        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $buckets = [];

        foreach (range(1, 12) as $m) {
            $buckets[sprintf('%04d-%02d', $year, $m)] = $labels[$m - 1];
        }

        return $buckets;
    }

    private function bucketKey(string $period, ?Carbon $paidAt): string
    {
        if (! $paidAt) {
            return '';
        }

        return match ($period) {
            'daily' => $paidAt->format('Y-m-d'),
            'yearly' => $paidAt->format('Y'),
            default => $paidAt->format('Y-m'),
        };
    }

    /**
     * @return array<int, int>
     */
    private function availableYears(int $selectedYear): array
    {
        return Invoice::selectRaw('paid_at')
            ->whereNotNull('paid_at')
            ->pluck('paid_at')
            ->map(fn ($value): int => (int) Carbon::parse($value)->format('Y'))
            ->push($selectedYear, (int) date('Y'))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    /**
     * @return array{buckets: array<int, array{label: string, count: int, total: float}>, invoices: Collection<int, array<string, mixed>>, total: float}
     */
    private function agingReport(): array
    {
        $today = now()->startOfDay();

        $invoices = Invoice::with('customer')
            ->withSum('payments as paid_amount', 'amount')
            ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
            ->orderBy('due_date')
            ->get()
            ->map(function (Invoice $invoice) use ($today): array {
                $outstanding = max(0, (float) $invoice->total_amount - (float) ($invoice->paid_amount ?? 0));
                $daysOverdue = $invoice->due_date ? (int) $invoice->due_date->startOfDay()->diffInDays($today, false) : 0;
                $bucket = match (true) {
                    $daysOverdue <= 0 => 'current',
                    $daysOverdue <= 30 => '1_30',
                    $daysOverdue <= 60 => '31_60',
                    $daysOverdue <= 90 => '61_90',
                    default => '90_plus',
                };

                return [
                    'invoice' => $invoice,
                    'outstanding' => $outstanding,
                    'days_overdue' => max(0, $daysOverdue),
                    'bucket' => $bucket,
                ];
            })
            ->filter(fn (array $row): bool => $row['outstanding'] > 0)
            ->values();

        $definitions = [
            'current' => 'Belum jatuh tempo',
            '1_30' => '1-30 hari',
            '31_60' => '31-60 hari',
            '61_90' => '61-90 hari',
            '90_plus' => '> 90 hari',
        ];

        $buckets = [];
        foreach ($definitions as $key => $label) {
            $bucketRows = $invoices->where('bucket', $key);
            $buckets[] = [
                'label' => $label,
                'count' => $bucketRows->count(),
                'total' => (float) $bucketRows->sum('outstanding'),
            ];
        }

        return [
            'buckets' => $buckets,
            'invoices' => $invoices,
            'total' => (float) $invoices->sum('outstanding'),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function months(): array
    {
        return [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];
    }
}
