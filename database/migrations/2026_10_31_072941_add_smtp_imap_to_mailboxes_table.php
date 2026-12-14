<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->string('from_name')->nullable()->after('email_address');
            $table->string('smtp_host')->nullable()->after('provider');
            $table->unsignedSmallInteger('smtp_port')->nullable()->after('smtp_host');
            $table->string('smtp_encryption')->nullable()->default('tls')->after('smtp_port'); // tls or ssl
            $table->string('smtp_username')->nullable()->after('smtp_encryption');
            $table->text('encrypted_smtp_password')->nullable()->after('smtp_username');
            $table->string('imap_host')->nullable()->after('encrypted_smtp_password');
            $table->unsignedSmallInteger('imap_port')->nullable()->after('imap_host');
            $table->string('imap_encryption')->nullable()->default('ssl')->after('imap_port');
            $table->string('imap_username')->nullable()->after('imap_encryption');
            $table->text('encrypted_imap_password')->nullable()->after('imap_username');
        });
    }

    public function down(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->dropColumn([
                'from_name',
                'smtp_host',
                'smtp_port',
                'smtp_encryption',
                'smtp_username',
                'encrypted_smtp_password',
                'imap_host',
                'imap_port',
                'imap_encryption',
                'imap_username',
                'encrypted_imap_password',
            ]);
        });
    }
};
