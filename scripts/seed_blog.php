<?php
declare(strict_types=1);

/**
 * Seeds the blog from content/blog-posts.json.
 * Idempotent: posts whose slug already exists are left untouched so admin edits survive a re-run.
 * Usage: php scripts/seed_blog.php
 */

require __DIR__ . '/../api/bootstrap.php';
require __DIR__ . '/../includes/blog.php';

$path = __DIR__ . '/../content/blog-posts.json';
$raw = @file_get_contents($path);
if ($raw === false) {
    fwrite(STDERR, "Could not read {$path}\n");
    exit(1);
}
try {
    $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    fwrite(STDERR, "Invalid JSON in {$path}: " . $e->getMessage() . "\n");
    exit(1);
}
$posts = is_array($decoded['posts'] ?? null) ? $decoded['posts'] : [];
if ($posts === []) {
    fwrite(STDERR, "No posts found in {$path}\n");
    exit(1);
}

$pdo = Db::pdo();
$exists = $pdo->prepare('SELECT id FROM blog_posts WHERE slug = ?');
$insert = $pdo->prepare(
    'INSERT INTO blog_posts (slug, title, excerpt, category, tags, cover_image, cover_alt, author_name, author_role, body, status, published_at, created_by)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)'
);

$inserted = 0;
$skipped = 0;
$failed = 0;

foreach ($posts as $post) {
    if (!is_array($post)) {
        continue;
    }
    $result = Blog::validate($post, $pdo, null);
    if ($result['errors'] !== []) {
        $failed++;
        fwrite(STDERR, 'Skipped ' . ($post['slug'] ?? '(no slug)') . ': ' . json_encode($result['errors']) . "\n");
        continue;
    }
    $data = $result['data'];
    $exists->execute([$data['slug']]);
    if ($exists->fetchColumn() !== false) {
        $skipped++;
        continue;
    }
    $insert->execute([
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
    ]);
    $inserted++;
}

echo "Blog seed complete: {$inserted} inserted, {$skipped} already present, {$failed} invalid.\n";
exit($failed > 0 ? 1 : 0);
