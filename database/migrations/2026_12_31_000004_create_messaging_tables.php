<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communication_consents', function (Blueprint $table) {
            // The exact number or email agreed to. Without it, changing a contact would carry the consent over.
            $table->string('value_normalized')->nullable()->after('contact_id');
        });
        DB::statement('UPDATE communication_consents c JOIN person_contacts p ON p.id = c.contact_id SET c.value_normalized = p.value_normalized');

        Schema::table('suppressions', function (Blueprint $table) {
            $table->foreignId('recorded_by')->nullable()->after('reason')->constrained('users')->restrictOnDelete();
        });

        Schema::create('audience_segments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('filters');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10);
            $table->string('name');
            $table->string('language', 2);
            $table->string('purpose', 15);
            $table->string('subject')->nullable();
            $table->text('body');
            $table->boolean('is_active')->default(true);
            // Meta's own answer about a WhatsApp template. Empty until it has been sent to Meta.
            $table->string('provider_template_id')->nullable()->index();
            $table->string('provider_status', 30)->nullable();
            $table->string('provider_category', 30)->nullable();
            $table->string('provider_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['channel', 'name', 'language']);
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('segment_id')->constrained('audience_segments')->restrictOnDelete();
            $table->foreignId('template_id')->constrained('message_templates')->restrictOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 15)->default('draft')->index();
            // Fixed at approval: a simulated campaign can never turn into a real one, or be reported as one.
            $table->string('driver', 5)->nullable();
            $table->json('audience')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('person_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('person_contacts')->nullOnDelete();
            $table->string('address')->nullable();
            $table->string('status', 12);
            $table->string('reason', 20)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'person_id']);
            // One message per number, even when brothers and sisters share their father's phone.
            $table->unique(['campaign_id', 'address']);
            $table->index(['campaign_id', 'status', 'next_attempt_at']);
        });

        Schema::create('message_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_recipient_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('attempt');
            $table->string('status', 12);
            $table->string('provider_message_id')->nullable()->unique();
            $table->string('provider_user_id')->nullable()->index();
            $table->integer('error_code')->nullable();
            $table->string('error')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 15);
            $table->char('dedupe_key', 64)->unique();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['webhook_events', 'message_logs', 'campaign_recipients', 'campaigns', 'message_templates', 'audience_segments'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('suppressions', fn (Blueprint $table) => $table->dropConstrainedForeignId('recorded_by'));
        Schema::table('communication_consents', fn (Blueprint $table) => $table->dropColumn('value_normalized'));
    }
};
