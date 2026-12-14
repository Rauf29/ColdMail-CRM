<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'db:backup {--keep-days=7 : Days to retain encrypted backups}';
    protected $description = 'Create a gzip-compressed encrypted snapshot backup of outreach CRM tables without plaintext temp files';

    public function handle(): int
    {
        $backupDir = storage_path('app/backups');
        File::ensureDirectoryExists($backupDir);

        $tables = [
            'users',
            'mailboxes',
            'contact_lists',
            'contacts',
            'contact_list_members',
            'campaigns',
            'campaign_steps',
            'campaign_recipients',
            'email_sends',
            'email_messages',
            'suppressions',
            'email_templates',
            'system_settings',
        ];

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, '{"created_at":' . json_encode(now()->toIso8601String()) . ',"tables":{');

        $firstTable = true;
        foreach ($tables as $table) {
            if (!DB::getSchemaBuilder()->hasTable($table)) {
                continue;
            }
            if (!$firstTable) {
                fwrite($stream, ',');
            }
            $firstTable = false;
            fwrite($stream, json_encode($table) . ':[');

            $firstRow = true;
            $query = DB::table($table);
            if (DB::getSchemaBuilder()->hasColumn($table, 'id')) {
                $query->orderBy('id')->chunk(500, function ($rows) use ($stream, &$firstRow) {
                    foreach ($rows as $row) {
                        if (!$firstRow) fwrite($stream, ',');
                        $firstRow = false;
                        fwrite($stream, json_encode($row));
                    }
                });
            } else {
                foreach ($query->cursor() as $row) {
                    if (!$firstRow) fwrite($stream, ',');
                    $firstRow = false;
                    fwrite($stream, json_encode($row));
                }
            }
            fwrite($stream, ']');
        }

        fwrite($stream, '}}');
        rewind($stream);
        $compressed = gzencode(stream_get_contents($stream), 6);
        fclose($stream);

        $encrypted = Crypt::encryptString(base64_encode($compressed));
        $filename = 'backup_' . now()->format('Y-m-d_His') . '.enc';
        File::put($backupDir . DIRECTORY_SEPARATOR . $filename, $encrypted);

        // Prune old backups
        $keepDays = max(1, (int) $this->option('keep-days'));
        $cutoff = now()->subDays($keepDays)->timestamp;
        foreach (File::files($backupDir) as $file) {
            if ($file->getMTime() < $cutoff) {
                File::delete($file->getPathname());
            }
        }

        $this->info("Encrypted compressed backup saved: {$filename}");
        return Command::SUCCESS;
    }
}
