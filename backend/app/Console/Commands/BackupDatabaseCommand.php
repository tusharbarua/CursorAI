<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'backup:database {--path= : Output directory}';

    protected $description = 'Create a compressed PostgreSQL database dump';

    public function handle(): int
    {
        $directory = $this->option('path') ?: storage_path('app/backups/db');
        $filename = 'backup_'.now()->format('Y-m-d_His').'.dump';
        $path = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$filename;

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $host = config('database.connections.pgsql.host');
        $port = config('database.connections.pgsql.port');
        $database = config('database.connections.pgsql.database');
        $username = config('database.connections.pgsql.username');
        $password = config('database.connections.pgsql.password');

        if (is_file($path)) {
            $this->error('Refusing to overwrite an existing backup.');

            return self::FAILURE;
        }

        $environment = ['PGPASSWORD' => (string) $password];
        $dump = new Process([
            'pg_dump',
            '--host='.$host,
            '--port='.(string) $port,
            '--username='.$username,
            '--dbname='.$database,
            '--format=custom',
            '--no-owner',
            '--no-acl',
            '--file='.$path,
        ], null, $environment);
        $dump->setTimeout(1800);
        $dump->run();

        if (! $dump->isSuccessful() || ! is_file($path) || filesize($path) === 0) {
            @unlink($path);
            $this->error('Database backup failed validation.');

            return self::FAILURE;
        }

        $validate = new Process(['pg_restore', '--list', $path]);
        $validate->setTimeout(120);
        $validate->run();

        if (! $validate->isSuccessful()) {
            @unlink($path);
            $this->error('Database backup could not be read by pg_restore.');

            return self::FAILURE;
        }

        $this->info("Database backup created: {$path}");

        return self::SUCCESS;
    }
}
