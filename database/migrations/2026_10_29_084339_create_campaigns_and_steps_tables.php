<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->enum('status', ['draft', 'scheduled', 'running', 'paused', 'completed'])->default('draft')->index();
            $table->string('timezone')->default('UTC');
            $table->time('sending_window_start')->default('09:00:00');
            $table->time('sending_window_end')->default('17:00:00');
            $table->json('sending_days')->nullable(); // e.g. [1, 2, 3, 4, 5] for Mon-Fri
            $table->boolean('stop_on_reply')->default(true);
            $table->enum('auto_reply_rule', ['ignore', 'delay_3_days', 'review'])->default('ignore');
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->timestamps();
        });

        Schema::create('campaign_mailboxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['campaign_id', 'mailbox_id']);
        });

        Schema::create('campaign_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('step_number'); // 1 = initial, 2 = follow-up 1, etc.
            $table->unsignedSmallInteger('delay_days')->default(0);
            $table->unsignedSmallInteger('delay_hours')->default(0);
            $table->text('subject_template')->nullable();
            $table->longText('body_template');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['campaign_id', 'step_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_steps');
        Schema::dropIfExists('campaign_mailboxes');
        Schema::dropIfExists('campaigns');
    }
};
