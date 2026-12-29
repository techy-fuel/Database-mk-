<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An alumnus is a person with a graduation, not a second profile.
        Schema::create('graduations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->restrictOnDelete();
            // Empty for graduates from before student records were kept.
            $table->foreignId('student_record_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('graduation_year')->nullable()->index();
            $table->unsignedSmallInteger('hijri_year')->nullable()->index();
            $table->string('certificate_no', 60)->nullable();
            $table->timestamps();
            $table->index(['department_id', 'branch_id']);
        });
        DB::statement('ALTER TABLE graduations ADD CONSTRAINT graduation_has_year CHECK (graduation_year IS NOT NULL OR hijri_year IS NOT NULL)');

        Schema::create('alumni_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained()->restrictOnDelete();
            $table->string('occupation')->nullable();
            $table->string('organisation')->nullable();
            $table->char('country', 2)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('alumni_engagements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->restrictOnDelete();
            $table->string('type', 15);
            $table->date('occurred_on');
            $table->string('note', 1000);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at')->nullable();
            $table->string('location')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('audience', 15)->default('everyone');
            $table->unsignedInteger('capacity')->nullable();
            $table->string('status', 15)->default('planned');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('event_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->foreignId('person_id')->constrained()->restrictOnDelete();
            $table->string('attendance', 10)->default('unknown');
            $table->foreignId('registered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('marked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'person_id']);
        });

        // Students who were already marked as graduated.
        DB::statement("INSERT INTO graduations (person_id, student_record_id, department_id, branch_id, course_id, graduation_year, created_at, updated_at)
            SELECT s.person_id, s.id, e.department_id, e.branch_id, e.course_id, YEAR(s.left_on), NOW(), NOW()
            FROM student_records s JOIN enrollments e ON e.id = (SELECT MAX(x.id) FROM enrollments x WHERE x.student_record_id = s.id)
            WHERE s.status = 'graduated' AND s.left_on IS NOT NULL");
    }

    public function down(): void
    {
        foreach (['event_registrations', 'events', 'alumni_engagements', 'alumni_records', 'graduations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
