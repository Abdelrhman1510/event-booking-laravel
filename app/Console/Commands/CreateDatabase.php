<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PDO;

class CreateDatabase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:create {name? : The name of the database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new database';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $schemaName = $this->argument('name') ?? config('database.connections.mysql.database');
        $charset = config('database.connections.mysql.charset') ?? 'utf8mb4';
        $collation = config('database.connections.mysql.collation') ?? 'utf8mb4_unicode_ci';

        if ($this->databaseExists($schemaName)) {
            $this->info("Database '{$schemaName}' already exists");
            return Command::SUCCESS;
        }

        try {
            $pdo = $this->getPDOConnection();
            $pdo->exec("CREATE DATABASE `{$schemaName}` CHARACTER SET {$charset} COLLATE {$collation};");
            $this->info("Database '{$schemaName}' created successfully!");
            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Failed to create database: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }

    /**
     * Check if database exists.
     */
    private function databaseExists(string $databaseName): bool
    {
        try {
            $pdo = $this->getPDOConnection();
            $result = $pdo->query("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '{$databaseName}'");
            return $result->rowCount() > 0;
        } catch (\Exception $e) {
            $this->error('Failed to check database: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get PDO connection without selecting a database.
     */
    private function getPDOConnection(): PDO
    {
        $config = config('database.connections.mysql');

        return new PDO(
            'mysql:host=' . $config['host'] . ';port=' . $config['port'],
            $config['username'],
            $config['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    }
}
