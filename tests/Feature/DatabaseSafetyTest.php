<?php

use Illuminate\Support\Facades\DB;

test('feature tests cannot resolve the development database connection', function () {
    expect(fn () => DB::connection('mysql'))
        ->toThrow(InvalidArgumentException::class, 'Database connection [mysql] not configured.');
});

test('an unsafe database configuration stops the lazy schema refresh', function (string $key, mixed $value) {
    $connection = DB::connection();

    config([$key => $value]);

    expect(fn () => $connection->select('select 1'))
        ->toThrow(RuntimeException::class, 'Feature tests require the testing environment, uncached configuration, and a SQLite :memory: database without connection overrides.');
})->with([
    'non-SQLite default' => ['database.default', 'mysql'],
    'unexpected driver on the SQLite connection' => ['database.connections.sqlite.driver', 'mysql'],
    'persistent SQLite database' => ['database.connections.sqlite.database', 'database.sqlite'],
    'connection URL override' => ['database.connections.sqlite.url', 'sqlite:///database.sqlite'],
    'read override' => ['database.connections.sqlite.read', ['database' => 'database.sqlite']],
    'write override' => ['database.connections.sqlite.write', ['database' => 'database.sqlite']],
]);
