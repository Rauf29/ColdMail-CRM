<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            if (!Schema::hasColumn('contacts', 'timezone')) {
                $table->string('timezone', 64)->nullable()->after('website');
            }
            if (!Schema::hasColumn('contacts', 'follow_up_at')) {
                $table->timestamp('follow_up_at')->nullable()->index()->after('notes');
            }
        });

        Schema::table('email_messages', function (Blueprint $table) {
            if (!Schema::hasColumn('email_messages', 'ai_intent')) {
                $table->string('ai_intent', 32)->nullable()->index()->after('classification');
            }
        });
    }

    public function down(): void
    {
        Schema::table('email_messages', function (Blueprint $table) {
            if (Schema::hasColumn('email_messages', 'ai_intent')) {
                $table->dropColumn('ai_intent');
            }
        });

        Schema::table('contacts', function (Blueprint $table) {
            $cols = array_filter(['timezone', 'follow_up_at'], fn ($c) => Schema::hasColumn('contacts', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
