<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Department;
use Illuminate\Database\Seeder;

/**
 * The 22 departments and 6 branches published on maahadulkhalil.com and confirmed by
 * the project owner on 2026-12-29. Codes are the website's own page addresses.
 * The main campus in Bahadurabad is called Markaz and runs every department (confirmed 2026-12-29).
 * The website misspells Madrasa Naseema Noor as نسیبہ; its code keeps the website's address.
 * Other English names were not supplied, so they stay empty instead of being invented.
 */
class OrganisationSeeder extends Seeder
{
    private const DEPARTMENTS = [
        'quran-karim-hifz-o-nazra' => 'قرآن کریم (حفظ و ناظرہ)',
        'dars-e-nizami-aalim-course' => 'درس نظامی (آٹھ سالہ عالم دین کورس)',
        'dars-e-nizami-qism-arabi' => 'درس نظامی (القسم العربی اولیٰ تا خامسہ)',
        'darul-ifta' => 'دارالافتاء',
        'takhassus-fi-al-ifta-do-sala' => 'تخصص فی الافتاء (دو سالہ)',
        'takhassus-fi-al-lughat-al-arabia' => 'تخصص فی اللغۃ العربیہ (ایک سالہ عربی ادب کورس)',
        'takhassus-fi-uloom-ul-hadith' => 'تخصص فی علوم الحدیث (ایک سالہ)',
        'fiqh-al-muamalat-al-maliya-wal-tijariya' => 'فقہ المعاملات المالیۃ والتجاریۃ (ایک سالہ کورس)',
        'sahafati-arabi-diploma' => 'صحافتی عربی ڈپلومہ (چار ماہی ایڈوانس صحافتی عربی شارٹ کورس)',
        'dars-e-nizami-qism-ul-banat' => 'درس نظامی قسم البنات (چھ سالہ عالمہ کورس)',
        'darasat-e-deeniyah' => 'شعبہ دراسات دینیہ (بنین و بنات، دو سالہ)',
        'fahm-e-deen-nisab-khawateen' => 'فہم دین نصاب (برائے خواتین، ایک سالہ)',
        'al-khalil-academy' => 'الخلیل اکیڈمی (چھ سالہ اولیول مع درجہ اولیٰ و مکمل ترجمہ قرآن)',
        'al-khalil-huffaz-school-english-medium' => 'الخلیل حفاظ اسکول انگلش میڈیم (پانچ سالہ میٹرک سائنس مع درجہ اولیٰ)',
        'al-khalil-institute-of-religious-sciences-and-tarbiyah' => 'الخلیل انسٹیٹیوٹ آف ریلیجیس سائنس اینڈ تربیہ (شارٹ کورسز)',
        'smart-hifz-program' => 'اسمارٹ حفظ پروگرام (حفظ مع اولیول پرائمری)',
        'tazkiya-o-islah' => 'شعبہ تزکیہ و اصلاح (خانقاہی و تربیتی مجالس)',
        'dawat-o-irshad' => 'شعبہ دعوت و ارشاد (عوام میں دینی آگاہی و بیداری کا نظم)',
        'makatib-quraniyah' => 'شعبہ مکاتب قرآنیہ',
        'dawat-o-tarbiyat-naw-muslimeen' => 'شعبہ دعوت و تربیت نو مسلمین',
        'al-khalil-welfare' => 'الخلیل ویلفیئر (شعبہ رفاہی خدمات)',
        'nashr-o-ishaat' => 'شعبہ نشر و اشاعت: سلوک و احسان (اردو)، رسالہ المجد (عربی)',
    ];

    private const BRANCHES = [
        'maahad-ush-shaikh-zakariya' => 'معہد الشیخ زکریا',
        'madrasatur-rasheed' => 'مدرسۃ الرشید',
        'markaz-ul-imdad' => 'مرکز الامداد',
        'maahad-ul-khalil-kathore' => 'معہد الخلیل الاسلامی (کیمپس II، کاٹھور)',
        'madrasa-naseeba-noor' => 'مدرسہ نسیمہ نور',
        'maahad-un-noor-lil-banat' => 'معہد النور للبنات',
    ];

    private const ENGLISH = ['madrasa-naseeba-noor' => 'Madrasa Naseema Noor'];

    public function run(): void
    {
        foreach ([Department::class => self::DEPARTMENTS, Branch::class => self::BRANCHES] as $model => $rows) {
            $order = 0;
            foreach ($rows as $code => $name) {
                // firstOrCreate: names corrected later by the institution are never overwritten.
                $model::withTrashed()->firstOrCreate(['code' => $code], ['name_ur' => $name, 'name_en' => self::ENGLISH[$code] ?? null, 'sort_order' => ++$order]);
            }
        }

        $markaz = Branch::withTrashed()->firstOrCreate(['code' => 'markaz'], ['name_ur' => 'مرکز', 'name_en' => 'Markaz', 'is_main' => true]);
        if ($markaz->wasRecentlyCreated) {
            $markaz->departments()->attach(Department::pluck('id'));
        }
    }
}
