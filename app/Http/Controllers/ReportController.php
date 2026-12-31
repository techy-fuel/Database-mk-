<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ExportLog;
use App\Models\User;
use App\Support\AccessScope;
use App\Support\Import\Spreadsheet;
use App\Support\Placement;
use App\Support\Statistics;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Figures without names. The Excel file holds the same tables as the page. */
class ReportController extends Controller
{
    public function people(Request $request): Response
    {
        [$filters, $tables] = $this->peopleTables($request);

        return Inertia::render('Reports/People', [
            'tables' => $tables, 'filters' => (object) $filters, 'counted_at' => now(),
            'options' => Arr::only(Placement::options(AccessScope::for($request->user())), ['departments', 'branches']),
        ]);
    }

    public function campaigns(Request $request): Response
    {
        [$filters, $tables] = $this->campaignTables($request);

        return Inertia::render('Reports/Campaigns', ['tables' => $tables, 'filters' => (object) $filters, 'counted_at' => now()]);
    }

    public function exportPeople(Request $request): BinaryFileResponse
    {
        return $this->download($request->user(), 'people-report', ...$this->peopleTables($request));
    }

    public function exportCampaigns(Request $request): BinaryFileResponse
    {
        return $this->download($request->user(), 'campaign-report', ...$this->campaignTables($request));
    }

    private function peopleTables(Request $request): array
    {
        $id = ['nullable', 'integer', 'min:1'];
        $filters = array_map(intval(...), array_filter($request->validate(['department' => $id, 'branch' => $id]), filled(...)));

        return [$filters, (new Statistics(AccessScope::for($request->user()), $filters))->people()];
    }

    private function campaignTables(Request $request): array
    {
        $filters = array_filter($request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]), filled(...));
        $date = fn (string $key) => isset($filters[$key]) ? Carbon::createFromFormat('Y-m-d', $filters[$key]) : null;

        return [$filters, array_values(Statistics::campaigns($date('from'), $date('to')))];
    }

    private function download(User $user, string $name, array $filters, array $tables): BinaryFileResponse
    {
        $rows = function () use ($tables) {
            yield [__('messages.report_counted_at'), now()->format('Y-m-d H:i')];
            foreach ($tables as $table) {
                yield [''];
                yield [$table['title'], ...$table['columns']];
                foreach ($table['rows'] as $row) {
                    yield [$row['label'].(isset($row['info']) ? " ({$row['info']} · {$row['on']})" : ''), ...array_map(fn ($c) => $c['n'] ?? '—', $row['cells'])];
                }
            }
        };
        $path = tempnam(sys_get_temp_dir(), 'report');
        $count = Spreadsheet::write($path, $rows());
        $log = ExportLog::create(['user_id' => $user->id, 'module' => $name, 'filters' => (object) $filters, 'columns' => array_column($tables, 'key'), 'row_count' => $count]);
        AuditLog::record('report.exported', $log, null, ['report' => $name, 'filters' => $filters]);

        return response()->download($path, "$name-".now()->format('Y-m-d').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }
}
