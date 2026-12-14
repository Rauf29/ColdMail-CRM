<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('contacts', 'unsubscribe_token')) {
            Schema::table('contacts', function (Blueprint $table) {
                $table->string('unsubscribe_token', 64)->nullable()->index()->after('validation_status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('contacts', 'unsubscribe_token')) {
            Schema::table('contacts', function (Blueprint $table) {
                $table->dropColumn('unsubscribe_token');
            });
        }
    }
};
