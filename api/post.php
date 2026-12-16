<?php
declare(strict_types=1);

/**
 * GET /api/post.php?slug=... - one published blog post with rendered HTML.
 */

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../includes/blog.php';

Http::allowMethod('GET');

$slug = isset($_GET['slug']) && is_string($_GET['slug']) ? strtolower(trim($_GET['slug'])) : '';
if ($slug === '' || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
    Http::error(422, 'validation_failed', 'A valid post slug is required.', ['slug' => ['A valid post slug is required.']]);
}

$stmt = Db::pdo()->prepare(
    "SELECT id, slug, title, excerpt, category, tags, cover_image, cover_alt, author_name, author_role, body, status, published_at, created_at, updated_at, deleted_at
     FROM blog_posts
     WHERE slug = ? AND deleted_at IS NULL AND status = 'published' AND published_at IS NOT NULL AND published_at <= UTC_TIMESTAMP()
     LIMIT 1"
);
$stmt->execute([$slug]);
$row = $stmt->fetch();
if (!$row) {
    Http::error(404, 'not_found', 'That article could not be found.');
}

$post = Blog::shape($row, true);

$relatedStmt = Db::pdo()->prepare(
    "SELECT id, slug, title, excerpt, category, tags, cover_image, cover_alt, author_name, author_role, body, status, published_at, created_at, updated_at, deleted_at
     FROM blog_posts
     WHERE id <> ? AND deleted_at IS NULL AND status = 'published' AND published_at IS NOT NULL AND published_at <= UTC_TIMESTAMP()
     ORDER BY (category = ?) DESC, published_at DESC, id DESC
     LIMIT 3"
);
$relatedStmt->execute([(int) $row['id'], (string) $row['category']]);
$related = array_map(fn (array $r): array => Blog::shape($r), $relatedStmt->fetchAll());

Http::ok(['post' => $post, 'related' => $related]);
