<?php
declare(strict_types=1);

/**
 * GET  /api/admin/posts.php  - list posts (filters: status, view=active|trash, q, cursor, limit)
 * POST /api/admin/posts.php  - create a draft or published post
 */

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../../includes/blog.php';

$admin = Auth::requireAdmin($_SERVER['REQUEST_METHOD'] ?? 'GET');
$pdo = Db::pdo();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $body = Http::jsonBody();
    $result = Blog::validate($body, $pdo, null);
    if ($result['errors'] !== []) {
        Http::error(422, 'validation_failed', 'Some fields are invalid.', $result['errors']);
    }
    $data = $result['data'];
    $stmt = $pdo->prepare(
        'INSERT INTO blog_posts (slug, title, excerpt, category, tags, cover_image, cover_alt, author_name, author_role, body, status, published_at, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $data['slug'],
        $data['title'],
        $data['excerpt'],
        $data['category'],
        $data['tags'],
        $data['cover_image'],
        $data['cover_alt'],
        $data['author_name'],
        $data['author_role'],
        $data['body'],
        $data['status'],
        $data['published_at'],
        (int) $admin['id'],
    ]);
    $id = (int) $pdo->lastInsertId();
    $stmt = $pdo->prepare('SELECT * FROM blog_posts WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    Log::event('blog_post_created', ['id' => $id, 'status' => $data['status']]);
    Http::ok(['post' => Blog::shape($row, true)], 201);
}

Http::allowMethod('GET');

$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
$limit = ($limit === false || $limit === null) ? 25 : max(1, min(100, (int) $limit));
$cursor = filter_input(INPUT_GET, 'cursor', FILTER_VALIDATE_INT);
$cursor = ($cursor === false || $cursor === null) ? null : max(1, (int) $cursor);
$view = isset($_GET['view']) && $_GET['view'] === 'trash' ? 'trash' : 'active';
$status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
$q = isset($_GET['q']) && is_string($_GET['q']) ? trim(preg_replace('/\s+/u', ' ', $_GET['q']) ?? '') : '';

$errors = [];
if (!in_array($status, ['', 'draft', 'published'], true)) {
    $errors['status'][] = 'Unknown status.';
}
if ($view !== 'trash' && !in_array($view, ['active'], true)) {
    $errors['view'][] = 'Unknown view.';
}
if ($errors !== []) {
    Http::error(422, 'validation_failed', 'Some filters are invalid.', $errors);
}

$where = [$view === 'trash' ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL'];
$params = [];
if ($status !== '') {
    $where[] = 'status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $where[] = '(title LIKE ? OR excerpt LIKE ? OR category LIKE ?)';
    array_push($params, $like, $like, $like);
}
if ($cursor !== null) {
    $where[] = 'id < ?';
    $params[] = $cursor;
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT id, slug, title, excerpt, category, tags, cover_image, cover_alt, author_name, author_role, body, status, published_at, created_at, updated_at, deleted_at
     FROM blog_posts WHERE {$whereSql}
     ORDER BY id DESC LIMIT " . ($limit + 1)
);
$stmt->execute($params);
$rows = $stmt->fetchAll();
$hasMore = count($rows) > $limit;
if ($hasMore) {
    array_pop($rows);
}
$items = array_map(fn (array $row): array => Blog::shape($row), $rows);
$nextCursor = $hasMore && $items !== [] ? $items[count($items) - 1]['id'] : null;

$counts = ['all' => 0, 'published' => 0, 'draft' => 0, 'trash' => 0];
foreach ($pdo->query('SELECT status, deleted_at, COUNT(*) AS total FROM blog_posts GROUP BY status, deleted_at')->fetchAll() as $c) {
    $n = (int) $c['total'];
    if ($c['deleted_at'] !== null) {
        $counts['trash'] += $n;
    } else {
        $counts['all'] += $n;
        $counts[$c['status']] = ($counts[$c['status']] ?? 0) + $n;
    }
}

Http::ok([
    'items' => $items,
    'counts' => $counts,
    'categories' => Blog::CATEGORIES,
    'pagination' => ['limit' => $limit, 'has_more' => $hasMore, 'next_cursor' => $nextCursor],
]);
