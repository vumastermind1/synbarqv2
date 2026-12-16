<?php
declare(strict_types=1);

/** GET /api/admin/admins.php - assignable admins for the "Assigned to" control. */

require __DIR__ . '/../bootstrap.php';

Http::allowMethod('GET');
Auth::requireAdmin('GET');

$rows = Db::pdo()->query('SELECT id, name, email FROM admins ORDER BY name')->fetchAll();

Http::ok(array_map(static fn (array $row): array => [
    'id' => (int) $row['id'],
    'name' => $row['name'],
    'email' => $row['email'],
], $rows));
