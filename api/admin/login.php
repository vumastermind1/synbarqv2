<?php
declare(strict_types=1);

/** POST /api/admin/login.php - exchanges email + password for an admin session. */

require __DIR__ . '/../bootstrap.php';

Http::allowMethod('POST');

$body = Http::jsonBody();
$email = strtolower(Http::input($body, 'email') ?? '');
$password = $body['password'] ?? '';

$errors = [];
if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    $errors['email'][] = 'Enter your email address.';
}
if (!is_string($password) || $password === '') {
    $errors['password'][] = 'Enter your password.';
}
if ($errors !== []) {
    Http::error(422, 'validation_failed', 'Please correct the highlighted fields.', $errors);
}

$ipHash = Auth::clientIpHash();
$window = 900;
if (!Limit::hit("login:{$ipHash}", 10, $window)) {
    header('Retry-After: ' . Limit::retryAfter($window));
    Log::event('login_rate_limited', ['ip_hash' => $ipHash]);
    Http::error(429, 'rate_limited', 'Too many sign-in attempts. Try again in a few minutes.');
}

// Constant-shaped verification so an unknown email costs the same as a wrong password.
$dummyHash = '$2y$12$ib4FK1csiHbrvWvlhvg/IuELmViLuYA3ZBTs8VGtEVMNxTPMi5ica';
$stmt = Db::pdo()->prepare('SELECT id, email, name, password_hash FROM admins WHERE email = ?');
$stmt->execute([$email]);
$admin = $stmt->fetch();

$valid = password_verify($password, $admin['password_hash'] ?? $dummyHash) && $admin !== false;

if (!$valid) {
    Log::event('login_failed', ['email' => $email, 'ip_hash' => $ipHash]);
    Http::error(401, 'invalid_credentials', 'Email or password is incorrect.');
}

$pdo = Db::pdo();
$pdo->prepare('UPDATE admins SET last_login_at = UTC_TIMESTAMP() WHERE id = ?')->execute([(int) $admin['id']]);
Auth::login((int) $admin['id']);

Log::event('login_succeeded', ['admin_id' => (int) $admin['id']]);

Http::ok([
    'id' => (int) $admin['id'],
    'email' => $admin['email'],
    'name' => $admin['name'],
    'csrf_token' => $_SESSION['csrf'],
]);
