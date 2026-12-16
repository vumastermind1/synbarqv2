<?php
declare(strict_types=1);

/** POST /api/admin/restore.php - { message_id } takes a message back out of the trash. */

require __DIR__ . '/../bootstrap.php';

Http::allowMethod('POST');
$admin = Auth::requireAdmin('POST');

$body = Http::jsonBody();
$messageId = $body['message_id'] ?? null;
if (!is_int($messageId) && !(is_string($messageId) && ctype_digit($messageId))) {
    Http::error(422, 'validation_failed', 'A message id is required.', ['message_id' => ['Must be a message id.']]);
}

$stmt = Db::pdo()->prepare('SELECT id, deleted_at FROM contact_messages WHERE id = ?');
$stmt->execute([(int) $messageId]);
$row = $stmt->fetch();
if (!$row) {
    Http::error(404, 'not_found', 'Message not found.');
}

Db::pdo()->prepare('UPDATE contact_messages SET deleted_at = NULL WHERE id = ?')->execute([(int) $messageId]);
Log::event('message_restored', ['message_id' => (int) $messageId, 'admin_id' => (int) $admin['id']]);

Http::ok(['id' => (int) $messageId, 'deleted_at' => null]);
