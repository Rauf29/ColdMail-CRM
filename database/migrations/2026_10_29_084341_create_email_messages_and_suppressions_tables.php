<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_message_id')->index();
            $table->string('thread_id')->index();
            $table->string('rfc_message_id')->nullable()->index();
            $table->string('in_reply_to')->nullable()->index();
            $table->enum('direction', ['incoming', 'outgoing'])->default('incoming')->index();
            $table->enum('classification', ['human_reply', 'auto_reply', 'bounce', 'unsubscribe_request', 'other'])->default('other')->index();
            $table->string('from_email')->index();
            $table->string('from_name')->nullable();
            $table->string('to_email')->index();
            $table->string('subject')->nullable();
            $table->text('body_snippet')->nullable();
            $table->timestamp('received_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('bounce_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_send_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->string('recipient_email')->index();
            $table->enum('bounce_type', ['hard', 'soft'])->default('hard')->index();
            $table->string('status_code')->nullable(); // e.g. 5.1.1, 4.2.2
            $table->text('diagnostic_code')->nullable();
            $table->timestamp('detected_at')->useCurrent();
            $table->timestamps();
        });

        Schema::create('suppressions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('email_normalized')->index();
            $table->enum('reason', ['unsubscribed', 'hard_bounce', 'complaint', 'manual'])->default('manual')->index();
            $table->string('source')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'email_normalized']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppressions');
        Schema::dropIfExists('bounce_events');
        Schema::dropIfExists('email_messages');
    }
};
