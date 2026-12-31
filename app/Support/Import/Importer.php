<?php

namespace App\Support\Import;

use App\Models\AuditLog;
use App\Models\City;
use App\Models\CommunicationConsent;
use App\Models\DuplicateCandidate;
use App\Models\ImportBatch;
use App\Models\ImportRecord;
use App\Models\Person;
use App\Models\User;
use App\Support\AccessScope;
use App\Support\Alumni;
use App\Support\DuplicateFinder;
use App\Support\Messaging\Channels;
use App\Support\Messaging\Reach;
use App\Support\Normalize;
use App\Support\PersonWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Checks the rows of one file, and later saves the approved ones. */
final class Importer
{
    public const MAX_ROWS = 20000;

    private readonly RowReader $reader;

    public function __construct(private readonly ImportBatch $batch)
    {
        // Whoever approves, a file can only place people where its uploader may place them.
        $this->reader = new RowReader($batch, AccessScope::for($batch->uploader));
    }

    public function check(string $path): void
    {
        $this->batch->records()->delete();
        $options = $this->batch->options;
        $seen = [];
        $rows = [];
        $empty = $count = 0;

        foreach (Spreadsheet::rows($path, $options['sheet']) as $number => $cells) {
            if ($number <= $options['header_row']) {
                continue;
            }
            if (implode('', $cells) === '') {
                $empty++;

                continue;
            }
            if (++$count > self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => __('messages.import_too_many', ['max' => self::MAX_ROWS])]);
            }
            $mapped = $this->mapped($cells);
            $result = $this->evaluate($mapped);
            $earlier = $this->sameInFile($result['keys'], $number, $seen);
            if ($earlier && $result['status'] === 'ready') {
                $result['status'] = 'duplicate';
            }
            $rows[] = [
                'import_batch_id' => $this->batch->id, 'row_number' => $number,
                'raw' => json_encode($cells, JSON_UNESCAPED_UNICODE), 'mapped' => json_encode((object) $mapped, JSON_UNESCAPED_UNICODE),
                'status' => $result['status'], 'errors' => json_encode((object) $result['errors'], JSON_UNESCAPED_UNICODE),
                'matches' => json_encode([...$earlier, ...$result['matches']]), 'notes' => json_encode($result['notes'], JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ];
            if (count($rows) === 200) {
                ImportRecord::insert($rows);
                $rows = [];
            }
        }
        ImportRecord::insert($rows);
        // Blank lines below the last person are normal in Excel; the count is still reported.
        $this->batch->update(['options' => [...$options, 'empty_rows' => $empty]]);
    }

    /**
     * @return array{input: array, keys: array, status: string, errors: array<string, string>, matches: list<array>, notes: list<string>}
     */
    public function evaluate(array $mapped, ?string $resolution = null): array
    {
        ['input' => $input, 'errors' => $errors, 'notes' => $notes] = $this->reader->read($mapped);
        $keys = DuplicateFinder::keys($input);
        $matches = DuplicateFinder::match($keys);
        $reasons = array_column($matches, 'reason');
        if (in_array('registration', $reasons) && $resolution !== 'create') {
            // Not a mistake in the row: it is a person who is already here.
            unset($errors['registration_no']);
        }

        return ['input' => $input, 'keys' => $keys, 'errors' => $errors, 'matches' => $matches, 'notes' => $notes, 'status' => match (true) {
            $resolution === 'skip' => 'skipped',
            $errors !== [] => 'invalid',
            $resolution === null && array_diff($reasons, ['family']) !== [] => 'duplicate',
            default => 'ready',
        }];
    }

    /** Checks one row again after a correction or a decision. */
    public function refresh(ImportRecord $record): void
    {
        $result = $this->evaluate($record->mapped, $record->resolution);
        // "Same as row 12" still holds while row 12 is waiting; once saved, it is found as a person instead.
        $rows = array_filter(array_column($record->matches ?? [], 'reason', 'row'));
        $waiting = $rows ? $this->batch->records()->whereIn('row_number', array_keys($rows))->whereIn('status', ['ready', 'duplicate', 'invalid'])->pluck('row_number')->all() : [];
        $earlier = array_map(fn ($row) => ['row' => $row, 'reason' => $rows[$row]], $waiting);
        if ($earlier && $record->resolution === null && $result['status'] === 'ready') {
            $result['status'] = 'duplicate';
        }
        $record->update(['status' => $result['status'], 'errors' => $result['errors'], 'matches' => [...$earlier, ...$result['matches']], 'notes' => $result['notes']]);
    }

    public function import(User $approver): void
    {
        $scope = AccessScope::for($approver);
        // The list is fixed first: reading it in pages while the statuses change would skip rows.
        foreach ($this->batch->records()->where('status', 'ready')->orderBy('row_number')->pluck('id') as $id) {
            DB::transaction(fn () => $this->importRow($id, $approver, $scope));
        }
        // Rows that looked like another row can now be compared with the saved people.
        foreach ($this->batch->records()->where('status', 'duplicate')->pluck('id') as $id) {
            $this->refresh(ImportRecord::findOrFail($id));
        }
    }

    private function importRow(int $id, User $approver, AccessScope $scope): void
    {
        $record = ImportRecord::lockForUpdate()->findOrFail($id);
        if ($record->status !== 'ready') {
            return;
        }
        // Again, because people may have changed since the check, or an earlier row was the same person.
        $result = $this->evaluate($record->mapped, $record->resolution);
        if ($result['status'] !== 'ready') {
            $record->update(['status' => $result['status'], 'errors' => $result['errors'], 'matches' => $result['matches']]);

            return;
        }
        $input = $result['input'];
        if (isset($input['new_city'])) {
            $input['city_id'] = $this->city($input['new_city']);
        }

        try {
            // A nested transaction: if the row fails, everything it saved is taken back.
            [$person, $notes] = DB::transaction(fn () => $record->resolution === 'update'
                ? $this->fill($scope->people(Person::query(), true)->lockForUpdate()->findOr($record->match_person_id, fn () => throw ValidationException::withMessages(['person' => __('messages.import_person_gone')])), $input, $approver)
                : [$this->create($input, $approver, $result['matches']), []]);
        } catch (ValidationException $e) {
            $record->update(['status' => 'invalid', 'errors' => array_map(fn ($m) => $m[0], $e->errors())]);

            return;
        }
        $record->update(['status' => $record->resolution === 'update' ? 'updated' : 'imported', 'person_id' => $person->id, 'notes' => [...$result['notes'], ...$notes]]);
    }

    private function create(array $input, User $approver, array $matches): Person
    {
        $person = PersonWriter::save($approver, new Person, PersonWriter::validate($input, null));
        AuditLog::record('person.created', $person, null, ['import_batch_id' => $this->batch->id, ...PersonWriter::snapshot($person)]);
        $this->attach($person, $input);
        $this->consents($person, $person->contacts()->pluck('id')->all(), $input, $approver);
        foreach ($matches as $match) {
            if ($match['reason'] !== 'family') {
                // Somebody looked at both and said they are two people.
                DuplicateCandidate::suggest($person->id, $match['person_id'], $match['reason']);
                DuplicateCandidate::where(['person_a_id' => min($person->id, $match['person_id']), 'person_b_id' => max($person->id, $match['person_id']), 'status' => 'open'])
                    ->update(['status' => 'dismissed', 'reviewed_by' => $approver->id]);
            }
        }

        return $person;
    }

    /**
     * Fills what is empty and adds new contacts. A value that differs is kept as it was and reported.
     *
     * @return array{Person, list<string>}
     */
    private function fill(Person $person, array $input, User $approver): array
    {
        $old = PersonWriter::snapshot($person);
        $notes = [];
        $merged = [];
        foreach (['full_name', 'full_name_latin', 'father_name', 'gender', 'date_of_birth', 'city_id', 'area', 'address', 'notes'] as $field) {
            $mine = $field === 'date_of_birth' ? $person->date_of_birth?->toDateString() : $person->$field;
            $theirs = $input[$field] ?? null;
            $merged[$field] = $mine ?? $theirs;
            if (filled($mine) && filled($theirs) && Normalize::name((string) $mine) !== Normalize::name((string) $theirs)) {
                $notes[] = __('messages.import_kept', ['field' => __("validation.attributes.$field"), 'value' => $field === 'city_id' ? City::find($theirs)?->name_ur ?? City::find($theirs)?->name_en : $theirs]);
            }
        }
        $known = $person->contacts()->get();
        $merged['contacts'] = $known->map(fn ($c) => ['type' => $c->type, 'value' => $c->value_raw, 'belongs_to' => $c->belongs_to])
            ->concat(collect($input['contacts'])->reject(fn ($c) => $known->contains('value_normalized', Normalize::contact($c['type'], $c['value']))))->all();
        $guardians = $person->guardianships()->get()->map->only('guardian_name', 'relation')->all();
        $merged['guardians'] = $guardians ?: $input['guardians'];
        $merged['custom'] = array_replace($input['custom'], $person->customFieldValues()->pluck('value', 'custom_field_id')->all());

        PersonWriter::save($approver, $person, PersonWriter::validate($merged, $person));
        $new = PersonWriter::snapshot($person);
        if ($old !== $new) {
            AuditLog::record('person.updated', $person, $old, ['import_batch_id' => $this->batch->id, ...$new]);
        }
        array_push($notes, ...$this->consents($person, $person->contacts()->whereNotIn('id', $known->pluck('id'))->pluck('id')->all(), $input, $approver));

        if ($this->hasRecord($person, $input)) {
            $notes[] = __('messages.import_has_record');
            if ($input['record'] === 'graduation') {
                $this->profile($person, $input);
            }
        } else {
            $this->attach($person, $input);
        }

        return [$person, $notes];
    }

    private function hasRecord(Person $person, array $input): bool
    {
        return match ($input['record']) {
            'student' => $person->studentRecords()->where(fn ($q) => $q->where('registration_no', $input['registration_no'])->whereNotNull('registration_no')
                ->orWhereIn('status', $input['status'] === 'active' || $input['status'] === 'suspended' ? ['active', 'suspended'] : [$input['status']]))->exists(),
            'employment' => $person->employmentRecords()->where(['kind' => $input['kind'], 'department_id' => $input['department_id'], 'branch_id' => $input['branch_id']])
                ->when(! $input['ended_on'], fn ($q) => $q->whereNull('ended_on'))->exists(),
            'graduation' => $person->graduations()->where('department_id', $input['department_id'])->where(fn ($q) => $q->where(fn ($y) => $y->whereNotNull('graduation_year')->where('graduation_year', $input['graduation_year']))
                ->orWhere(fn ($y) => $y->whereNotNull('hijri_year')->where('hijri_year', $input['hijri_year'])))->exists(),
            'association' => $person->associations()->where(['association_type' => $input['association_type'], 'department_id' => $input['department_id'], 'branch_id' => $input['branch_id']])->exists(),
        };
    }

    private function attach(Person $person, array $input): void
    {
        $this->reader->attach($input)($person);
        if ($input['record'] === 'graduation') {
            $this->profile($person, $input);
        }
        if ($input['record'] === 'student' && $input['status'] !== 'active') {
            $student = $person->studentRecords()->first();
            $closed = in_array($input['status'], ['graduated', 'left']);
            if ($closed) {
                $student->enrollments()->first()->update(['ends_on' => $input['ended_on'], 'end_reason' => $input['status'] === 'left' ? 'left' : 'completed']);
            }
            $student->update(['status' => $input['status'], 'left_on' => $closed ? $input['ended_on'] : null]);
            Alumni::follow($student->refresh());
        }
    }

    /** Only what is not known yet. */
    private function profile(Person $person, array $input): void
    {
        $known = array_filter($person->alumniRecord()->first()?->only('occupation', 'organisation', 'country') ?? [], filled(...));
        $data = array_filter([...array_intersect_key($input, array_flip(['occupation', 'organisation', 'country'])), ...$known], filled(...));
        if ($data !== []) {
            Alumni::saveProfile($person, $data);
        }
    }

    /**
     * A number in a spreadsheet is not permission to send messages: consent starts as unknown. Only a column
     * that says yes or no counts, and a yes never overrides somebody who has said no.
     *
     * @return list<string> notes for this row
     */
    private function consents(Person $person, array $newContacts, array $input, User $approver): array
    {
        $answer = $input['consent'] ?? null;
        $listed = array_map(fn ($c) => Normalize::contact($c['type'], $c['value']), $input['contacts']);
        $notes = [];
        foreach ($person->contacts()->where('type', '!=', 'landline')->get() as $contact) {
            $listedHere = in_array($contact->value_normalized, $listed, true);
            if ($answer === null ? ! in_array($contact->id, $newContacts) : ! $listedHere) {
                continue;
            }
            $channel = Channels::of($contact->type);
            $row = [
                'person_id' => $person->id, 'contact_id' => $contact->id, 'value_normalized' => $contact->value_normalized, 'channel' => $channel,
                'source' => "import:{$this->batch->id}", 'given_by' => $contact->belongs_to === 'guardian' ? 'guardian' : 'self', 'recorded_by' => $approver->id,
            ];
            if ($answer === null) {
                CommunicationConsent::create([...$row, 'purpose' => 'promotional', 'status' => 'unknown']);

                continue;
            }
            $history = $person->consents()->where('channel', $channel)->where('status', '!=', 'unknown')->get();
            foreach (CommunicationConsent::PURPOSES as $purpose) {
                $now = Reach::latest($history, $purpose, $contact->value_normalized)?->status;
                if ($answer === '1' && $now === 'withdrawn') {
                    $notes[] = __('messages.import_consent_kept', ['value' => $contact->value_normalized]);
                } elseif ($now !== ($answer === '1' ? 'granted' : 'withdrawn')) {
                    // The file does not say when they agreed, so no date is made up.
                    CommunicationConsent::create([...$row, 'purpose' => $purpose, 'status' => $answer === '1' ? 'granted' : 'withdrawn', 'withdrawn_at' => $answer === '1' ? null : now()]);
                }
            }
        }

        return array_values(array_unique($notes));
    }

    private function city(string $name): int
    {
        $id = $this->reader->cityId($name);
        if ($id === null) {
            $id = City::create([preg_match('/\p{Arabic}/u', $name) ? 'name_ur' : 'name_en' => $name])->id;
            $this->reader->cityAdded($id, $name);
        }

        return $id;
    }

    /** @return array<string, string> */
    private function mapped(array $cells): array
    {
        $mapped = [];
        foreach ($this->batch->options['columns'] as $i => $field) {
            $value = $cells[$i] ?? '';
            if ($field && $value !== '') {
                $mapped[$field] = isset($mapped[$field]) ? $mapped[$field].' / '.$value : $value;
            }
        }

        return $mapped;
    }

    /** @return list<array{row: int, reason: string}> the first earlier row that looks like the same person */
    private function sameInFile(array $keys, int $number, array &$seen): array
    {
        $marks = $keys['registration'] !== null ? [['r'.$keys['registration'], 'registration']] : [];
        if ($keys['father'] !== '') {
            foreach ($keys['names'] as $name) {
                $marks[] = ["n$name|{$keys['father']}", 'name_father'];
            }
        }
        foreach ($keys['contacts'] as $contact) {
            $marks[] = ["c$contact", 'contact'];
        }
        $found = [];
        foreach ($marks as [$mark, $reason]) {
            foreach ($seen[$mark] ?? [] as [$row, $names, $birth]) {
                $same = match ($reason) {
                    'registration' => true,
                    'contact' => DuplicateFinder::similar($keys['names'], $names),
                    default => $birth === null || $keys['birth'] === null || $birth === $keys['birth'],
                };
                if ($same) {
                    $found[$row] ??= ['row' => $row, 'reason' => $reason === 'name_father' && $birth && $keys['birth'] ? 'details' : $reason];
                }
            }
            $seen[$mark][] = [$number, $keys['names'], $keys['birth']];
        }

        return array_values($found);
    }
}
