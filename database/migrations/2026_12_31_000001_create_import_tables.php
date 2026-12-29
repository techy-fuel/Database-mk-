<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->string('original_name');
            $table->string('path');
            $table->char('sha256', 64)->index();
            $table->string('status', 12)->default('mapping')->index();
            // What the file holds and how to read it: sheet, header row, columns, values for every row.
            $table->json('options')->nullable();
            $table->string('error')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // One row per filled spreadsheet row, whatever happens to it, so nothing disappears silently.
        Schema::create('import_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('raw');
            $table->json('mapped');
            $table->string('status', 12);
            $table->json('errors')->nullable();
            $table->json('matches')->nullable();
            $table->string('resolution', 10)->nullable();
            $table->foreignId('match_person_id')->nullable()->constrained('people')->restrictOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('people')->restrictOnDelete();
            $table->json('notes')->nullable();
            $table->timestamps();
            $table->unique(['import_batch_id', 'row_number']);
            $table->index(['import_batch_id', 'status', 'row_number']);
        });

        Schema::table('people', function (Blueprint $table) {
            $table->foreignId('merged_into_id')->nullable()->after('photo_path')->constrained('people')->restrictOnDelete();
        });

        Schema::create('duplicate_candidates', function (Blueprint $table) {
            $table->id();
            // The lower number is always person_a, so a pair can exist only once.
            $table->foreignId('person_a_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('person_b_id')->constrained('people')->restrictOnDelete();
            $table->string('reason', 20);
            $table->string('status', 10)->default('open')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['person_a_id', 'person_b_id']);
        });

        Schema::create('person_merges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kept_person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('merged_person_id')->constrained('people')->restrictOnDelete();
            $table->json('snapshot');
            $table->foreignId('merged_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
        });

        Schema::create('export_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('module', 20);
            $table->json('filters');
            $table->json('columns');
            $table->unsignedInteger('row_count');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['export_logs', 'person_merges', 'duplicate_candidates', 'import_records', 'import_batches'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('people', fn (Blueprint $table) => $table->dropConstrainedForeignId('merged_into_id'));
    }
};
