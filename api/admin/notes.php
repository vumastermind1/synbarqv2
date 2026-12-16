<?php
declare(strict_types=1);

/** POST /api/admin/notes.php - { message_id, body } appends an internal note to a message. */

require __DIR__ . '/../bootstrap.php';

Http::allowMethod('POST');
$admin = Auth::requireAdmin('POST');

$body = Http::jsonBody();
$messageId = $body['message_id'] ?? null;
$note = Http::input($body, 'body') ?? '';

$errors = [];
if (!is_int($messageId) && !(is_string($messageId) && ctype_digit($messageId))) {
    $errors['message_id'][] = 'A message id is required.';
}
$len = mb_strlen($note);
if ($len < 1) {
    $errors['body'][] = 'Write a note first.';
} elseif ($len > 2000) {
    $errors['body'][] = 'Keep notes under 2000 characters.';
}
if ($errors !== []) {
    Http::error(422, 'validation_failed', 'Please correct the highlighted fields.', $errors);
}

$stmt = Db::pdo()->prepare('SELECT deleted_at FROM contact_messages WHERE id = ?');
$stmt->execute([(int) $messageId]);
$row = $stmt->fetch();
if (!$row) {
    Http::error(404, 'not_found', 'Message not found.');
}
if ($row['deleted_at'] !== null) {
    Http::error(409, 'message_deleted', 'This message is in the trash. Restore it to add notes.');
}

$pdo = Db::pdo();
$pdo->prepare('INSERT INTO contact_message_notes (message_id, admin_id, body) VALUES (?, ?, ?)')
    ->execute([(int) $messageId, (int) $admin['id'], $note]);
$noteId = (int) $pdo->lastInsertId();

Log::event('note_added', ['message_id' => (int) $messageId, 'note_id' => $noteId, 'admin_id' => (int) $admin['id']]);

Http::ok([
    'id' => $noteId,
    'message_id' => (int) $messageId,
    'body' => $note,
    'admin_id' => (int) $admin['id'],
    'admin_name' => $admin['name'],
], 201);
