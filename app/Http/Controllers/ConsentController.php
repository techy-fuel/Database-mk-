<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsPeople;
use App\Models\AuditLog;
use App\Models\CommunicationConsent;
use App\Models\Suppression;
use App\Support\Messaging\Channels;
use App\Support\Messaging\Reach;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Records what a person or guardian said about receiving messages. Entries are added, never changed. */
class ConsentController extends Controller
{
    use FindsPeople;

    public function store(Request $request, int $person): RedirectResponse
    {
        $person = $this->person($request, $person, true);
        $data = $request->validate([
            'contact_id' => ['required', 'integer', Rule::exists('person_contacts', 'id')->where('person_id', $person->id)],
            'purposes' => ['required', 'array', 'min:1'],
            'purposes.*' => [Rule::in(CommunicationConsent::PURPOSES), 'distinct'],
            'status' => ['required', Rule::in(['granted', 'withdrawn'])],
            'given_by' => ['required', Rule::in(['self', 'guardian'])],
            'source' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1990-01-01'],
        ]);
        $contact = $person->contacts()->findOrFail($data['contact_id']);
        $channel = Channels::of($contact->type);
        $this->ensure($channel !== null && $contact->is_valid, 'contact_id', 'contact_unusable');
        if ($data['status'] === 'granted') {
            $this->ensure(! Suppression::where(['channel' => $channel, 'value_normalized' => $contact->value_normalized])->exists(), 'contact_id', 'contact_opted_out');
            $this->ensure($data['given_by'] === 'guardian' || ! Reach::minor($person, Reach::currentStudents(collect([$person->id]))->isNotEmpty()), 'given_by', 'guardian_must_agree');
        }

        DB::transaction(function () use ($request, $person, $data, $contact, $channel) {
            foreach ($data['purposes'] as $purpose) {
                CommunicationConsent::create([
                    'person_id' => $person->id, 'contact_id' => $contact->id, 'value_normalized' => $contact->value_normalized, 'channel' => $channel, 'purpose' => $purpose,
                    'status' => $data['status'], 'source' => $data['source'], 'given_by' => $data['given_by'], 'recorded_by' => $request->user()->id,
                    $data['status'] === 'granted' ? 'consented_at' : 'withdrawn_at' => $data['date'],
                ]);
            }
            AuditLog::record('consent.'.$data['status'], $person, null, ['channel' => $channel, ...array_intersect_key($data, array_flip(['purposes', 'given_by', 'source', 'date']))]);
        });

        return back()->with('success', 'saved');
    }

    private function ensure(bool $valid, string $field, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$field => __("messages.$message", ['age' => config('messaging.consent_age')])]);
        }
    }
}
