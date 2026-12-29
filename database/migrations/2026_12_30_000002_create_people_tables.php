<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->string('full_name_latin')->nullable();
            $table->string('father_name')->nullable();
            $table->string('name_search', 520)->index();
            $table->string('father_name_search')->default('')->index();
            $table->string('gender', 10)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->foreignId('city_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('area')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index('created_at');
        });

        Schema::create('person_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('value_raw');
            $table->string('value_normalized');
            $table->string('belongs_to', 10)->default('self');
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_valid')->default(true);
            $table->timestamps();
            // Not unique across people: siblings share a guardian's number.
            $table->unique(['person_id', 'type', 'value_normalized', 'belongs_to'], 'person_contact_unique');
            $table->index(['value_normalized', 'type']);
        });

        Schema::create('guardianships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('guardian_name');
            $table->string('relation', 60);
            $table->timestamps();
        });

        Schema::create('student_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->restrictOnDelete();
            $table->string('registration_no', 60)->nullable()->unique();
            $table->date('admitted_on')->nullable();
            $table->unsignedSmallInteger('admission_year')->nullable()->index();
            $table->string('status', 15)->default('active');
            $table->date('left_on')->nullable();
            $table->string('leaving_reason')->nullable();
            $table->timestamps();
            $table->index(['person_id', 'status']);
            $table->index('status');
        });

        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_record_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->restrictOnDelete();
            $table->foreignId('academic_session_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('end_reason', 15)->nullable();
            // The database itself refuses a second open enrolment for one student record.
            $table->unsignedBigInteger('open_key')->nullable()->virtualAs('IF(ends_on IS NULL, student_record_id, NULL)')->unique();
            $table->timestamps();
            $table->index(['department_id', 'branch_id', 'ends_on']);
        });

        Schema::create('employment_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->restrictOnDelete();
            $table->string('kind', 10);
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('designation');
            $table->date('joined_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->timestamps();
            $table->index(['kind', 'ended_on', 'department_id']);
        });

        // Separate table and permission, so confidential text is never loaded by accident.
        Schema::create('employment_private', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employment_record_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('previous_service')->nullable();
            $table->text('confidential_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('person_associations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->restrictOnDelete();
            $table->string('association_type', 100);
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->timestamps();
        });

        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->string('name_en')->nullable();
            $table->string('name_ur')->nullable();
            $table->string('data_type', 10);
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->foreignId('custom_field_id')->constrained()->restrictOnDelete();
            $table->string('value', 1000);
            $table->timestamps();
            $table->unique(['person_id', 'custom_field_id']);
        });

        Schema::create('saved_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->json('filters');
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        // Used from Phase 3 (imports record where consent came from) and Phase 5 (sending).
        Schema::create('communication_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('person_contacts')->nullOnDelete();
            $table->string('channel', 15);
            $table->string('purpose', 15);
            $table->string('status', 15);
            $table->string('source')->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('given_by', 10)->default('self');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['person_id', 'channel', 'purpose', 'id'], 'consent_lookup');
        });

        Schema::create('suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 15);
            $table->string('value_normalized');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->unique(['channel', 'value_normalized']);
        });
    }

    public function down(): void
    {
        foreach (['suppressions', 'communication_consents', 'saved_filters', 'custom_field_values', 'custom_fields',
            'person_associations', 'employment_private', 'employment_records', 'enrollments', 'student_records',
            'guardianships', 'person_contacts', 'people'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
