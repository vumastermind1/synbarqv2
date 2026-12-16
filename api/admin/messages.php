<?php
declare(strict_types=1);

/**
 * GET /api/admin/messages.php
 * List contact messages. Cursor pagination on id (stable because ids grow with time).
 *
 * Query: status=all|new|assigned|in_progress|replied|closed
 *        view=inbox|deleted|all            (default inbox = not soft-deleted)
 *        assigned=me|unassigned|<admin_id>
 *        q=<free text>                     (name, email, company, message)
 *        cursor=<id of last row on the previous page>
 *        limit=1..100                      (default 25)
 */

require __DIR__ . '/../bootstrap.php';

Http::allowMethod('GET');
$admin = Auth::requireAdmin('GET');

$statuses = ['new', 'assigned', 'in_progress', 'replied', 'closed'];
$status = (string) ($_GET['status'] ?? 'all');
$view = (string) ($_GET['view'] ?? 'inbox');
$assigned = (string) ($_GET['assigned'] ?? '');
$q = trim((string) ($_GET['q'] ?? ''));
$cursor = (string) ($_GET['cursor'] ?? '');
$limit = (string) ($_GET['limit'] ?? '25');

$errors = [];
if ($status !== 'all' && !in_array($status, $statuses, true)) {
    $errors['status'][] = 'Unknown status.';
}
if (!in_array($view, ['inbox', 'deleted', 'all'], true)) {
    $errors['view'][] = 'Unknown view.';
}
if ($cursor !== '' && (!ctype_digit($cursor) || (int) $cursor < 1)) {
    $errors['cursor'][] = 'Cursor must be a message id.';
}
if (!ctype_digit($limit) || (int) $limit < 1 || (int) $limit > 100) {
    $errors['limit'][] = 'Limit must be between 1 and 100.';
}
if ($assigned !== '' && $assigned !== 'me' && $assigned !== 'unassigned' && !ctype_digit($assigned)) {
    $errors['assigned'][] = 'Assigned filter must be me, unassigned or an admin id.';
}
if (mb_strlen($q) > 100) {
    $errors['q'][] = 'Search is limited to 100 characters.';
}
if ($errors !== []) {
    Http::error(422, 'validation_failed', 'Invalid list parameters.', $errors);
}

$where = [];
$params = [];

match ($view) {
    'inbox' => $where[] = 'm.deleted_at IS NULL',
    'deleted' => $where[] = 'm.deleted_at IS NOT NULL',
    default => null,
};

if ($status !== 'all') {
    $where[] = 'm.status = ?';
    $params[] = $status;
}

if ($assigned === 'me') {
    $where[] = 'm.assigned_to = ?';
    $params[] = (int) $admin['id'];
} elseif ($assigned === 'unassigned') {
    $where[] = 'm.assigned_to IS NULL';
} elseif ($assigned !== '') {
    $where[] = 'm.assigned_to = ?';
    $params[] = (int) $assigned;
}

if ($q !== '') {
    $where[] = '(m.name LIKE ? OR m.email LIKE ? OR m.company LIKE ? OR m.message LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    array_push($params, $like, $like, $like, $like);
}

if ($cursor !== '') {
    $where[] = 'm.id < ?';
    $params[] = (int) $cursor;
}

$sql = 'SELECT m.id, m.name, m.email, m.company, m.status, m.assigned_to, a.name AS assigned_name,
               m.created_at, m.updated_at, m.deleted_at,
               LEFT(m.message, 220) AS excerpt,
               (SELECT COUNT(*) FROM contact_message_notes n WHERE n.message_id = m.id) AS note_count
          FROM contact_messages m
          LEFT JOIN admins a ON a.id = m.assigned_to'
    . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
    . ' ORDER BY m.id DESC LIMIT ' . ((int) $limit + 1);

$stmt = Db::pdo()->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$hasMore = count($rows) > (int) $limit;
if ($hasMore) {
    array_pop($rows);
}

$items = array_map(static fn (array $row): array => [
    'id' => (int) $row['id'],
    'name' => $row['name'],
    'email' => $row['email'],
    'company' => $row['company'],
    'status' => $row['status'],
    'assigned_to' => $row['assigned_to'] === null ? null : (int) $row['assigned_to'],
    'assigned_name' => $row['assigned_name'],
    'excerpt' => $row['excerpt'],
    'note_count' => (int) $row['note_count'],
    'created_at' => $row['created_at'],
    'updated_at' => $row['updated_at'],
    'deleted_at' => $row['deleted_at'],
], $rows);

Http::ok([
    'items' => $items,
    'pagination' => [
        'limit' => (int) $limit,
        'has_more' => $hasMore,
        'next_cursor' => $hasMore && $items !== [] ? $items[count($items) - 1]['id'] : null,
    ],
]);
