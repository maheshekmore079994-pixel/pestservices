<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            // Organization-level preferences that are not worth their own tables yet (messaging channel, enabled events).
            $table->json('settings')->nullable()->after('default_locale');
        });

        Schema::create('outbound_messages', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 16); // sms | whatsapp
            $table->string('template', 64); // appointment.scheduled, visit.completed, ...
            $table->string('locale', 10)->default('en');
            $table->string('recipient_type', 16); // client | staff | test
            $table->string('recipient_id', 40)->nullable();
            $table->string('recipient_name')->nullable();
            $table->string('to_phone', 32); // E.164
            $table->text('body');
            $table->string('status', 16)->default('queued'); // queued | sent | logged | failed | skipped
            $table->string('provider', 32)->nullable();
            $table->string('provider_message_id', 120)->nullable();
            $table->text('error')->nullable();
            $table->string('related_type', 120)->nullable();
            $table->string('related_id', 40)->nullable();
            $table->unsignedBigInteger('triggered_by')->nullable();
            $table->string('idempotency_key', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestampTz('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'created_at']);
            $table->index(['organization_id', 'status']);
            $table->index(['related_type', 'related_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_messages');
        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn('settings');
        });
    }
};
