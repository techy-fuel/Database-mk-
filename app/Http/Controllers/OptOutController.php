<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Suppression;
use App\Support\Messaging\Channels;
use App\Support\Messaging\OptOut;
use App\Support\Normalize;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Numbers and addresses that receive nothing. */
class OptOutController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;

        return Inertia::render('Messaging/OptOuts', [
            'entries' => Suppression::with('recorder')->when($search, fn ($q, $v) => $q->where('value_normalized', 'like', '%'.addcslashes(ltrim(trim($v), '0'), '%_\\').'%'))
                ->latest('id')->paginate(50)->withQueryString()->through(fn (Suppression $s) => [
                    ...$s->only('id', 'channel', 'reason', 'created_at'), 'address' => $s->value_normalized, 'by' => $s->recorder?->name,
                ]),
            'search' => $search,
        ]);
    }

    /** For someone who asked by phone or in person. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::in(Channels::ALL)], 'address' => ['required', 'string', 'max:255'], 'reason' => ['required', 'string', 'max:255']]);
        $address = Normalize::contact($data['channel'] === 'email' ? 'email' : 'mobile', $data['address']);
        if ($address === null) {
            throw ValidationException::withMessages(['address' => __($data['channel'] === 'email' ? 'messages.import_bad_email' : 'messages.import_bad_phone', ['value' => $data['address']])]);
        }
        OptOut::everything($data['channel'], $address, $data['reason']);

        return back()->with('success', 'saved');
    }

    /** Lifts the block. Consent stays withdrawn until it is recorded again on the person's page. */
    public function destroy(Request $request, int $entry): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        DB::transaction(function () use ($entry, $reason) {
            $entry = Suppression::lockForUpdate()->findOrFail($entry);
            AuditLog::record('optout.lifted', $entry, $entry->only('channel', 'value_normalized', 'reason'), ['reason' => $reason]);
            $entry->delete();
        });

        return back()->with('success', 'saved');
    }
}
