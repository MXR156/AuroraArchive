<?php

namespace App\Services;

use Illuminate\Database\Connection;
use RuntimeException;
use Throwable;

class ArchiveDatabaseMigration
{
    /**
     * @var list<string>
     */
    private const TABLES = [
        'users',
        'password_reset_tokens',
        'sources',
        'media',
        'media_files',
        'download_attempts',
        'youtube_credentials',
        'watch_history',
        'media_source',
        'playlists',
        'media_playlist',
        'media_tombstones',
        'filmot_credentials',
    ];

    /**
     * @param  callable(string): void|null  $progress
     * @return array{tables: int, rows: int, copied: int, verified: int}
     */
    public function migrate(
        Connection $source,
        Connection $destination,
        bool $write = false,
        int $chunkSize = 250,
        ?callable $progress = null,
    ): array {
        $tables = $this->migrationTables($source, $destination);
        $sourceCounts = $this->tableCounts($source, $tables);
        $destinationCounts = $this->tableCounts($destination, $tables);

        $populatedTables = array_filter($destinationCounts, fn (int $count): bool => $count > 0);
        if ($populatedTables !== []) {
            throw new RuntimeException('The destination contains archive data: '.implode(', ', array_keys($populatedTables)).'. Use a new, empty database.');
        }

        $totalRows = array_sum($sourceCounts);
        foreach ($sourceCounts as $table => $count) {
            if ($progress !== null) {
                $progress($table.': '.$count.' row'.($count === 1 ? '' : 's'));
            }
        }

        if (! $write) {
            return [
                'tables' => count($tables),
                'rows' => $totalRows,
                'copied' => 0,
                'verified' => 0,
            ];
        }

        $copied = 0;

        $destination->beginTransaction();

        try {
            foreach ($tables as $table) {
                $source->table($table)
                    ->orderBy($this->orderingColumn($source, $table))
                    ->chunk($chunkSize, function ($rows) use ($destination, $table, &$copied, $progress): void {
                        $records = $rows->map(fn (object $row): array => (array) $row)->all();

                        if ($records !== []) {
                            $destination->table($table)->insert($records);
                            $copied += count($records);
                            if ($progress !== null) {
                                $progress('Copied '.$table.': '.count($records).' rows');
                            }
                        }
                    });
            }

            $verified = $this->verifyCounts($destination, $sourceCounts);
            $destination->commit();
        } catch (Throwable $exception) {
            $destination->rollBack();

            throw $exception;
        }

        return [
            'tables' => count($tables),
            'rows' => $totalRows,
            'copied' => $copied,
            'verified' => $verified,
        ];
    }

    /**
     * @return list<string>
     */
    private function migrationTables(Connection $source, Connection $destination): array
    {
        $sourceSchema = $source->getSchemaBuilder();
        $destinationSchema = $destination->getSchemaBuilder();
        $tables = [];

        foreach (self::TABLES as $table) {
            if (! $sourceSchema->hasTable($table)) {
                continue;
            }

            if (! $destinationSchema->hasTable($table)) {
                throw new RuntimeException("The destination is missing the {$table} table. Run Laravel migrations first.");
            }

            $sourceColumns = $sourceSchema->getColumnListing($table);
            $destinationColumns = $destinationSchema->getColumnListing($table);
            $missingColumns = array_diff($sourceColumns, $destinationColumns);

            if ($missingColumns !== []) {
                throw new RuntimeException("The destination {$table} table is missing columns: ".implode(', ', $missingColumns).'.');
            }

            $tables[] = $table;
        }

        if ($tables === []) {
            throw new RuntimeException('The SQLite source does not contain any AuroraArchive tables.');
        }

        return $tables;
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, int>
     */
    private function tableCounts(Connection $connection, array $tables): array
    {
        $counts = [];

        foreach ($tables as $table) {
            $counts[$table] = $connection->table($table)->count();
        }

        return $counts;
    }

    /**
     * @param  array<string, int>  $sourceCounts
     */
    private function verifyCounts(Connection $destination, array $sourceCounts): int
    {
        $verified = 0;

        foreach ($sourceCounts as $table => $sourceCount) {
            $destinationCount = $destination->table($table)->count();

            if ($sourceCount !== $destinationCount) {
                throw new RuntimeException("Verification failed for {$table}: expected {$sourceCount} rows, found {$destinationCount}.");
            }

            $verified += $destinationCount;
        }

        return $verified;
    }

    private function orderingColumn(Connection $connection, string $table): string
    {
        $columns = $connection->getSchemaBuilder()->getColumnListing($table);

        return in_array('id', $columns, true) ? 'id' : $columns[0];
    }
}
