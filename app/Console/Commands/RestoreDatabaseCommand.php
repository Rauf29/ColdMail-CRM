<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class RestoreDatabaseCommand extends Command
{
    protected $signature = 'db:restore {file : Path or filename inside storage/app/backups} {--force : Skip confirmation prompt}';
    protected $description = 'Decrypt and restore an encrypted gzipped CRM backup snapshot';

    public function handle(): int
    {
        $fileArg = $this->argument('file');
        $path = File::exists($fileArg)
            ? $fileArg
            : storage_path('app/backups/' . basename($fileArg));

        if (!File::exists($path)) {
            $this->error("Backup file not found: {$path}");
            return Command::FAILURE;
        }

        if (!$this->option('force') && !$this->confirm("This will overwrite current CRM tables from {$path}. Continue?")) {
            return Command::SUCCESS;
        }

        $encrypted = File::get($path);
        $compressed = base64_decode(Crypt::decryptString($encrypted), true);
        if ($compressed === false) {
            $this->error('Failed to base64 decode decrypted backup.');
            return Command::FAILURE;
        }

        $json = gzdecode($compressed);
        if ($json === false) {
            $this->error('Failed to decompress backup payload.');
            return Command::FAILURE;
        }

        $snapshot = json_decode($json, true);
        if (!is_array($snapshot) || !isset($snapshot['tables']) || !is_array($snapshot['tables'])) {
            $this->error('Invalid backup snapshot structure.');
            return Command::FAILURE;
        }

        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($snapshot) {
                // Truncate in reverse order to respect dependencies
                foreach (array_reverse(array_keys($snapshot['tables'])) as $table) {
                    if (DB::getSchemaBuilder()->hasTable($table)) {
                        DB::table($table)->delete();
                    }
                }

                foreach ($snapshot['tables'] as $table => $rows) {
                    if (!DB::getSchemaBuilder()->hasTable($table) || empty($rows)) {
                        continue;
                    }
                    foreach (array_chunk($rows, 250) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->info('Database restored successfully from snapshot (' . ($snapshot['created_at'] ?? 'unknown date') . ').');
        return Command::SUCCESS;
    }
}
