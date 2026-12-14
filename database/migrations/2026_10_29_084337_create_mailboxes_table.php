<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailboxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider')->default('gmail');
            $table->string('email_address')->index();
            $table->enum('connection_status', ['connected', 'needs_reauth', 'rate_limited', 'suspended', 'paused'])->default('connected');
            $table->text('encrypted_access_token')->nullable();
            $table->text('encrypted_refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->unsignedInteger('daily_limit_current')->default(10);
            $table->unsignedInteger('daily_limit_target')->default(30);
            $table->unsignedInteger('custom_cap')->nullable();
            $table->unsignedTinyInteger('ramp_step')->default(1);
            $table->timestamp('ramp_started_at')->nullable();
            $table->string('ramp_paused_reason')->nullable();
            $table->unsignedInteger('min_interval_seconds')->default(180);
            $table->timestamp('warmup_confirmed_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_history_id')->nullable();
            $table->string('paused_reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'connection_status']);
        });

        Schema::create('mailbox_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->date('date')->index();
            $table->unsignedInteger('sent_new')->default(0);
            $table->unsignedInteger('sent_followup')->default(0);
            $table->unsignedInteger('bounced')->default(0);
            $table->unsignedInteger('errors')->default(0);
            $table->timestamps();

            $table->unique(['mailbox_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailbox_daily_stats');
        Schema::dropIfExists('mailboxes');
    }
};
