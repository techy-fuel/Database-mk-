<?php

namespace App\Support;

use App\Models\AlumniRecord;
use App\Models\AuditLog;
use App\Models\Graduation;
use App\Models\Person;
use App\Models\StudentRecord;
use Illuminate\Validation\Rule;
use libphonenumber\PhoneNumberUtil;
use Locale;

/** Graduations and what alumni do now, shared by the pages and the import. */
final class Alumni
{
    private const FIELDS = ['student_record_id', 'department_id', 'branch_id', 'course_id', 'graduation_year', 'hijri_year', 'certificate_no'];

    /** @return list<string> two-letter codes */
    public static function countries(): array
    {
        $codes = PhoneNumberUtil::getInstance()->getSupportedRegions();
        sort($codes);

        return $codes;
    }

    public static function countryName(string $code, string $locale): string
    {
        return Locale::getDisplayRegion("-$code", $locale);
    }

    public static function profileRules(): array
    {
        return [
            'occupation' => ['nullable', 'string', 'max:255'],
            'organisation' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', Rule::in(self::countries())],
        ];
    }

    /** The Hijri year that began in a Gregorian year, give or take one. */
    public static function hijri(int $year): int
    {
        return (int) floor(($year - 622) * 33 / 32);
    }

    /** Called whenever a student's status changes, so the graduation can never disagree with the student record. */
    public static function follow(StudentRecord $student): void
    {
        $linked = Graduation::firstWhere('student_record_id', $student->id);
        if ($student->status !== 'graduated') {
            if ($linked) {
                AuditLog::record('graduation.removed', $student->person, self::snapshot($linked));
                $linked->delete();
            }

            return;
        }
        $latest = $student->enrollments()->first();
        $place = $latest->only('department_id', 'branch_id', 'course_id');
        $year = $student->left_on->year;
        // One entered by hand before the student record was completed is the same graduation.
        $graduation = $linked ?? Graduation::where(['person_id' => $student->person_id, 'department_id' => $latest->department_id, 'graduation_year' => $year])
            ->whereNull('student_record_id')->where(fn ($q) => $q->whereNull('course_id')->orWhere('course_id', $latest->course_id))->first() ?? new Graduation;
        $old = $graduation->exists ? self::snapshot($graduation) : null;
        $graduation->fill([...$place, 'person_id' => $student->person_id, 'student_record_id' => $student->id, 'graduation_year' => $year])->save();
        if ($old !== self::snapshot($graduation)) {
            AuditLog::record($old ? 'graduation.updated' : 'graduation.created', $student->person, $old, self::snapshot($graduation));
        }
    }

    public static function saveProfile(Person $person, array $data): void
    {
        $fields = ['occupation', 'organisation', 'country'];
        $record = AlumniRecord::firstOrNew(['person_id' => $person->id]);
        $old = $record->exists ? $record->only($fields) : null;
        $record->fill(array_intersect_key($data, array_flip($fields)))->save();
        $new = array_replace(array_fill_keys($fields, null), array_intersect_key($record->getAttributes(), array_flip($fields)));
        if ($old !== $new) {
            AuditLog::record('alumni.updated', $person, $old, $new);
        }
    }

    public static function snapshot(Graduation $graduation): array
    {
        $values = array_replace(array_fill_keys(self::FIELDS, null), array_intersect_key($graduation->getAttributes(), array_flip(self::FIELDS)));

        return ['graduation_id' => $graduation->id, ...$values];
    }
}
