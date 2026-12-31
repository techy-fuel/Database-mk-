<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\AudienceSegment;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Campaign;
use App\Models\City;
use App\Models\Course;
use App\Models\CustomField;
use App\Models\Department;
use App\Models\ImportBatch;
use App\Models\LoginHistory;
use App\Models\MessageTemplate;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class ActivityController extends Controller
{
    /** Entries about anything else can hold names, numbers and notes of people from every department. */
    private const WITHOUT_PERSONAL_DATA = [User::class, Role::class, Department::class, Branch::class, Course::class, SchoolClass::class, AcademicSession::class,
        City::class, CustomField::class, Campaign::class, MessageTemplate::class, AudienceSegment::class, ImportBatch::class];

    public function audit(Request $request): Response
    {
        $filters = $request->validate(['action' => ['nullable', 'string', 'max:60']]);

        $everything = $request->user()->can(Permissions::PEOPLE_VIEW) && $request->user()->can(Permissions::PEOPLE_VIEW_ALL);

        return Inertia::render('Activity/Audit', [
            'entries' => AuditLog::with('user:id,name,deleted_at')
                ->when($filters['action'] ?? null, fn ($q, $a) => $q->where('action', $a))
                ->latest('id')->paginate(25)->withQueryString()
                ->through(fn (AuditLog $a) => [
                    'id' => $a->id,
                    'user' => $a->user?->name,
                    'action' => $a->action,
                    'subject' => $a->auditable_id ? class_basename($a->auditable_type).' #'.$a->auditable_id : null,
                    'hidden' => $hidden = ! $everything && $a->auditable_type !== null && ! in_array($a->auditable_type, self::WITHOUT_PERSONAL_DATA) && ($a->old_values || $a->new_values),
                    'old' => $hidden ? null : $a->old_values,
                    'new' => $hidden ? null : $a->new_values,
                    'ip' => $a->ip,
                    'at' => $a->created_at,
                ]),
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
            'filters' => (object) $filters,
        ]);
    }

    public function signIns(Request $request): Response
    {
        $filters = $request->validate(['event' => ['nullable', Rule::in(['login', 'logout', 'failed', 'failed_2fa'])]]);

        return Inertia::render('Activity/SignIns', [
            'entries' => LoginHistory::with('user:id,name,deleted_at')
                ->when($filters['event'] ?? null, fn ($q, $e) => $q->where('event', $e))
                ->latest('id')->paginate(25)->withQueryString()
                ->through(fn (LoginHistory $h) => [
                    'id' => $h->id,
                    'user' => $h->user?->name,
                    'email' => $h->email_attempted,
                    'event' => $h->event,
                    'ip' => $h->ip,
                    'at' => $h->occurred_at,
                ]),
            'filters' => (object) $filters,
        ]);
    }
}
