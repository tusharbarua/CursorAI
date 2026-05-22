<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'backup:database {--path= : Output directory}';

    protected $description = 'Create a compressed PostgreSQL database dump';

    public function handle(): int
    {
        $directory = $this->option('path') ?: storage_path('app/backups/db');
        $filename = 'backup_'.now()->format('Y-m-d_His').'.sql.gz';
        $path = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$filename;

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $host = config('database.connections.pgsql.host');
        $port = config('database.connections.pgsql.port');
        $database = config('database.connections.pgsql.database');
        $username = config('database.connections.pgsql.username');
        $password = config('database.connections.pgsql.password');

        putenv('PGPASSWORD='.$password);

        $command = sprintf(
            'pg_dump -h %s -p %s -U %s -d %s | gzip > %s',
            escapeshellarg($host),
            escapeshellarg((string) $port),
            escapeshellarg($username),
            escapeshellarg($database),
            escapeshellarg($path)
        );

        exec($command, $output, $exitCode);

        if ($exitCode !== 0) {
            $this->error('Database backup failed.');

            return self::FAILURE;
        }

        $this->info("Database backup created: {$path}");

        return self::SUCCESS;
    }
}
