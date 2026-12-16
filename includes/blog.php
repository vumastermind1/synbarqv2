<?php
declare(strict_types=1);

/**
 * Blog domain helpers shared by the public and admin API:
 * categories, slug rules, validation, Markdown rendering and API shaping.
 */

final class Blog
{
    public const CATEGORIES = [
        'Cloud & Platform',
        'AI & Data',
        'End-to-End Delivery',
        'Cybersecurity',
        'Software Development',
        'Compliance & Certification',
        'IT Talent & Staffing',
    ];

    public const MAX_BODY = 60000;
    public const MAX_TAGS = 8;

    public static function slugify(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        return trim($text, '-');
    }

    /**
     * Validates and normalises post input.
     * Returns ['data' => normalised row, 'errors' => field => [messages]].
     */
    public static function validate(array $input, PDO $pdo, ?int $ignoreId = null): array
    {
        $errors = [];

        $title = self::str($input, 'title');
        $slug = strtolower(self::str($input, 'slug'));
        if ($slug === '') {
            $slug = self::slugify($title);
        }
        $excerpt = self::str($input, 'excerpt');
        $category = self::str($input, 'category');
        $tags = self::tags($input['tags'] ?? []);
        $coverImage = trim(self::str($input, 'cover_image'));
        $coverAlt = self::str($input, 'cover_alt');
        $authorName = self::str($input, 'author_name');
        $authorRole = self::str($input, 'author_role');
        $body = str_replace(["\r\n", "\r"], "\n", self::str($input, 'body', false));
        $status = self::str($input, 'status') ?: 'draft';
        $publishedAt = self::str($input, 'published_at');

        $titleLen = mb_strlen($title);
        if ($titleLen < 4 || $titleLen > 200) {
            $errors['title'][] = 'Title must be 4 to 200 characters.';
        }

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1 || strlen($slug) < 3 || strlen($slug) > 190) {
            $errors['slug'][] = 'Slug must be 3 to 190 characters: lowercase letters, numbers and single hyphens.';
        } else {
            $sql = 'SELECT id FROM blog_posts WHERE slug = ?' . ($ignoreId !== null ? ' AND id <> ?' : '');
            $params = $ignoreId !== null ? [$slug, $ignoreId] : [$slug];
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            if ($stmt->fetchColumn() !== false) {
                $errors['slug'][] = 'Another post already uses this slug.';
            }
        }

        $excerptLen = mb_strlen($excerpt);
        if ($excerptLen < 20 || $excerptLen > 500) {
            $errors['excerpt'][] = 'Excerpt must be 20 to 500 characters.';
        }

        if (!in_array($category, self::CATEGORIES, true)) {
            $errors['category'][] = 'Choose one of the practice categories.';
        }

        if ($tags === null) {
            $errors['tags'][] = 'Use up to ' . self::MAX_TAGS . ' tags of 40 characters or fewer.';
            $tags = [];
        }

        if ($coverImage !== '' && !self::safePath($coverImage)) {
            $errors['cover_image'][] = 'Cover image must be a relative path inside the site (for example public/stock/photo.jpg).';
        }
        if (mb_strlen($coverImage) > 255) {
            $errors['cover_image'][] = 'Cover image path is too long.';
        }
        if (mb_strlen($coverAlt) > 255) {
            $errors['cover_alt'][] = 'Cover alt text must be 255 characters or fewer.';
        }
        if ($coverImage !== '' && mb_strlen($coverAlt) < 3) {
            $errors['cover_alt'][] = 'Describe the cover image for screen readers.';
        }

        $authorLen = mb_strlen($authorName);
        if ($authorLen < 2 || $authorLen > 120) {
            $errors['author_name'][] = 'Author or practice name must be 2 to 120 characters.';
        }
        if (mb_strlen($authorRole) > 120) {
            $errors['author_role'][] = 'Author role must be 120 characters or fewer.';
        }

        $bodyLen = mb_strlen($body);
        if ($bodyLen < 100) {
            $errors['body'][] = 'Write at least 100 characters of body copy.';
        } elseif ($bodyLen > self::MAX_BODY) {
            $errors['body'][] = 'Keep the body under ' . self::MAX_BODY . ' characters.';
        }

        if (!in_array($status, ['draft', 'published'], true)) {
            $errors['status'][] = 'Status must be draft or published.';
        }

        $publishedSql = null;
        if ($status === 'published') {
            if ($publishedAt === '') {
                $publishedSql = gmdate('Y-m-d H:i:s');
            } else {
                $parsed = self::parseDate($publishedAt);
                if ($parsed === null) {
                    $errors['published_at'][] = 'Publish date must be an ISO date such as 2026-12-15T09:00.';
                } else {
                    $publishedSql = $parsed;
                }
            }
        } elseif ($publishedAt !== '') {
            $parsed = self::parseDate($publishedAt);
            if ($parsed === null) {
                $errors['published_at'][] = 'Publish date must be an ISO date such as 2026-12-15T09:00.';
            }
        }

        $data = [
            'title' => $title,
            'slug' => $slug,
            'excerpt' => $excerpt,
            'category' => $category,
            'tags' => implode(', ', $tags),
            'cover_image' => $coverImage,
            'cover_alt' => $coverAlt,
            'author_name' => $authorName,
            'author_role' => $authorRole,
            'body' => $body,
            'status' => $status,
            'published_at' => $publishedSql,
        ];

        return ['data' => $data, 'errors' => $errors];
    }

    /** Shapes a database row for the API. */
    public static function shape(array $row, bool $withHtml = false): array
    {
        $tags = array_values(array_filter(array_map('trim', explode(',', (string) ($row['tags'] ?? ''))), fn ($t) => $t !== ''));
        $body = (string) ($row['body'] ?? '');
        $out = [
            'id' => (int) $row['id'],
            'slug' => (string) $row['slug'],
            'title' => (string) $row['title'],
            'excerpt' => (string) $row['excerpt'],
            'category' => (string) $row['category'],
            'tags' => $tags,
            'cover_image' => (string) ($row['cover_image'] ?? ''),
            'cover_alt' => (string) ($row['cover_alt'] ?? ''),
            'author_name' => (string) $row['author_name'],
            'author_role' => (string) ($row['author_role'] ?? ''),
            'status' => (string) $row['status'],
            'published_at' => self::iso($row['published_at'] ?? null),
            'created_at' => self::iso($row['created_at'] ?? null),
            'updated_at' => self::iso($row['updated_at'] ?? null),
            'deleted_at' => self::iso($row['deleted_at'] ?? null),
            'reading_minutes' => self::readingMinutes($body),
        ];
        if ($withHtml) {
            $out['body'] = $body;
            $out['html'] = self::renderMarkdown($body);
        }
        return $out;
    }

    public static function iso(?string $mysqlDatetime): ?string
    {
        if ($mysqlDatetime === null || $mysqlDatetime === '') {
            return null;
        }
        return str_replace(' ', 'T', $mysqlDatetime) . 'Z';
    }

    public static function parseDate(string $value): ?string
    {
        $value = trim($value);
        $formats = ['Y-m-d\TH:i:s\Z', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i', 'Y-m-d'];
        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone('UTC'));
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d H:i:s');
            }
        }
        return null;
    }

    public static function readingMinutes(string $body): int
    {
        $words = str_word_count(strip_tags($body));
        return max(1, (int) ceil($words / 220));
    }

    /** Renders the small Markdown subset the blog editor uses into safe HTML. */
    public static function renderMarkdown(string $markdown): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $markdown));
        $html = [];
        $paragraph = [];
        $listType = null;
        $quote = [];

        $flushParagraph = function () use (&$html, &$paragraph): void {
            if ($paragraph !== []) {
                $html[] = '<p>' . self::inline(implode(' ', $paragraph)) . '</p>';
                $paragraph = [];
            }
        };
        $flushList = function () use (&$html, &$listType): void {
            if ($listType !== null) {
                $html[] = '</' . $listType . '>';
                $listType = null;
            }
        };
        $flushQuote = function () use (&$html, &$quote): void {
            if ($quote !== []) {
                $html[] = '<blockquote><p>' . self::inline(implode(' ', $quote)) . '</p></blockquote>';
                $quote = [];
            }
        };

        foreach ($lines as $raw) {
            $line = trim($raw);
            if ($line === '') {
                $flushParagraph();
                $flushList();
                $flushQuote();
                continue;
            }
            if (preg_match('/^(#{2,3})\s+(.+)$/', $line, $m) === 1) {
                $flushParagraph();
                $flushList();
                $flushQuote();
                $level = strlen($m[1]);
                $html[] = '<h' . $level . '>' . self::inline(trim($m[2])) . '</h' . $level . '>';
                continue;
            }
            if (preg_match('/^[-*]\s+(.+)$/', $line, $m) === 1) {
                $flushParagraph();
                $flushQuote();
                if ($listType !== 'ul') {
                    $flushList();
                    $listType = 'ul';
                    $html[] = '<ul>';
                }
                $html[] = '<li>' . self::inline(trim($m[1])) . '</li>';
                continue;
            }
            if (preg_match('/^\d+[.)]\s+(.+)$/', $line, $m) === 1) {
                $flushParagraph();
                $flushQuote();
                if ($listType !== 'ol') {
                    $flushList();
                    $listType = 'ol';
                    $html[] = '<ol>';
                }
                $html[] = '<li>' . self::inline(trim($m[1])) . '</li>';
                continue;
            }
            if (str_starts_with($line, '> ')) {
                $flushParagraph();
                $flushList();
                $quote[] = trim(substr($line, 2));
                continue;
            }
            $flushList();
            $flushQuote();
            $paragraph[] = $line;
        }
        $flushParagraph();
        $flushList();
        $flushQuote();

        return implode("\n", $html);
    }

    private static function inline(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $escaped = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function (array $m): string {
            $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('#^(https?://|mailto:|/|\.{0,2}/|[a-z0-9_-]+\.html)#i', $url) !== 1) {
                return $m[0];
            }
            return '<a href="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" rel="noopener">' . $m[1] . '</a>';
        }, $escaped) ?? $escaped;

        $escaped = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/`([^`]+)`/', '<code>$1</code>', $escaped) ?? $escaped;
        return $escaped;
    }

    private static function str(array $input, string $key, bool $singleLine = true): string
    {
        $value = $input[$key] ?? '';
        if (!is_string($value)) {
            return '';
        }
        $value = trim($value);
        if ($singleLine) {
            $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        }
        return $value;
    }

    /** @return string[]|null null when the tag list is invalid */
    private static function tags(mixed $raw): ?array
    {
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return null;
        }
        $tags = [];
        foreach ($raw as $tag) {
            if (!is_string($tag)) {
                return null;
            }
            $tag = trim(preg_replace('/\s+/u', ' ', $tag) ?? '');
            if ($tag === '') {
                continue;
            }
            if (mb_strlen($tag) > 40) {
                return null;
            }
            if (!in_array($tag, $tags, true)) {
                $tags[] = $tag;
            }
        }
        if (count($tags) > self::MAX_TAGS || mb_strlen(implode(', ', $tags)) > 255) {
            return null;
        }
        return $tags;
    }

    private static function safePath(string $path): bool
    {
        if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|/)#i', $path) === 1) {
            return false;
        }
        if (str_contains($path, '..') || str_contains($path, '\\')) {
            return false;
        }
        return preg_match('#^[A-Za-z0-9._/-]+$#', $path) === 1;
    }
}
