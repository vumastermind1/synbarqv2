<?php
declare(strict_types=1);

/** GET /api/admin/session.php - who am I, plus the CSRF token for mutating calls. */

require __DIR__ . '/../bootstrap.php';

Http::allowMethod('GET');
$admin = Auth::requireAdmin('GET');

Http::ok([
    'id' => (int) $admin['id'],
    'email' => $admin['email'],
    'name' => $admin['name'],
    'csrf_token' => $admin['csrf_token'],
]);
