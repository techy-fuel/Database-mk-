<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\LoginHistory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    public function audit(Request $request): Response
    {
        $filters = $request->validate(['action' => ['nullable', 'string', 'max:60']]);

        return Inertia::render('Activity/Audit', [
            'entries' => AuditLog::with('user:id,name,deleted_at')
                ->when($filters['action'] ?? null, fn ($q, $a) => $q->where('action', $a))
                ->latest('id')->paginate(25)->withQueryString()
                ->through(fn (AuditLog $a) => [
                    'id' => $a->id,
                    'user' => $a->user?->name,
                    'action' => $a->action,
                    'subject' => $a->auditable_id ? class_basename($a->auditable_type).' #'.$a->auditable_id : null,
                    'old' => $a->old_values,
                    'new' => $a->new_values,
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
