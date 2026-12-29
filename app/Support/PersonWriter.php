<?php

namespace App\Support;

use App\Models\CustomField;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The one place that checks and saves a person's details, for the form and for imports alike. */
final class PersonWriter
{
    public const CONTACT_TYPES = ['mobile', 'whatsapp', 'landline', 'email'];

    public static function validate(array $input, ?Person $person): array
    {
        $fields = CustomField::where('is_active', true)->get();
        $customRules = $fields->mapWithKeys(fn (CustomField $f) => ["custom.{$f->id}" => [
            $f->is_required ? 'required' : 'nullable',
            ...match ($f->data_type) {
                'number' => ['numeric'], 'date' => ['date_format:Y-m-d'], 'boolean' => [Rule::in(['0', '1'])], default => ['string', 'max:1000'],
            },
        ]])->all();

        $data = Validator::make($input, [
            'full_name' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) {
                if (Normalize::name($value) === '') {
                    $fail(__('messages.name_letters'));
                }
            }],
            'full_name_latin' => ['nullable', 'string', 'max:255'],
            'father_name' => ['nullable', 'string', 'max:255'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'area' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'contacts' => ['present', 'array', 'max:15'],
            'contacts.*.type' => ['required', Rule::in(self::CONTACT_TYPES)],
            'contacts.*.value' => ['required', 'string', 'max:255'],
            'contacts.*.belongs_to' => ['required', Rule::in(['self', 'guardian', 'other'])],
            'guardians' => ['present', 'array', 'max:5'],
            'guardians.*.guardian_name' => ['required', 'string', 'max:255'],
            'guardians.*.relation' => ['required', 'string', 'max:60'],
            'custom' => ['nullable', 'array'],
            ...$customRules,
        ], [], $fields->mapWithKeys(fn ($f) => ["custom.{$f->id}" => $f->name_en ?? $f->name_ur])->all())->validate();

        $errors = [];
        foreach ($data['contacts'] as $i => $contact) {
            $normalized = Normalize::contact($contact['type'], $contact['value']);
            // A number saved earlier, for example by an import, may stay even if it is not valid.
            $known = ! $normalized && $person?->contacts()->where(['type' => $contact['type'], 'value_raw' => $contact['value']])->exists();
            if (! $normalized && ! $known) {
                $errors["contacts.$i.value"] = __($contact['type'] === 'email' ? 'messages.bad_email' : 'messages.bad_phone');
            }
            $data['contacts'][$i]['normalized'] = $normalized ?? trim($contact['value']);
            $data['contacts'][$i]['is_valid'] = $normalized !== null;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    public static function save(User $actor, Person $person, array $data): Person
    {
        $person->fill(collect($data)->only('full_name', 'full_name_latin', 'father_name', 'gender', 'date_of_birth', 'city_id', 'area', 'address', 'notes')->all());
        if (! $person->exists) {
            $person->created_by = $actor->id;
        }
        $person->updated_by = $actor->id;
        $person->save();

        $keep = [];
        foreach ($data['contacts'] as $i => $c) {
            $keep[] = $person->contacts()->updateOrCreate(
                ['type' => $c['type'], 'value_normalized' => $c['normalized'], 'belongs_to' => $c['belongs_to']],
                ['value_raw' => trim($c['value']), 'is_valid' => $c['is_valid'], 'is_primary' => $i === 0],
            )->id;
        }
        $person->contacts()->whereNotIn('id', $keep)->delete();

        $guardians = array_map(fn ($g) => ['guardian_name' => $g['guardian_name'], 'relation' => $g['relation']], $data['guardians']);
        if ($person->guardianships()->get()->map->only('guardian_name', 'relation')->all() !== $guardians) {
            $person->guardianships()->delete();
            $person->guardianships()->createMany($guardians);
        }

        foreach (CustomField::where('is_active', true)->pluck('id') as $id) {
            $value = $data['custom'][$id] ?? null;
            filled($value)
                ? $person->customFieldValues()->updateOrCreate(['custom_field_id' => $id], ['value' => (string) $value])
                : $person->customFieldValues()->where('custom_field_id', $id)->delete();
        }

        return $person;
    }

    public static function snapshot(Person $person): array
    {
        return [
            ...$person->only('full_name', 'full_name_latin', 'father_name', 'gender', 'city_id', 'area', 'address', 'notes'),
            'date_of_birth' => $person->date_of_birth?->toDateString(),
            'contacts' => $person->contacts()->get()->map(fn ($c) => "$c->type/$c->belongs_to: $c->value_raw")->all(),
            'guardians' => $person->guardianships()->get()->map(fn ($g) => "$g->guardian_name ($g->relation)")->all(),
            'custom' => $person->customFieldValues()->orderBy('custom_field_id')->pluck('value', 'custom_field_id')->all(),
        ];
    }
}
