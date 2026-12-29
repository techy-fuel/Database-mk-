<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The website spells this branch نسیبہ. The institution confirmed نسیمہ (Naseema Noor) on 2026-12-29. */
return new class extends Migration
{
    public function up(): void
    {
        // Only where nobody has corrected it already. The code stays: it is the website's page address.
        DB::table('branches')->where(['code' => 'madrasa-naseeba-noor', 'name_ur' => 'مدرسہ نسیبہ نور'])->update(['name_ur' => 'مدرسہ نسیمہ نور']);
        DB::table('branches')->where('code', 'madrasa-naseeba-noor')->whereNull('name_en')->update(['name_en' => 'Madrasa Naseema Noor']);
    }

    public function down(): void {}
};
