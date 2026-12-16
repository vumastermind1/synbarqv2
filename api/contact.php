<?php
declare(strict_types=1);

/** POST /api/contact.php - stores a consultation request from the contact form. */

require __DIR__ . '/bootstrap.php';

Http::allowMethod('POST');

$body = Http::jsonBody();

// Honeypot: hidden field a human never fills. Answer like a success so bots learn nothing.
$honeypot = $body['website'] ?? '';
if (is_string($honeypot) && trim($honeypot) !== '') {
    Log::event('contact_honeypot', ['ip_hash' => Auth::clientIpHash()]);
    Http::ok(['id' => null, 'created_at' => gmdate('c')], 201);
}

$errors = Validate::contact($body);
if ($errors !== []) {
    Log::event('contact_validation_failed', ['fields' => array_keys($errors)]);
    Http::error(422, 'validation_failed', 'Please correct the highlighted fields.', $errors);
}

$ipHash = Auth::clientIpHash();
$window = 3600;
if (!Limit::hit("contact:{$ipHash}", 5, $window)) {
    header('Retry-After: ' . Limit::retryAfter($window));
    Log::event('contact_rate_limited', ['ip_hash' => $ipHash]);
    Http::error(429, 'rate_limited', 'Too many messages from this connection. Please try again later.');
}

$pdo = Db::pdo();
$stmt = $pdo->prepare(
    'INSERT INTO contact_messages (name, email, company, message, ip_hash, user_agent)
     VALUES (?, ?, ?, ?, ?, ?)'
);
$stmt->execute([
    Http::input($body, 'name'),
    strtolower((string) Http::input($body, 'email')),
    Http::input($body, 'company') ?: null,
    Http::input($body, 'message'),
    $ipHash,
    mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null,
]);

$id = (int) $pdo->lastInsertId();
$row = $pdo->prepare('SELECT created_at FROM contact_messages WHERE id = ?');
$row->execute([$id]);
$createdAt = $row->fetchColumn();

Log::event('contact_received', ['message_id' => $id]);

Http::ok(['id' => $id, 'created_at' => $createdAt], 201);
