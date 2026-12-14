<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            if (!Schema::hasColumn('mailboxes', 'rate_limited_at')) {
                $table->timestamp('rate_limited_at')->nullable()->after('paused_reason');
            }
            if (!Schema::hasColumn('mailboxes', 'rate_limit_hits')) {
                $table->unsignedTinyInteger('rate_limit_hits')->default(0)->after('rate_limited_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $cols = array_filter(['rate_limited_at', 'rate_limit_hits'], fn ($c) => Schema::hasColumn('mailboxes', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
