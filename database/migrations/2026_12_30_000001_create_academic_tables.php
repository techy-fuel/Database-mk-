<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The main campus is not one of the six branches, but people belong to it like to any branch.
        Schema::table('branches', fn (Blueprint $table) => $table->boolean('is_main')->default(false)->after('address'));

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $this->names($table);
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $this->names($table);
        });

        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $this->names($table);
        });

        // Dates are Gregorian so that records sort and compare; the Hijri name is shown beside them.
        Schema::create('academic_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('hijri_label', 60)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_current')->default(false);
            $table->timestamps();
        });
    }

    private function names(Blueprint $table): void
    {
        $table->string('name_en')->nullable();
        $table->string('name_ur')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    }

    public function down(): void
    {
        foreach (['academic_sessions', 'classes', 'courses', 'cities'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('is_main'));
    }
};
