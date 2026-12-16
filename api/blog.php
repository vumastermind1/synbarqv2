<?php
declare(strict_types=1);

/**
 * GET /api/blog.php - public list of published blog posts.
 * Query: category, q, page (1-based), limit (1-50, default 10).
 */

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../includes/blog.php';

Http::allowMethod('GET');

$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
$limit = ($limit === false || $limit === null) ? 10 : max(1, min(50, (int) $limit));
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = ($page === false || $page === null) ? 1 : max(1, (int) $page);

$category = isset($_GET['category']) && is_string($_GET['category']) ? trim($_GET['category']) : '';
$q = isset($_GET['q']) && is_string($_GET['q']) ? trim(preg_replace('/\s+/u', ' ', $_GET['q']) ?? '') : '';
if (mb_strlen($q) > 100) {
    Http::error(422, 'validation_failed', 'Search terms must be 100 characters or fewer.', ['q' => ['Search terms must be 100 characters or fewer.']]);
}

$where = ["deleted_at IS NULL", "status = 'published'", 'published_at IS NOT NULL', 'published_at <= UTC_TIMESTAMP()'];
$params = [];

if ($category !== '') {
    $where[] = 'category = ?';
    $params[] = $category;
}
$selectExtra = '';
$selectParams = [];
$orderSql = 'published_at DESC, id DESC';

if ($q !== '') {
    $terms = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $indexedTerms = array_values(array_filter($terms, static fn (string $t): bool => mb_strlen($t) >= 3));
    if ($indexedTerms !== [] && count($indexedTerms) === count($terms)) {
        $boolean = implode(' ', array_map(static fn (string $t): string => '+' . $t . '*', array_slice($indexedTerms, 0, 8)));
        $selectExtra = ', MATCH(title, excerpt, body) AGAINST (? IN BOOLEAN MODE) AS relevance';
        $selectParams[] = $boolean;
        $where[] = 'MATCH(title, excerpt, body) AGAINST (? IN BOOLEAN MODE)';
        $params[] = $boolean;
        $orderSql = 'relevance DESC, published_at DESC, id DESC';
    } else {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where[] = '(title LIKE ? OR excerpt LIKE ? OR body LIKE ?)';
        array_push($params, $like, $like, $like);
    }
}
$whereSql = implode(' AND ', $where);

$pdo = Db::pdo();

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM blog_posts WHERE {$whereSql}");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $limit));
$offset = ($page - 1) * $limit;

$sql = "SELECT id, slug, title, excerpt, category, tags, cover_image, cover_alt, author_name, author_role, body, status, published_at, created_at, updated_at, deleted_at{$selectExtra}
        FROM blog_posts WHERE {$whereSql}
        ORDER BY {$orderSql}
        LIMIT {$limit} OFFSET {$offset}";
$stmt = $pdo->prepare($sql);
$stmt->execute(array_merge($selectParams, $params));
$items = array_map(fn (array $row): array => Blog::shape($row), $stmt->fetchAll());

$catStmt = $pdo->query(
    "SELECT category, COUNT(*) AS total FROM blog_posts
     WHERE deleted_at IS NULL AND status = 'published' AND published_at IS NOT NULL AND published_at <= UTC_TIMESTAMP()
     GROUP BY category ORDER BY category"
);
$categoryCounts = [];
foreach ($catStmt->fetchAll() as $row) {
    $categoryCounts[(string) $row['category']] = (int) $row['total'];
}
$categories = [];
foreach (Blog::CATEGORIES as $name) {
    if (isset($categoryCounts[$name])) {
        $categories[] = ['name' => $name, 'count' => $categoryCounts[$name]];
    }
}

Http::ok([
    'items' => $items,
    'categories' => $categories,
    'pagination' => [
        'page' => $page,
        'per_page' => $limit,
        'total' => $total,
        'total_pages' => $totalPages,
        'has_more' => $page < $totalPages,
    ],
    'filters' => ['category' => $category, 'q' => $q],
]);
