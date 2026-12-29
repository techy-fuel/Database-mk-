<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\City;
use App\Models\Course;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Department;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The institution's own lists. Entries are switched off, never deleted, because
 * people's history points at them.
 */
class SetupController extends Controller
{
    private const MODELS = [
        'departments' => Department::class, 'branches' => Branch::class, 'courses' => Course::class, 'classes' => SchoolClass::class,
        'sessions' => AcademicSession::class, 'cities' => City::class, 'fields' => CustomField::class,
    ];

    public function index(string $type): Response
    {
        $query = $this->model($type)::query();
        match ($type) {
            'departments' => $query->with('branches:id')->orderBy('sort_order'),
            'branches' => $query->orderByDesc('is_main')->orderBy('sort_order'),
            'sessions' => $query->orderByDesc('starts_on'),
            default => $query->orderBy('id'),
        };
        $rows = $query->get();

        return Inertia::render('Setup', [
            'type' => $type,
            'types' => array_keys(self::MODELS),
            'rows' => $type === 'departments'
                ? $rows->map(fn (Department $d) => [...$d->withoutRelations()->toArray(), 'branch_ids' => $d->branches->pluck('id')])
                : $rows,
            'departments' => Department::orderBy('sort_order')->get(['id', 'name_ur', 'name_en']),
            'branches' => Branch::orderByDesc('is_main')->orderBy('sort_order')->get(['id', 'name_ur', 'name_en']),
            'courses' => Course::orderBy('id')->get(['id', 'name_ur', 'name_en']),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        return $this->save($request, $type, new ($this->model($type)));
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        return $this->save($request, $type, $this->model($type)::findOrFail($id));
    }

    private function save(Request $request, string $type, Model $row): RedirectResponse
    {
        $data = $request->validate($this->rules($type, $row));
        $branches = $data['branch_ids'] ?? null;
        unset($data['branch_ids']);

        DB::transaction(function () use ($type, $row, $data, $branches) {
            $old = $row->exists ? $this->snapshot($type, $row) : null;
            if (! $row->exists && in_array($type, ['departments', 'branches'])) {
                $data['sort_order'] = 1 + (int) $row->newQuery()->max('sort_order');
            }
            if ($type === 'sessions' && $data['is_current']) {
                AcademicSession::where('is_current', true)->whereKeyNot($row->getKey() ?? 0)->update(['is_current' => false]);
            }
            $row->fill($data)->save();
            if ($row instanceof Department) {
                $row->branches()->sync($branches);
            }
            $new = $this->snapshot($type, $row->refresh());
            if ($old !== $new) {
                AuditLog::record($old ? 'setup.updated' : 'setup.created', $row, $old, $new);
            }
        });

        return back()->with('success', 'saved');
    }

    private function snapshot(string $type, Model $row): array
    {
        return [
            ...collect($row->withoutRelations()->attributesToArray())->except('id', 'created_at', 'updated_at', 'deleted_at', 'sort_order')->all(),
            ...($row instanceof Department ? ['branch_ids' => $row->branches()->orderBy('branches.id')->pluck('branches.id')->all()] : []),
        ];
    }

    private function rules(string $type, Model $row): array
    {
        $name = ['nullable', 'string', 'max:255'];
        $names = ['name_en' => $name, 'name_ur' => ['required_without:name_en', ...$name], 'is_active' => ['required', 'boolean']];
        $code = ['code' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/', Rule::unique($row->getTable())->ignore($row)]];
        // Moving an entry that people already use would silently rewrite their history.
        $fixed = fn (string $column, string $table) => $row->exists
            ? ['required', Rule::in([$row->getAttribute($column)])] : ['required', 'integer', "exists:$table,id"];

        return match ($type) {
            'departments' => [...$names, ...$code, 'name_ur' => ['required', 'string', 'max:255'], 'branch_ids' => ['present', 'array'], 'branch_ids.*' => ['integer', 'distinct', 'exists:branches,id']],
            'branches' => [...$names, ...$code, 'name_ur' => ['required', 'string', 'max:255'], 'city' => $name, 'address' => $name],
            'courses' => [...$names, 'department_id' => $fixed('department_id', 'departments')],
            'classes' => [...$names, 'course_id' => $fixed('course_id', 'courses'), 'branch_id' => $fixed('branch_id', 'branches')],
            'sessions' => [
                'name' => ['required', 'string', 'max:60', Rule::unique('academic_sessions')->ignore($row)],
                'hijri_label' => ['nullable', 'string', 'max:60'],
                'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
                'is_current' => ['required', 'boolean'],
            ],
            'cities' => $names,
            'fields' => [...$names, 'is_required' => ['required', 'boolean'], 'data_type' => $row->exists && CustomFieldValue::where('custom_field_id', $row->getKey())->exists()
                ? ['required', Rule::in([$row->getAttribute('data_type')])] : ['required', Rule::in(['text', 'number', 'date', 'boolean'])]],
        };
    }

    /** @return class-string<Model> */
    private function model(string $type): string
    {
        return self::MODELS[$type] ?? abort(404);
    }
}
