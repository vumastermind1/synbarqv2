<?php
declare(strict_types=1);

/**
 * Single message resource.
 *
 * GET    /api/admin/message.php?id=N   message with its notes
 * PATCH  /api/admin/message.php?id=N   {status?, assigned_to?}  (assigned_to: null/0 clears)
 * DELETE /api/admin/message.php?id=N   soft delete (sets deleted_at, row is kept)
 */

require __DIR__ . '/../bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
Http::allowMethod('GET', 'PATCH', 'DELETE');
$admin = Auth::requireAdmin($method);

$id = (string) ($_GET['id'] ?? '');
if (!ctype_digit($id) || (int) $id < 1) {
    Http::error(422, 'validation_failed', 'A numeric message id is required.', ['id' => ['Must be a message id.']]);
}
$messageId = (int) $id;

function load_message(int $id): array
{
    $stmt = Db::pdo()->prepare(
        'SELECT m.*, a.name AS assigned_name FROM contact_messages m
           LEFT JOIN admins a ON a.id = m.assigned_to
          WHERE m.id = ?'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        Http::error(404, 'not_found', 'Message not found.');
    }
    return $row;
}

if ($method === 'GET') {
    $row = load_message($messageId);
    $notes = Db::pdo()->prepare(
        'SELECT n.id, n.body, n.created_at, n.admin_id, a.name AS admin_name
           FROM contact_message_notes n
           LEFT JOIN admins a ON a.id = n.admin_id
          WHERE n.message_id = ? ORDER BY n.id ASC'
    );
    $notes->execute([$messageId]);

    Http::ok([
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'email' => $row['email'],
        'company' => $row['company'],
        'message' => $row['message'],
        'status' => $row['status'],
        'assigned_to' => $row['assigned_to'] === null ? null : (int) $row['assigned_to'],
        'assigned_name' => $row['assigned_name'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
        'deleted_at' => $row['deleted_at'],
        'notes' => array_map(static fn (array $n): array => [
            'id' => (int) $n['id'],
            'body' => $n['body'],
            'created_at' => $n['created_at'],
            'admin_id' => $n['admin_id'] === null ? null : (int) $n['admin_id'],
            'admin_name' => $n['admin_name'],
        ], $notes->fetchAll()),
    ]);
}

if ($method === 'DELETE') {
    $row = load_message($messageId);
    if ($row['deleted_at'] !== null) {
        Http::ok(['id' => $messageId, 'deleted_at' => $row['deleted_at'], 'already_deleted' => true]);
    }
    Db::pdo()->prepare('UPDATE contact_messages SET deleted_at = UTC_TIMESTAMP() WHERE id = ? AND deleted_at IS NULL')
        ->execute([$messageId]);
    Log::event('message_soft_deleted', ['message_id' => $messageId, 'admin_id' => (int) $admin['id']]);
    $fresh = load_message($messageId);
    Http::ok(['id' => $messageId, 'deleted_at' => $fresh['deleted_at'], 'already_deleted' => false]);
}

// PATCH
$body = Http::jsonBody();
$row = load_message($messageId);
if ($row['deleted_at'] !== null) {
    Http::error(409, 'message_deleted', 'This message is in the trash. Restore it before changing it.');
}
if (!array_key_exists('status', $body) && !array_key_exists('assigned_to', $body)) {
    Http::error(422, 'validation_failed', 'Send status and/or assigned_to.', [
        'status' => ['Provide status or assigned_to.'],
    ]);
}

$statuses = ['new', 'assigned', 'in_progress', 'replied', 'closed'];
$errors = [];
$sets = [];
$params = [];

if (array_key_exists('status', $body)) {
    $status = is_string($body['status']) ? $body['status'] : '';
    if (!in_array($status, $statuses, true)) {
        $errors['status'][] = 'Status must be one of: ' . implode(', ', $statuses) . '.';
    } else {
        $sets[] = 'status = ?';
        $params[] = $status;
    }
}

$assignProvided = false;
$assignee = null;
if (array_key_exists('assigned_to', $body)) {
    $assignProvided = true;
    $value = $body['assigned_to'];
    if ($value === null || $value === 0 || $value === '0' || $value === '') {
        $sets[] = 'assigned_to = NULL';
    } elseif (is_int($value) || (is_string($value) && ctype_digit($value))) {
        $assignee = (int) $value;
        $exists = Db::pdo()->prepare('SELECT 1 FROM admins WHERE id = ?');
        $exists->execute([$assignee]);
        if ($exists->fetchColumn() === false) {
            $errors['assigned_to'][] = 'That admin does not exist.';
        } else {
            $sets[] = 'assigned_to = ?';
            $params[] = $assignee;
        }
    } else {
        $errors['assigned_to'][] = 'assigned_to must be an admin id or null.';
    }
}

if ($errors !== []) {
    Http::error(422, 'validation_failed', 'Please correct the highlighted fields.', $errors);
}

// Assigning a brand new message moves it out of the "new" tray, unless a status was sent too.
if ($assignProvided && $assignee !== null && !array_key_exists('status', $body) && $row['status'] === 'new') {
    $sets[] = 'status = ?';
    $params[] = 'assigned';
}
if ($assignProvided && $assignee === null && !array_key_exists('status', $body) && $row['status'] === 'assigned') {
    $sets[] = 'status = ?';
    $params[] = 'new';
}

$params[] = $messageId;
Db::pdo()->prepare('UPDATE contact_messages SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);

Log::event('message_updated', ['message_id' => $messageId, 'admin_id' => (int) $admin['id']]);

$fresh = load_message($messageId);
Http::ok([
    'id' => (int) $fresh['id'],
    'status' => $fresh['status'],
    'assigned_to' => $fresh['assigned_to'] === null ? null : (int) $fresh['assigned_to'],
    'assigned_name' => $fresh['assigned_name'],
    'updated_at' => $fresh['updated_at'],
]);
