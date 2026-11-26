<?php

use App\Services\ArchiveDatabaseMigration;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Schema\Blueprint;

beforeEach(function () {
    config()->set('database.connections.archive_test_source', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]);
    config()->set('database.connections.archive_test_destination', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]);

    $databases = app(DatabaseManager::class);
    $this->source = $databases->connection('archive_test_source');
    $this->destination = $databases->connection('archive_test_destination');

    foreach ([$this->source, $this->destination] as $connection) {
        $connection->getSchemaBuilder()->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamps();
        });
        $connection->getSchemaBuilder()->create('media_tombstones', function (Blueprint $table): void {
            $table->id();
            $table->string('youtube_id')->unique();
            $table->string('reason');
            $table->timestamps();
        });
    }
});

afterEach(function () {
    $databases = app(DatabaseManager::class);
    $databases->purge('archive_test_source');
    $databases->purge('archive_test_destination');
});

it('previews an archive database transfer without changing the destination', function () {
    $this->source->table('users')->insert([
        'id' => 7,
        'name' => 'Archive Owner',
        'email' => 'owner@example.com',
        'created_at' => '2026-11-26 10:00:00',
        'updated_at' => '2026-11-26 10:00:00',
    ]);

    $stats = app(ArchiveDatabaseMigration::class)->migrate($this->source, $this->destination);

    expect($stats)->toBe([
        'tables' => 2,
        'rows' => 1,
        'copied' => 0,
        'verified' => 0,
    ])->and($this->destination->table('users')->count())->toBe(0);
});

it('copies IDs and archive records then verifies every row', function () {
    $this->source->table('users')->insert([
        'id' => 7,
        'name' => 'Archive Owner',
        'email' => 'owner@example.com',
        'created_at' => '2026-11-26 10:00:00',
        'updated_at' => '2026-11-26 10:00:00',
    ]);
    $this->source->table('media_tombstones')->insert([
        'id' => 42,
        'youtube_id' => 'ABCDEFGHIJK',
        'reason' => 'deleted_by_user',
        'created_at' => '2026-11-26 10:00:00',
        'updated_at' => '2026-11-26 10:00:00',
    ]);

    $stats = app(ArchiveDatabaseMigration::class)->migrate(
        $this->source,
        $this->destination,
        write: true,
        chunkSize: 1,
    );

    expect($stats)->toBe([
        'tables' => 2,
        'rows' => 2,
        'copied' => 2,
        'verified' => 2,
    ])->and($this->destination->table('users')->where('id', 7)->value('email'))->toBe('owner@example.com')
        ->and($this->destination->table('media_tombstones')->where('id', 42)->value('youtube_id'))->toBe('ABCDEFGHIJK');
});

it('refuses to copy into a destination that already contains archive data', function () {
    $this->destination->table('users')->insert([
        'id' => 1,
        'name' => 'Existing User',
        'email' => 'existing@example.com',
        'created_at' => '2026-11-26 10:00:00',
        'updated_at' => '2026-11-26 10:00:00',
    ]);

    app(ArchiveDatabaseMigration::class)->migrate($this->source, $this->destination, write: true);
})->throws(RuntimeException::class, 'The destination contains archive data: users. Use a new, empty database.');
