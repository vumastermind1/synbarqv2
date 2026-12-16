<?php
declare(strict_types=1);

/**
 * Single blog post resource.
 *
 * GET    /api/admin/post.php?id=N               full post (including Markdown body)
 * PATCH  /api/admin/post.php?id=N               update fields (partial); {restore:true} undeletes a trashed post
 * DELETE /api/admin/post.php?id=N               move the post to the trash (soft delete)
 */

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../../includes/blog.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$admin = Auth::requireAdmin($method);
$pdo = Db::pdo();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    Http::error(422, 'validation_failed', 'A numeric post id is required.', ['id' => ['Must be a post id.']]);
}

$stmt = $pdo->prepare('SELECT * FROM blog_posts WHERE id = ?');
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) {
    Http::error(404, 'not_found', 'Post not found.');
}

if ($method === 'GET') {
    Http::ok(['post' => Blog::shape($row, true), 'categories' => Blog::CATEGORIES]);
}

if ($method === 'DELETE') {
    if ($row['deleted_at'] === null) {
        $pdo->prepare('UPDATE blog_posts SET deleted_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]);
        Log::event('blog_post_deleted', ['id' => $id]);
    }
    $stmt->execute([$id]);
    Http::ok(['post' => Blog::shape($stmt->fetch())]);
}

if ($method === 'PATCH') {
    $body = Http::jsonBody();

    if (($body['restore'] ?? false) === true) {
        if ($row['deleted_at'] !== null) {
            $pdo->prepare('UPDATE blog_posts SET deleted_at = NULL WHERE id = ?')->execute([$id]);
            Log::event('blog_post_restored', ['id' => $id]);
        }
        $stmt->execute([$id]);
        Http::ok(['post' => Blog::shape($stmt->fetch(), true)]);
    }

    if ($row['deleted_at'] !== null) {
        Http::error(409, 'post_deleted', 'This post is in the trash. Restore it before changing it.');
    }

    $merged = [
        'title' => $row['title'],
        'slug' => $row['slug'],
        'excerpt' => $row['excerpt'],
        'category' => $row['category'],
        'tags' => $row['tags'],
        'cover_image' => $row['cover_image'],
        'cover_alt' => $row['cover_alt'],
        'author_name' => $row['author_name'],
        'author_role' => $row['author_role'],
        'body' => $row['body'],
        'status' => $row['status'],
        'published_at' => $row['published_at'] !== null ? str_replace(' ', 'T', $row['published_at']) : '',
    ];
    foreach (array_keys($merged) as $field) {
        if ($field === 'published_at') {
            if (array_key_exists('published_at', $body) && $body['published_at'] !== null) {
                $merged['published_at'] = is_string($body['published_at']) ? trim($body['published_at']) : '';
            }
            continue;
        }
        if (array_key_exists($field, $body)) {
            $merged[$field] = $body[$field];
        }
    }

    $result = Blog::validate($merged, $pdo, (int) $id);
    if ($result['errors'] !== []) {
        Http::error(422, 'validation_failed', 'Some fields are invalid.', $result['errors']);
    }
    $data = $result['data'];

    $update = $pdo->prepare(
        'UPDATE blog_posts SET slug = ?, title = ?, excerpt = ?, category = ?, tags = ?, cover_image = ?, cover_alt = ?,
         author_name = ?, author_role = ?, body = ?, status = ?, published_at = ? WHERE id = ?'
    );
    $update->execute([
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
        $id,
    ]);
    $stmt->execute([$id]);
    Log::event('blog_post_updated', ['id' => $id, 'status' => $data['status'], 'by' => (int) $admin['id']]);
    Http::ok(['post' => Blog::shape($stmt->fetch(), true), 'categories' => Blog::CATEGORIES]);
}

header('Allow: GET, PATCH, DELETE');
Http::error(405, 'method_not_allowed', 'This endpoint only accepts GET, PATCH, DELETE.');
