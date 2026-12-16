<?php
declare(strict_types=1);

/** POST /api/admin/logout.php - ends the admin session. */

require __DIR__ . '/../bootstrap.php';

Http::allowMethod('POST');
Auth::requireAdmin('POST');
Auth::logout();

Http::ok(['signed_out' => true]);
