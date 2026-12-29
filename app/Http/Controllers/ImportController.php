<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessImport;
use App\Models\AuditLog;
use App\Models\CustomField;
use App\Models\ImportBatch;
use App\Models\ImportRecord;
use App\Models\Person;
use App\Support\AccessScope;
use App\Support\Import\Fields;
use App\Support\Import\Importer;
use App\Support\Import\Spreadsheet;
use App\Support\Permissions;
use App\Support\Placement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Upload, map the columns, check, correct and decide, approve. People are only saved after approval. */
class ImportController extends Controller
{
    private const PREVIEW_ROWS = 15;

    private const ROW_STATUSES = ['ready', 'duplicate', 'invalid', 'skipped', 'imported', 'updated'];

    public function index(Request $request): Response
    {
        return Inertia::render('Imports/Index', [
            'batches' => $this->visible($request)->with('uploader')->withCount([
                'records', 'records as saved_count' => fn ($q) => $q->whereIn('status', ['imported', 'updated']),
            ])->latest('id')->paginate(20)->through(fn (ImportBatch $b) => [
                ...$b->only('id', 'original_name', 'status', 'records_count', 'saved_count', 'created_at'), 'uploader' => $b->uploader->name,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $file = $request->validate(['file' => ['required', 'file', 'extensions:xlsx,csv', 'max:10240']])['file'];
        $path = $file->storeAs('imports', Str::uuid().'.'.strtolower($file->getClientOriginalExtension()));
        try {
            Spreadsheet::sheets(Storage::path($path));
        } catch (ValidationException $e) {
            Storage::delete($path);
            throw $e;
        }
        $batch = ImportBatch::create([
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'path' => $path,
            'sha256' => hash_file('sha256', Storage::path($path)), 'uploaded_by' => $request->user()->id,
        ]);
        AuditLog::record('import.uploaded', $batch, null, ['file' => $batch->original_name]);

        return redirect()->route('imports.show', $batch->id);
    }

    public function show(Request $request, int $batch): Response
    {
        $batch = $this->batch($request, $batch);
        $user = $request->user();
        $counts = $batch->counts();
        $remappable = $this->remappable($batch, $counts);
        $mapping = $batch->status === 'mapping' || ($remappable && $request->boolean('mapping'));
        $approver = $user->can(Permissions::IMPORTS_APPROVE);

        return Inertia::render('Imports/Show', [
            'batch' => [
                ...$batch->only('id', 'original_name', 'status', 'options', 'error', 'created_at', 'approved_at', 'finished_at'),
                'uploader' => $batch->uploader->name, 'approver' => $batch->approver?->name,
                // Probably no worker is running; the page says so instead of waiting forever.
                'stalled' => in_array($batch->status, ['checking', 'importing']) && ! $counts && $batch->updated_at->lt(now()->subMinutes(2)),
            ],
            'counts' => (object) $counts,
            'before' => ImportBatch::where('sha256', $batch->sha256)->where('id', '<', $batch->id)->where('status', '!=', 'discarded')
                ->whereIn('id', $this->visible($request)->select('id'))->latest('id')->first(['id', 'original_name', 'created_at']),
            'can' => ['remap' => $remappable, 'edit' => $this->editable($request, $batch), 'approve' => $approver, 'discard' => $this->discardable($batch, $counts)],
            'mapping' => $mapping ? $this->mapping($request, $batch) : null,
            'rows' => ! $mapping && $counts ? $this->rows($request, $batch) : null,
            'status' => $request->query('status'),
            'fields' => CustomField::orderBy('id')->get(['id', 'name_en', 'name_ur']),
        ]);
    }

    public function check(Request $request, int $batch): RedirectResponse
    {
        $batch = $this->batch($request, $batch);
        abort_unless($this->remappable($batch, $batch->counts()), 409);
        $kind = $request->validate(['kind' => ['required', Rule::in(Fields::KINDS)]])['kind'];
        $given = array_filter((array) $request->input('columns'));
        $unless = fn (string $field) => in_array($field, $given) ? 'nullable' : 'required';
        $date = fn (string $presence) => [$presence, 'date_format:Y-m-d', 'after:1900-01-01'];
        $student = $kind === 'student';

        $data = $request->validate([
            'sheet' => ['required', 'integer', 'min:0', 'max:'.(count(Spreadsheet::sheets(Storage::path($batch->path))) - 1)],
            'header_row' => ['required', 'integer', 'between:0,'.self::PREVIEW_ROWS],
            'date_order' => ['required', Rule::in(['dmy', 'mdy'])],
            'add_cities' => ['required', 'boolean'],
            'columns' => ['required', 'array', 'max:'.Spreadsheet::MAX_COLUMNS, function ($attribute, $value, $fail) {
                $used = array_diff(array_filter($value), Fields::REPEATABLE);
                if (! in_array('full_name', $used)) {
                    $fail(__('messages.import_need_name'));
                } elseif (count($used) !== count(array_unique($used))) {
                    $fail(__('messages.import_column_twice'));
                }
            }],
            'columns.*' => ['nullable', Rule::in(Fields::for($kind))],
            'defaults' => ['required', 'array'],
            'defaults.department_id' => [$student || $kind === 'graduate' ? $unless('department') : 'nullable', 'integer', 'exists:departments,id'],
            'defaults.branch_id' => [$student ? $unless('branch') : 'nullable', 'integer', 'exists:branches,id'],
            'defaults.course_id' => Placement::RULES['course_id'],
            'defaults.class_id' => Placement::RULES['class_id'],
            'defaults.academic_session_id' => Placement::RULES['academic_session_id'],
            'defaults.gender' => ['nullable', Rule::in(['male', 'female'])],
            'defaults.starts_on' => $date($student ? $unless('starts_on') : 'nullable'),
            'defaults.ended_on' => $date('nullable'),
            'defaults.status' => [$student ? 'required' : 'nullable', Rule::in(['active', 'suspended', 'graduated', 'left'])],
            'defaults.graduation_year' => [$kind === 'graduate' ? $unless('graduation_year') : 'nullable', 'integer', 'between:1300,'.now()->year],
            'defaults.designation' => [in_array($kind, ['teacher', 'staff']) ? $unless('designation') : 'nullable', 'string', 'max:255'],
            'defaults.association_type' => [$kind === 'associated' ? $unless('association_type') : 'nullable', 'string', 'max:100'],
        ]);

        $options = [
            'kind' => $kind, 'sheet' => (int) $data['sheet'], 'header_row' => (int) $data['header_row'], 'date_order' => $data['date_order'],
            'add_cities' => (bool) $data['add_cities'], 'columns' => array_values($data['columns']), 'defaults' => array_filter($data['defaults'], filled(...)),
        ];
        // The status changes first; only the request that changed it starts the job.
        if ($batch->advance(['mapping', 'review', 'failed'], 'checking', ['options' => json_encode($options, JSON_UNESCAPED_UNICODE), 'error' => null])) {
            ProcessImport::dispatch($batch->id);
        }

        return redirect()->route('imports.show', $batch->id);
    }

    public function correct(Request $request, int $batch, int $row): RedirectResponse
    {
        $fields = Fields::for($this->batch($request, $batch)->options['kind'] ?? 'student');
        $mapped = $request->validate(['mapped' => ['required', 'array:'.implode(',', $fields)], 'mapped.*' => ['nullable', 'string', 'max:2000']])['mapped'];

        // A decision was made about the old text, so it is asked again.
        return $this->change($request, $batch, $row, fn () => ['mapped' => array_filter($mapped, filled(...)), 'resolution' => null, 'match_person_id' => null]);
    }

    public function decide(Request $request, int $batch, int $row): RedirectResponse
    {
        $data = $request->validate([
            'resolution' => ['nullable', Rule::in(['create', 'update', 'skip'])],
            'person_id' => ['nullable', 'required_if:resolution,update', 'integer'],
        ]);
        $user = $request->user();

        return $this->change($request, $batch, $row, function (ImportRecord $record) use ($data, $user) {
            $resolution = $data['resolution'] ?? null;
            $matches = array_diff(array_column(array_filter($record->matches ?? [], fn ($m) => $m['reason'] !== 'family'), 'person_id'), [null]);
            $seen = AccessScope::for($user)->people(Person::query(), true)->whereIn('id', $matches)->pluck('id')->all();
            if ($resolution === 'update' && ! in_array((int) $data['person_id'], $seen)) {
                throw ValidationException::withMessages(['person_id' => __('messages.import_not_a_match')]);
            }
            if ($resolution === 'create' && count($seen) < count($matches) && ! $user->can(Permissions::IMPORTS_APPROVE)) {
                throw ValidationException::withMessages(['resolution' => __('messages.import_admin_decides')]);
            }

            return ['resolution' => $resolution, 'match_person_id' => $resolution === 'update' ? (int) $data['person_id'] : null];
        });
    }

    public function submit(Request $request, int $batch): RedirectResponse
    {
        $batch = $this->batch($request, $batch);
        if ($this->hasReady($batch) && $batch->advance(['review', 'done', 'failed'], 'submitted')) {
            AuditLog::record('import.submitted', $batch);
        }

        return back()->with('success', 'saved');
    }

    public function approve(Request $request, int $batch): RedirectResponse
    {
        $batch = $this->batch($request, $batch);
        if ($this->hasReady($batch) && $batch->advance(['review', 'submitted', 'done', 'failed'], 'importing', [
            'approved_by' => $request->user()->id, 'approved_at' => now(), 'finished_at' => null, 'error' => null,
        ])) {
            AuditLog::record('import.approved', $batch, null, $batch->counts());
            ProcessImport::dispatch($batch->id);
        }

        return back();
    }

    /** Every row that was not saved, with its reason and its original cells, ready to correct and upload again. */
    public function report(Request $request, int $batch): BinaryFileResponse
    {
        $batch = $this->batch($request, $batch);
        abort_unless($batch->options && $batch->records()->exists(), 404);
        $header = $batch->options['header_row'] > 0 ? $this->sample($batch, $batch->options['sheet'])[$batch->options['header_row']] ?? [] : [];
        $rows = function () use ($batch, $header) {
            yield [__('messages.report_row'), __('messages.report_status'), __('messages.report_problem'), ...$header];
            foreach ($batch->records()->whereNotIn('status', ['imported', 'updated'])->lazyById(500) as $r) {
                yield [$r->row_number, __("messages.report_$r->status"), implode(' ', $r->errors ?? []), ...$r->raw];
            }
        };
        $path = tempnam(sys_get_temp_dir(), 'report');
        $count = Spreadsheet::write($path, $rows()) - 1;
        AuditLog::record('import.report_downloaded', $batch, null, ['rows' => $count]);

        return response()->download($path, "import-{$batch->id}-report.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** For an upload that was a mistake: its file and rows go, the entry in the history stays. */
    public function discard(Request $request, int $batch): RedirectResponse
    {
        $batch = $this->batch($request, $batch);
        abort_unless($this->discardable($batch, $batch->counts()), 409);
        if ($batch->advance(['mapping', 'review', 'submitted', 'failed'], 'discarded')) {
            $batch->records()->delete();
            Storage::delete($batch->path);
            AuditLog::record('import.discarded', $batch, null, ['file' => $batch->original_name]);
        }

        return redirect()->route('imports.index')->with('success', 'discarded');
    }

    /** Own uploads; other people's only for an approver who may see everybody. */
    private function visible(Request $request)
    {
        $user = $request->user();

        return ImportBatch::query()->when(! ($user->can(Permissions::IMPORTS_APPROVE) && $user->can(Permissions::PEOPLE_VIEW_ALL)), fn ($q) => $q->where('uploaded_by', $user->id));
    }

    private function batch(Request $request, int $id): ImportBatch
    {
        return $this->visible($request)->findOrFail($id);
    }

    private function hasReady(ImportBatch $batch): bool
    {
        return $batch->records()->where('status', 'ready')->exists();
    }

    private function remappable(ImportBatch $batch, array $counts): bool
    {
        return in_array($batch->status, ['mapping', 'review', 'failed']) && ! isset($counts['imported']) && ! isset($counts['updated']);
    }

    private function discardable(ImportBatch $batch, array $counts): bool
    {
        return in_array($batch->status, ['mapping', 'review', 'submitted', 'failed']) && ! isset($counts['imported']) && ! isset($counts['updated']);
    }

    /** What an approver is looking at must not change under them. */
    private function editable(Request $request, ImportBatch $batch): bool
    {
        return $batch->editable() && ($batch->status !== 'submitted' || $request->user()->can(Permissions::IMPORTS_APPROVE));
    }

    private function change(Request $request, int $batch, int $row, callable $values): RedirectResponse
    {
        DB::transaction(function () use ($request, $batch, $row, $values) {
            // Locked, so that an approval in the same moment cannot start on a half-changed row.
            $batch = $this->visible($request)->lockForUpdate()->findOrFail($batch);
            abort_unless($this->editable($request, $batch), 409);
            $record = $batch->records()->lockForUpdate()->findOrFail($row);
            abort_if($record->finished(), 409);
            $record->fill($values($record));
            (new Importer($batch))->refresh($record);
        });

        return back()->with('success', 'saved');
    }

    private function mapping(Request $request, ImportBatch $batch): array
    {
        $saved = $batch->options ?? [];
        $sheets = Spreadsheet::sheets(Storage::path($batch->path));
        $sheet = min(max(0, $request->integer('sheet', $saved['sheet'] ?? 0)), count($sheets) - 1);
        $kind = in_array($request->query('kind'), Fields::KINDS) ? $request->query('kind') : $saved['kind'] ?? 'student';
        $sample = $this->sample($batch, $sheet);
        $header = $request->has('header_row') ? $request->integer('header_row') : (($saved['sheet'] ?? $sheet) === $sheet ? $saved['header_row'] ?? null : null);
        $header = min(max(0, $header ?? $this->guessHeader($sample, $kind)), self::PREVIEW_ROWS);
        $width = max([0, ...array_map(count(...), $sample)]);
        $headings = array_pad($sample[$header] ?? [], $width, '');
        $same = $saved && $saved['sheet'] === $sheet && $saved['header_row'] === $header && $saved['kind'] === $kind;

        return [
            'sheets' => $sheets, 'sheet' => $sheet, 'header_row' => $header, 'kind' => $kind, 'headings' => $headings,
            'sample' => array_map(fn ($number, $cells) => ['number' => $number, 'cells' => array_pad($cells, $width, '')], array_keys($sample), $sample),
            'columns' => $same ? array_pad($saved['columns'], $width, null) : Fields::suggest($headings, $kind),
            'fields' => Fields::for($kind),
            'repeatable' => Fields::REPEATABLE,
            'options' => Placement::options(AccessScope::for($request->user())),
        ];
    }

    /** @return array<int, list<string>> the first rows, by their number in the file */
    private function sample(ImportBatch $batch, int $sheet): array
    {
        $sample = [];
        foreach (Spreadsheet::rows(Storage::path($batch->path), $sheet) as $number => $cells) {
            if ($number > self::PREVIEW_ROWS) {
                break;
            }
            $sample[$number] = $cells;
        }

        return $sample;
    }

    /** Department files often start with a title line; the header is the row with the most known headings. */
    private function guessHeader(array $sample, string $kind): int
    {
        $scores = array_map(fn ($cells) => count(array_filter(Fields::suggest($cells, $kind))), $sample);

        return $scores && max($scores) > 0 ? array_search(max($scores), $scores) : 1;
    }

    private function rows(Request $request, ImportBatch $batch)
    {
        $status = in_array($request->query('status'), self::ROW_STATUSES) ? $request->query('status') : null;
        $scope = AccessScope::for($request->user());
        $page = $batch->records()->when($status, fn ($q) => $q->where('status', $status))->orderBy('row_number')->paginate(25)->withQueryString();
        $ids = $page->getCollection()->flatMap(fn (ImportRecord $r) => [$r->person_id, $r->match_person_id, ...array_column($r->matches ?? [], 'person_id')])->filter()->unique();
        // Matches in other departments are counted, but not named.
        $people = $scope->people(Person::withTrashed())->whereIn('id', $ids)->with('contacts', 'city')->get()->keyBy('id');
        $changeable = $scope->people(Person::query(), true)->whereIn('id', $ids)->pluck('id')->flip();

        return $page->through(function (ImportRecord $r) use ($people, $changeable) {
            $matches = collect($r->matches);

            return [
                ...$r->only('id', 'row_number', 'status', 'resolution', 'match_person_id', 'notes'),
                'mapped' => (object) $r->mapped,
                'errors' => array_values($r->errors ?? []),
                'person_id' => $people->has($r->person_id) ? $r->person_id : null,
                'rows' => $matches->filter(fn ($m) => isset($m['row']))->values(),
                'people' => $matches->filter(fn ($m) => $people->has($m['person_id'] ?? 0))->map(fn ($m) => [
                    ...$people[$m['person_id']]->only('id', 'full_name', 'full_name_latin', 'father_name'), 'reason' => $m['reason'],
                    'date_of_birth' => $people[$m['person_id']]->date_of_birth?->toDateString(),
                    'contacts' => $people[$m['person_id']]->contacts->pluck('value_normalized'),
                    'changeable' => $changeable->has($m['person_id']),
                ])->values(),
                'hidden' => $matches->filter(fn ($m) => isset($m['person_id']) && $m['reason'] !== 'family' && ! $people->has($m['person_id']))->count(),
            ];
        });
    }
}
