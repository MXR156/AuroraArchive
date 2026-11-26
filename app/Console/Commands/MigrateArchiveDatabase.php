<?php

namespace App\Console\Commands;

use App\Services\ArchiveDatabaseMigration;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Throwable;

#[Signature('archive:migrate-database
    {source : Absolute path to the source SQLite database}
    {--write : Copy the records after validating both databases}
    {--chunk=250 : Number of source records read per batch}')]
#[Description('Safely copy an AuroraArchive SQLite database into the configured MySQL or MariaDB database')]
class MigrateArchiveDatabase extends Command
{
    public function handle(ArchiveDatabaseMigration $migration, DatabaseManager $databases): int
    {
        $sourcePath = realpath((string) $this->argument('source'));
        if ($sourcePath === false || ! File::isFile($sourcePath) || ! File::isReadable($sourcePath)) {
            $this->error('The SQLite source must be an existing, readable file.');

            return self::FAILURE;
        }

        $destination = $databases->connection();
        if (! in_array($destination->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->error('Configure DB_CONNECTION=mysql or DB_CONNECTION=mariadb before running this command.');

            return self::FAILURE;
        }

        $chunkSize = (int) $this->option('chunk');
        if ($chunkSize < 1 || $chunkSize > 1000) {
            $this->error('--chunk must be between 1 and 1000.');

            return self::FAILURE;
        }

        Config::set('database.connections.archive_migration_source', [
            'driver' => 'sqlite',
            'database' => $sourcePath,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
            'transaction_mode' => 'DEFERRED',
        ]);
        $databases->purge('archive_migration_source');

        $write = (bool) $this->option('write');
        if (! $write) {
            $this->warn('Dry run only. No database records will be changed.');
        }

        try {
            $stats = $migration->migrate(
                $databases->connection('archive_migration_source'),
                $destination,
                $write,
                $chunkSize,
                fn (string $message) => $this->line($message),
            );
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            $databases->disconnect('archive_migration_source');
        }

        $this->newLine();
        $this->table(['Tables', 'Source rows', 'Copied', 'Verified'], [[
            $stats['tables'], $stats['rows'], $stats['copied'], $stats['verified'],
        ]]);

        if (! $write) {
            $this->info('Validation passed. Stop the queue and scheduler, then rerun with --write.');
        } else {
            $this->info('Migration completed and every copied table passed row-count verification.');
        }

        return self::SUCCESS;
    }
}
