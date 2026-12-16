<?php
declare(strict_types=1);

/**
 * Creates or updates an admin account.
 * Usage: php scripts/create_admin.php <email> <name> [password]
 * With no password, a random one is generated and printed once.
 */

require __DIR__ . '/../api/bootstrap.php';

$email = $argv[1] ?? '';
$name = $argv[2] ?? '';
$password = $argv[3] ?? '';

if ($email === '' || $name === '') {
    fwrite(STDERR, "usage: php scripts/create_admin.php <email> <name> [password]\n");
    exit(2);
}
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "invalid email\n");
    exit(2);
}

$generated = false;
if ($password === '') {
    $password = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'Az'), '=');
    $generated = true;
}
if (strlen($password) < 12) {
    fwrite(STDERR, "password must be at least 12 characters\n");
    exit(2);
}

$pdo = Db::pdo();
$stmt = $pdo->prepare(
    'INSERT INTO admins (email, name, password_hash) VALUES (?, ?, ?)
     ON DUPLICATE KEY UPDATE name = VALUES(name), password_hash = VALUES(password_hash)'
);
$stmt->execute([strtolower($email), $name, password_hash($password, PASSWORD_DEFAULT)]);

echo "admin {$email} saved\n";
if ($generated) {
    echo "password: {$password}\n";
}
