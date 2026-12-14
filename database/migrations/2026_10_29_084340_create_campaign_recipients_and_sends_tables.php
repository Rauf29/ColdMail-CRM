<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mailbox_id')->nullable()->constrained('mailboxes')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->enum('status', ['queued', 'in_progress', 'replied', 'bounced', 'unsubscribed', 'paused', 'completed'])->default('queued')->index();
            $table->unsignedSmallInteger('current_step_number')->default(1);
            $table->timestamp('next_step_due_at')->nullable()->index();
            $table->string('thread_id')->nullable()->index();
            $table->timestamp('replied_at')->nullable();
            $table->string('stopped_reason')->nullable();
            $table->string('paused_reason')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'contact_id']);
            $table->index(['mailbox_id', 'status', 'next_step_due_at']);
        });

        Schema::create('email_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_recipient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_step_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->enum('status', ['queued', 'sending', 'sent', 'failed'])->default('queued')->index();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('rfc_message_id')->nullable()->index();
            $table->string('provider_message_id')->nullable()->index();
            $table->string('thread_id')->nullable()->index();
            $table->string('idempotency_key')->unique();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->unique(['campaign_recipient_id', 'campaign_step_id']);
            $table->index(['mailbox_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_sends');
        Schema::dropIfExists('campaign_recipients');
    }
};
