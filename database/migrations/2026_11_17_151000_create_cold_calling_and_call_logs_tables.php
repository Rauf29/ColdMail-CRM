<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Enhance Contacts table with direct phone and calling dispositions
        Schema::table('contacts', function (Blueprint $table) {
            if (!Schema::hasColumn('contacts', 'phone')) {
                $table->string('phone', 50)->nullable()->after('website')->index();
            }
            if (!Schema::hasColumn('contacts', 'call_disposition')) {
                $table->string('call_disposition', 50)->nullable()->after('lead_status')->index();
            }
            if (!Schema::hasColumn('contacts', 'last_called_at')) {
                $table->timestamp('last_called_at')->nullable()->after('call_disposition');
            }
            if (!Schema::hasColumn('contacts', 'callback_scheduled_at')) {
                $table->timestamp('callback_scheduled_at')->nullable()->after('last_called_at');
            }
        });

        // 2. Call Logs table for tracking all outbound phone conversations
        Schema::create('call_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->string('twilio_call_sid', 64)->nullable()->index();
            $table->string('from_number', 50)->nullable();
            $table->string('to_number', 50)->index();
            $table->string('call_status', 30)->default('initiated'); // initiated, ringing, in-progress, completed, busy, no-answer, failed, canceled
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->string('disposition', 50)->nullable()->index(); // interested, gatekeeper, left_voicemail, no_answer, not_interested, callback, dnc
            $table->text('notes')->nullable();
            $table->timestamp('callback_at')->nullable();
            $table->string('recording_url', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['contact_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_logs');
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['phone', 'call_disposition', 'last_called_at', 'callback_scheduled_at']);
        });
    }
};
