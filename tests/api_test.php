<?php
declare(strict_types=1);

/**
 * API contract tests against a real MySQL database.
 * Usage: php tests/api_test.php http://127.0.0.1:8099
 * (tests/run.sh migrates the test database, starts the PHP server and runs this file)
 */

$BASE = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$COOKIES = [];
$PASS = 0;
$FAIL = 0;
$FAILURES = [];

require __DIR__ . '/../api/bootstrap.php';

$pdo = Db::pdo();

function http(string $client, string $method, string $path, ?array $body = null, array $opt = []): array
{
    global $BASE, $COOKIES;
    $ch = curl_init($BASE . $path);
    $headers = ['Accept: application/json'];
    if ($body !== null) {
        $type = $opt['contentType'] ?? 'application/json';
        $headers[] = 'Content-Type: ' . $type;
        curl_setopt(
            $ch,
            CURLOPT_POSTFIELDS,
            $type === 'application/json' ? json_encode($body) : http_build_query($body)
        );
    }
    if (!empty($opt['csrf'])) {
        $headers[] = 'X-CSRF-Token: ' . $opt['csrf'];
    }
    if (!empty($COOKIES[$client])) {
        $headers[] = 'Cookie: ' . $COOKIES[$client];
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $rawHeaders = substr($raw, 0, $headerSize);
    $text = substr($raw, $headerSize);
    if (preg_match('/^Set-Cookie:\s*([^;\r\n]+)/mi', $rawHeaders, $m)) {
        $COOKIES[$client] = $m[1];
    }
    curl_close($ch);

    return [
        'status' => $status,
        'body' => json_decode($text, true),
        'headers' => $rawHeaders,
        'raw' => $text,
    ];
}

function check(string $label, bool $ok, string $detail = ''): void
{
    global $PASS, $FAIL, $FAILURES;
    if ($ok) {
        $PASS++;
        echo "  ok   {$label}\n";
        return;
    }
    $FAIL++;
    $FAILURES[] = $label . ($detail !== '' ? " - {$detail}" : '');
    echo "  FAIL {$label}" . ($detail !== '' ? " - {$detail}" : '') . "\n";
}

function eq(string $label, mixed $actual, mixed $expected): void
{
    check($label, $actual === $expected, 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

function count_rows(string $table): int
{
    return (int) Db::pdo()->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
}

function valid_contact(string $name = 'Grace Hopper', string $email = 'grace@example.com'): array
{
    return [
        'name' => $name,
        'email' => $email,
        'company' => 'Navy Labs',
        'message' => 'We want an AWS landing zone and a DevSecOps pipeline.',
    ];
}

/* ---------------- reset ---------------- */

foreach (['contact_message_notes', 'contact_messages', 'rate_limits', 'admins'] as $table) {
    $pdo->exec("DELETE FROM {$table}");
    $pdo->exec("ALTER TABLE {$table} AUTO_INCREMENT = 1");
}
$pdo->prepare('INSERT INTO admins (id, email, name, password_hash) VALUES (1, ?, ?, ?)')
    ->execute(['admin@synbarq.ca', 'Dana Reyes', password_hash('correct-horse-battery', PASSWORD_DEFAULT)]);
$pdo->prepare('INSERT INTO admins (id, email, name, password_hash) VALUES (2, ?, ?, ?)')
    ->execute(['ops@synbarq.ca', 'Sam Ortiz', password_hash('second-admin-pass', PASSWORD_DEFAULT)]);

echo "\ncontact endpoint\n";

$r = http('visitor', 'POST', '/api/contact.php', ['name' => 'A', 'email' => 'not-an-email', 'message' => 'hi']);
eq('invalid submission returns 422', $r['status'], 422);
eq('error code is validation_failed', $r['body']['error']['code'] ?? null, 'validation_failed');
check('field errors name the bad fields', isset($r['body']['error']['details']['name'], $r['body']['error']['details']['email'], $r['body']['error']['details']['message']));
eq('nothing was written on invalid input', count_rows('contact_messages'), 0);

$r = http('visitor', 'POST', '/api/contact.php', valid_contact('  Grace Hopper  ', 'Grace@Example.com'));
eq('valid submission returns 201', $r['status'], 201);
$id = (int) ($r['body']['data']['id'] ?? 0);
check('response carries the new message id', $id > 0);
$row = $pdo->query('SELECT * FROM contact_messages WHERE id = ' . $id)->fetch();
eq('row persisted with trimmed name', $row['name'] ?? null, 'Grace Hopper');
eq('email stored lowercased', $row['email'] ?? null, 'grace@example.com');
eq('new messages start as "new"', $row['status'] ?? null, 'new');
check('client ip is hashed, never raw', is_string($row['ip_hash'] ?? null) && strlen($row['ip_hash']) === 64);

$before = count_rows('contact_messages');
$r = http('visitor', 'POST', '/api/contact.php', valid_contact() + ['website' => 'http://spam.example']);
eq('honeypot submission looks successful', $r['status'], 201);
eq('honeypot submission is not stored', count_rows('contact_messages'), $before);

$r = http('visitor', 'POST', '/api/contact.php', ['name' => 'x'], ['contentType' => 'application/x-www-form-urlencoded']);
eq('form-encoded body is rejected with 415', $r['status'], 415);
$r = http('visitor', 'GET', '/api/contact.php');
eq('GET on contact endpoint returns 405', $r['status'], 405);
check('405 advertises the allowed method', str_contains($r['headers'], 'Allow: POST'));

// 5 successful submissions per hour per IP; one is already used above.
for ($i = 0; $i < 4; $i++) {
    http('visitor', 'POST', '/api/contact.php', valid_contact('Lead ' . $i, "lead{$i}@example.com"));
}
$r = http('visitor', 'POST', '/api/contact.php', valid_contact('Lead 6', 'lead6@example.com'));
eq('sixth submission in the window is rate limited', $r['status'], 429);
check('429 sends Retry-After', stripos($r['headers'], 'Retry-After:') !== false);
$stored = $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE email LIKE 'lead%@example.com'")->fetchColumn();
eq('rate limiting stops over-quota writes', (int) $stored, 4);

echo "\nadmin auth\n";

$r = http('admin', 'GET', '/api/admin/messages.php');
eq('list without a session returns 401', $r['status'], 401);
eq('error shape is {error:{code,message}}', $r['body']['error']['code'] ?? null, 'unauthenticated');

$r = http('admin', 'POST', '/api/admin/login.php', ['email' => 'admin@synbarq.ca', 'password' => 'nope']);
eq('wrong password returns 401', $r['status'], 401);
$r = http('admin', 'GET', '/api/admin/session.php');
eq('failed login grants no session', $r['status'], 401);

$r = http('admin', 'POST', '/api/admin/login.php', ['email' => 'admin@synbarq.ca']);
eq('missing password returns 422', $r['status'], 422);

$r = http('admin', 'POST', '/api/admin/login.php', ['email' => 'admin@synbarq.ca', 'password' => 'correct-horse-battery']);
eq('correct credentials return 200', $r['status'], 200);
check('session cookie issued', isset($COOKIES['admin']));
check('cookie is HttpOnly', stripos($r['headers'], 'HttpOnly') !== false);
$csrf = (string) ($r['body']['data']['csrf_token'] ?? '');
check('csrf token returned', strlen($csrf) === 64);

$r = http('admin', 'GET', '/api/admin/session.php');
eq('session endpoint reports the signed-in admin', $r['status'], 200);
eq('session endpoint returns the right email', $r['body']['data']['email'] ?? null, 'admin@synbarq.ca');

$r = http('admin', 'GET', '/api/admin/admins.php');
eq('assignable admins listed', count($r['body']['data'] ?? []), 2);

echo "\nmessage management\n";

$make = static function (string $name, string $email, string $status, ?int $assigned, ?string $deletedAt = null): int {
    $pdo = Db::pdo();
    $stmt = $pdo->prepare(
        'INSERT INTO contact_messages (name, email, company, message, status, assigned_to, deleted_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$name, $email, 'Acme', "Message body for {$name}.", $status, $assigned, $deletedAt]);
    return (int) $pdo->lastInsertId();
};
$pdo->exec('DELETE FROM contact_messages');
$first = $make('Alice Quinn', 'alice@acme.test', 'new', null);
$second = $make('Bob Marsh', 'bob@globex.test', 'assigned', 1);
$third = $make('Carol Ng', 'carol@initech.test', 'replied', 1);

$r = http('admin', 'GET', '/api/admin/messages.php');
eq('list returns every inbox message', count($r['body']['data']['items'] ?? []), 3);
eq('list is newest first', $r['body']['data']['items'][0]['id'] ?? null, $third);

$r = http('admin', 'GET', '/api/admin/messages.php?limit=2');
eq('page size respected', count($r['body']['data']['items'] ?? []), 2);
eq('has_more true on first page', $r['body']['data']['pagination']['has_more'] ?? null, true);
$cursor = $r['body']['data']['pagination']['next_cursor'] ?? null;
check('next_cursor returned', is_int($cursor));
$r = http('admin', 'GET', '/api/admin/messages.php?limit=2&cursor=' . $cursor);
eq('second page holds the remainder', count($r['body']['data']['items'] ?? []), 1);
eq('has_more false on last page', $r['body']['data']['pagination']['has_more'] ?? null, false);
eq('pages do not overlap', $r['body']['data']['items'][0]['id'] ?? null, $first);

$r = http('admin', 'GET', '/api/admin/messages.php?status=new');
eq('status filter works', count($r['body']['data']['items'] ?? []), 1);
eq('status filter returns the right row', $r['body']['data']['items'][0]['id'] ?? null, $first);
$r = http('admin', 'GET', '/api/admin/messages.php?q=globex');
eq('search matches company and email', count($r['body']['data']['items'] ?? []), 1);
$r = http('admin', 'GET', '/api/admin/messages.php?limit=1000');
eq('oversized limit rejected', $r['status'], 422);
$r = http('admin', 'GET', '/api/admin/messages.php?status=bogus');
eq('unknown status rejected', $r['status'], 422);

$r = http('admin', 'GET', '/api/admin/message.php?id=' . $first);
eq('detail returns 200', $r['status'], 200);
eq('detail carries the full body', $r['body']['data']['message'] ?? null, 'Message body for Alice Quinn.');
eq('detail starts with no notes', count($r['body']['data']['notes'] ?? []), 0);
$r = http('admin', 'GET', '/api/admin/message.php?id=999999');
eq('unknown message returns 404', $r['status'], 404);

$r = http('admin', 'PATCH', '/api/admin/message.php?id=' . $first, ['status' => 'in_progress']);
eq('PATCH without csrf token returns 403', $r['status'], 403);
eq('csrf rejection writes nothing', $pdo->query('SELECT status FROM contact_messages WHERE id = ' . $first)->fetchColumn(), 'new');

$r = http('admin', 'PATCH', '/api/admin/message.php?id=' . $first, ['status' => 'in_progress'], ['csrf' => $csrf]);
eq('status update returns 200', $r['status'], 200);
eq('status persisted', $pdo->query('SELECT status FROM contact_messages WHERE id = ' . $first)->fetchColumn(), 'in_progress');

$r = http('admin', 'PATCH', '/api/admin/message.php?id=' . $second, ['assigned_to' => 2, 'status' => 'new'], ['csrf' => $csrf]);
eq('assignment returns 200', $r['status'], 200);
eq('assignee persisted', (int) $pdo->query('SELECT assigned_to FROM contact_messages WHERE id = ' . $second)->fetchColumn(), 2);

$r = http('admin', 'PATCH', '/api/admin/message.php?id=' . $third, ['assigned_to' => null], ['csrf' => $csrf]);
eq('clearing assignment returns 200', $r['status'], 200);
check('clearing assignment returns null assignee', array_key_exists('assigned_to', $r['body']['data'] ?? []) && $r['body']['data']['assigned_to'] === null);
eq('cleared assignee persisted', $pdo->query('SELECT assigned_to FROM contact_messages WHERE id = ' . $third)->fetchColumn(), null);

$r = http('admin', 'PATCH', '/api/admin/message.php?id=' . $first, ['status' => 'nonsense'], ['csrf' => $csrf]);
eq('invalid status rejected', $r['status'], 422);
$r = http('admin', 'PATCH', '/api/admin/message.php?id=' . $first, ['assigned_to' => 999], ['csrf' => $csrf]);
eq('unknown assignee rejected', $r['status'], 422);
$r = http('admin', 'PATCH', '/api/admin/message.php?id=' . $first, [], ['csrf' => $csrf]);
eq('empty PATCH rejected', $r['status'], 422);
$r = http('admin', 'PUT', '/api/admin/message.php?id=' . $first, ['status' => 'closed'], ['csrf' => $csrf]);
eq('unsupported method returns 405', $r['status'], 405);

echo "\nnotes\n";

$r = http('admin', 'POST', '/api/admin/notes.php', ['message_id' => $first, 'body' => ''], ['csrf' => $csrf]);
eq('empty note rejected', $r['status'], 422);
$r = http('admin', 'POST', '/api/admin/notes.php', ['message_id' => $first, 'body' => 'Called back, waiting on their security team.'], ['csrf' => $csrf]);
eq('note created', $r['status'], 201);
$r = http('admin', 'POST', '/api/admin/notes.php', ['message_id' => 999999, 'body' => 'ghost'], ['csrf' => $csrf]);
eq('note on unknown message returns 404', $r['status'], 404);

$r = http('admin', 'GET', '/api/admin/message.php?id=' . $first);
eq('note appears on the message', count($r['body']['data']['notes'] ?? []), 1);
eq('note records the author name', $r['body']['data']['notes'][0]['admin_name'] ?? null, 'Dana Reyes');
eq('list shows the note count', (int) (json_decode(http('admin', 'GET', '/api/admin/messages.php?status=in_progress')['raw'], true)['data']['items'][0]['note_count'] ?? 0), 1);

echo "\nsoft delete\n";

$r = http('admin', 'DELETE', '/api/admin/message.php?id=' . $first, null, ['csrf' => $csrf]);
eq('delete returns 200', $r['status'], 200);
check('deleted_at is set in the response', !empty($r['body']['data']['deleted_at']));
eq('row still exists in the database', (int) $pdo->query('SELECT COUNT(*) FROM contact_messages WHERE id = ' . $first)->fetchColumn(), 1);
check('row is flagged deleted, not removed', $pdo->query('SELECT deleted_at FROM contact_messages WHERE id = ' . $first)->fetchColumn() !== null);
eq('deleted note survives', (int) $pdo->query('SELECT COUNT(*) FROM contact_message_notes WHERE message_id = ' . $first)->fetchColumn(), 1);

$r = http('admin', 'GET', '/api/admin/messages.php');
$ids = array_column($r['body']['data']['items'] ?? [], 'id');
check('soft-deleted message hidden from inbox', !in_array($first, $ids, true));
$r = http('admin', 'GET', '/api/admin/messages.php?view=deleted');
eq('trash view shows it', count($r['body']['data']['items'] ?? []), 1);

$r = http('admin', 'DELETE', '/api/admin/message.php?id=' . $first, null, ['csrf' => $csrf]);
eq('second delete is idempotent', $r['status'], 200);
eq('second delete reports already_deleted', $r['body']['data']['already_deleted'] ?? null, true);

$r = http('admin', 'PATCH', '/api/admin/message.php?id=' . $first, ['status' => 'closed'], ['csrf' => $csrf]);
eq('editing a trashed message returns 409', $r['status'], 409);
$r = http('admin', 'POST', '/api/admin/notes.php', ['message_id' => $first, 'body' => 'late note'], ['csrf' => $csrf]);
eq('noting a trashed message returns 409', $r['status'], 409);
$r = http('admin', 'GET', '/api/admin/message.php?id=' . $first);
eq('detail still readable while trashed', $r['status'], 200);
check('detail exposes deleted_at', !empty($r['body']['data']['deleted_at']));

$r = http('admin', 'POST', '/api/admin/restore.php', ['message_id' => $first], ['csrf' => $csrf]);
eq('restore returns 200', $r['status'], 200);
eq('restored row has no deleted_at', $pdo->query('SELECT deleted_at FROM contact_messages WHERE id = ' . $first)->fetchColumn(), null);
$r = http('admin', 'GET', '/api/admin/messages.php');
check('restored message is back in the inbox', in_array($first, array_column($r['body']['data']['items'] ?? [], 'id'), true));

echo "\nlogout\n";

$r = http('admin', 'POST', '/api/admin/logout.php', null, ['csrf' => $csrf]);
eq('logout returns 200', $r['status'], 200);
$r = http('admin', 'GET', '/api/admin/messages.php');
eq('session is gone after logout', $r['status'], 401);

echo "\n{$PASS} passed, {$FAIL} failed\n";
if ($FAIL > 0) {
    echo "failures:\n - " . implode("\n - ", $FAILURES) . "\n";
    exit(1);
}
