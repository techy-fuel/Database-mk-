<?php

namespace App\Support\Import;

use App\Models\CustomField;
use App\Support\Normalize;

/** The fields a spreadsheet column can go to, and the headings that are recognised without help. */
final class Fields
{
    public const KINDS = ['student', 'teacher', 'staff', 'associated', 'graduate'];

    /** Several columns may go to these, for example "Mobile 1" and "Mobile 2". */
    public const REPEATABLE = ['mobile', 'whatsapp', 'landline', 'email', 'guardian_mobile', 'address', 'notes'];

    private const COMMON = ['full_name', 'full_name_latin', 'father_name', 'gender', 'date_of_birth', 'mobile', 'whatsapp', 'landline', 'email',
        'guardian_name', 'guardian_relation', 'guardian_mobile', 'city', 'area', 'address', 'notes', 'department', 'branch', 'consent'];

    private const EXTRA = [
        'student' => ['registration_no', 'admitted_on', 'admission_year', 'course', 'class', 'starts_on', 'ended_on'],
        'teacher' => ['designation', 'joined_on', 'ended_on'],
        'staff' => ['designation', 'joined_on', 'ended_on'],
        'associated' => ['association_type', 'starts_on', 'ended_on'],
        'graduate' => ['graduation_year', 'course', 'certificate_no', 'occupation', 'organisation', 'country'],
    ];

    private const HEADINGS = [
        'full_name' => ['name', 'full name', 'student name', 'teacher name', 'staff name', 'employee name', 'نام', 'نام طالب علم', 'طالب علم کا نام', 'نام استاد', 'نام طالبہ', 'اسم'],
        'full_name_latin' => ['name in english', 'english name', 'name english', 'name (english)', 'انگریزی نام'],
        'father_name' => ['father name', "father's name", 'fathers name', 'father', 'f name', 's/o', 'ولدیت', 'والد کا نام', 'والد', 'نام والد'],
        'gender' => ['gender', 'sex', 'جنس'],
        'date_of_birth' => ['date of birth', 'dob', 'd.o.b', 'birth date', 'تاریخ پیدائش'],
        'mobile' => ['mobile', 'mobile no', 'mobile number', 'phone', 'phone no', 'phone number', 'contact', 'contact no', 'contact number', 'cell', 'cell no', 'موبائل', 'موبائل نمبر', 'فون', 'فون نمبر', 'رابطہ نمبر', 'نمبر'],
        'whatsapp' => ['whatsapp', 'whatsapp no', 'whatsapp number', 'واٹس ایپ', 'واٹس ایپ نمبر', 'وٹس ایپ نمبر'],
        'landline' => ['landline', 'home phone', 'ptcl', 'گھر کا نمبر'],
        'email' => ['email', 'e-mail', 'email address', 'ای میل'],
        'guardian_name' => ['guardian', 'guardian name', "guardian's name", 'سرپرست', 'سرپرست کا نام'],
        'guardian_relation' => ['relation', 'guardian relation', 'relationship', 'رشتہ'],
        'guardian_mobile' => ['guardian mobile', 'guardian phone', 'guardian contact', 'father mobile', 'father contact', 'father phone', 'parent contact', 'سرپرست کا نمبر', 'والد کا نمبر'],
        'city' => ['city', 'شہر'],
        'area' => ['area', 'town', 'علاقہ'],
        'address' => ['address', 'home address', 'پتہ', 'مکمل پتہ', 'ایڈریس'],
        'notes' => ['notes', 'remarks', 'note', 'کیفیت', 'نوٹ', 'ریمارکس'],
        'department' => ['department', 'dept', 'شعبہ'],
        'branch' => ['branch', 'campus', 'شاخ'],
        'consent' => ['consent', 'message consent', 'whatsapp consent', 'agreed to messages', 'رضامندی', 'پیغامات کی اجازت'],
        'registration_no' => ['registration no', 'registration number', 'reg no', 'reg', 'reg number', 'gr no', 'admission no', 'roll no', 'رجسٹریشن نمبر', 'داخلہ نمبر', 'رجسٹر نمبر'],
        'admitted_on' => ['admission date', 'date of admission', 'تاریخ داخلہ'],
        'admission_year' => ['admission year', 'year of admission', 'سال داخلہ'],
        'course' => ['course', 'program', 'programme', 'کورس'],
        'class' => ['class', 'grade', 'درجہ', 'کلاس'],
        'starts_on' => ['start date', 'from', 'تاریخ آغاز'],
        'ended_on' => ['end date', 'leaving date', 'date of leaving', 'تاریخ اختتام'],
        'designation' => ['designation', 'post', 'position', 'title', 'عہدہ', 'منصب'],
        'joined_on' => ['joining date', 'date of joining', 'joined', 'تاریخ تقرری', 'تاریخ تقرر'],
        'graduation_year' => ['graduation year', 'year of graduation', 'passing year', 'year of passing', 'سال فراغت', 'سن فراغت', 'فراغت'],
        'certificate_no' => ['certificate no', 'certificate number', 'sanad no', 'سند نمبر', 'سند'],
        'occupation' => ['occupation', 'profession', 'job', 'پیشہ', 'مصروفیت', 'موجودہ مصروفیت'],
        'organisation' => ['organisation', 'organization', 'company', 'workplace', 'ادارہ'],
        'country' => ['country', 'ملک'],
        'association_type' => ['type', 'connection', 'تعلق'],
    ];

    /** @return list<string> */
    public static function for(string $kind): array
    {
        return [...self::COMMON, ...self::EXTRA[$kind], ...CustomField::where('is_active', true)->orderBy('id')->pluck('id')->map(fn ($id) => "custom_$id")];
    }

    /**
     * @param  list<string>  $headings
     * @return list<?string> one field, or null, for each column
     */
    public static function suggest(array $headings, string $kind): array
    {
        $allowed = self::for($kind);
        $known = [];
        foreach (self::HEADINGS as $field => $names) {
            foreach ($names as $name) {
                $known[Normalize::name($name)] = $field;
            }
        }
        foreach (CustomField::where('is_active', true)->get() as $custom) {
            $known[Normalize::name($custom->name_en)] = $known[Normalize::name($custom->name_ur)] = "custom_{$custom->id}";
        }
        unset($known['']);

        $used = [];

        return array_map(function (string $heading) use ($known, $allowed, &$used) {
            // "Mobile 2" is another mobile number.
            $key = Normalize::name($heading);
            $field = $known[$key] ?? $known[preg_replace('/\d+$/', '', $key)] ?? null;
            if (! in_array($field, $allowed) || (in_array($field, $used) && ! in_array($field, self::REPEATABLE))) {
                return null;
            }

            return $used[] = $field;
        }, $headings);
    }
}
