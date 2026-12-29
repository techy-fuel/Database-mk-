<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['branches', 'departments'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->string('code', 100)->unique();
                $table->string('name_ur');
                $table->string('name_en')->nullable();
                $table->string('name_ar')->nullable();
                if ($name === 'branches') {
                    $table->string('city')->nullable();
                    $table->string('address')->nullable();
                }
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        Schema::create('branch_department', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['branch_id', 'department_id']);
        });

        Schema::create('user_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'department_id', 'branch_id']);
        });

        // An empty scope row must be impossible: it could be misread as "everything".
        DB::statement('ALTER TABLE user_scopes ADD CONSTRAINT user_scopes_not_empty CHECK (department_id IS NOT NULL OR branch_id IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('user_scopes');
        Schema::dropIfExists('branch_department');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('branches');
    }
};
