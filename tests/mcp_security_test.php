<?php

use App\Core\Container;
use App\Core\Response;
use App\Modules\Mcp\McpKeys;
use App\Modules\Mcp\McpSite;
use App\Modules\Mcp\McpTools;
use App\Support\PublicAddress;

// THE MCP SERVER AS A WAY INTO THE SITE (PLAN.md D-303; the owner, 2026-12-08: "još jedan kanal
// pristupa cms-u"). What a key of each level may call, measured over every tool the server has,
// so a tool added later is in the matrix without anyone adding it; the one-time upload address;
// the addresses a picture may not be fetched from. mcp(), modern(), tool() and mcpKey() come from
// mcp_test.php, adminSite() from pages_admin_test.php, mediaAdminContainer() from
// media_admin_test.php, imageFixture() from media_test.php.

/**
 * A key of each level: read, write, publish.
 *
 * @return array<string, string>
 */
function mcpKeys(App\Core\Db $db): array
{
    return [
        'read' => McpKeys::create($db, 'Reads', false, MCP_APP_KEY)['key'],
        'write' => McpKeys::create($db, 'Writes', true, MCP_APP_KEY)['key'],
        'publish' => McpKeys::create($db, 'Publishes', true, MCP_APP_KEY, true)['key'],
    ];
}

/**
 * What a call could have changed, counted.
 *
 * @return array<string, int>
 */
function mcpFootprint(App\Core\Db $db): array
{
    $counts = [];
    foreach (['pages', 'page_drafts', 'menus', 'menu_items', 'media', 'mcp_uploads', 'settings', 'activity', 'design_library', 'snippets'] as $table) {
        $counts[$table] = (int) ($db->one("SELECT COUNT(*) AS n FROM {$table}")['n'] ?? 0);
    }
    $counts['settings_text'] = crc32(json_encode($db->all('SELECT `key`, value_json FROM settings ORDER BY `key`')) ?: '');

    return $counts;
}

/**
 * One file sent to an upload address, as curl -F sends it.
 *
 * @param array<string, string> $headers
 */
function mcpUpload(string $url, ?string $file, array $headers = []): Response
{
    $path = (string) parse_url($url, PHP_URL_PATH);
    $before = [$_FILES, $_SERVER];
    $_FILES = $file === null ? [] : ['file' => ['name' => basename($file), 'type' => 'application/octet-stream', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($file)]];
    foreach ($headers as $name => $value) {
        $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
    }
    try {
        return dispatch($path, null, 'POST', [], '203.0.113.10', mediaAdminContainer());
    } finally {
        [$_FILES, $_SERVER] = $before;
    }
}

testBothDrivers('every tool answers to the keys it is listed to, and to no other, changing nothing when refused', function (string $driver) {
    $db = adminSite($driver);
    $keys = mcpKeys($db);
    $listed = [];
    foreach ($keys as $level => $key) {
        [$message, $headers] = modern('tools/list');
        $answer = json_decode(mcp($message, $key, $headers)->body, true);
        $listed[$level] = array_column($answer['result']['tools'] ?? [], 'annotations', 'name');
    }
    // Each level holds the one below it, so the publishing key's list is every tool there is.
    assertEquals([], array_diff_key($listed['read'], $listed['write']), 'what reads, writes too');
    assertEquals([], array_diff_key($listed['write'], $listed['publish']), 'what writes, publishes too');
    assertEquals(20, count($listed['publish']), 'every tool: 9 that read, 7 that write, 4 that publish');
    foreach ($listed['read'] as $name => $annotations) {
        assertTrue(($annotations['readOnlyHint'] ?? null) === true, "{$name}: a read key is offered only what reads");
    }
    foreach (array_diff_key($listed['publish'], $listed['read']) as $name => $annotations) {
        assertTrue(($annotations['readOnlyHint'] ?? null) === false, "{$name}: what is not offered to a read key says it writes");
    }
    // What has no draft, and is seen at once, is only for the key that publishes (D-303).
    $publishing = array_values(array_diff(array_keys($listed['publish']), array_keys($listed['write'])));
    sort($publishing);
    // A snippet too (D-306): its words are on every page that names it the moment they are saved.
    assertEquals(['publish_page', 'save_menu', 'save_snippet', 'set_header_footer'], $publishing, 'the publishing tools');

    // And the matrix itself: every tool, by every key. One not listed to a key is refused by the
    // protocol before the tool is reached, and the site is as it was.
    foreach ($keys as $level => $key) {
        foreach (array_keys($listed['publish']) as $name) {
            if (isset($listed[$level][$name])) {
                continue;
            }
            $before = mcpFootprint($db);
            [$message, $headers] = modern('tools/call', ['name' => $name, 'arguments' => ['id' => 1, 'locale' => 'en', 'name' => 'Main', 'items' => [], 'small_print' => 'x', 'filename' => 'a.jpg', 'url' => 'https://example.com/a.jpg', 'set' => [], 'pages' => [1], 'values' => ['en' => 'x']]]);
            $answer = json_decode(mcp($message, $key, $headers)->body, true);
            assertEquals(-32602, $answer['error']['code'] ?? null, "{$level} calling {$name}: refused");
            assertEquals($before, mcpFootprint($db), "{$level} calling {$name}: nothing changed");
        }
    }
});

test('every tool the server lists is one it answers, and it answers none it does not list', function () {
    $source = (string) file_get_contents(dirname(__DIR__) . '/app/Modules/Mcp/McpTools.php');
    $call = substr($source, (int) strpos($source, 'match ($name) {'));
    $call = substr($call, 0, (int) strpos($call, 'default =>'));
    preg_match_all("~^\\s*'([a-z_]+)' =>~m", $call, $answered);
    preg_match_all("~self::tool\\('([a-z_]+)'~", $source, $defined);
    $answered = $answered[1];
    $defined = $defined[1];
    sort($answered);
    sort($defined);
    assertEquals($defined, $answered, 'the list and the dispatch name the same tools');
    // And the definitions are the list a key is given: none is defined anywhere else.
    $tools = new McpTools(new Container());
    $all = array_column($tools->definitions(['id' => 1, 'name' => 'k', 'can_write' => true, 'can_publish' => true, 'created_at' => '', 'last_used_at' => null, 'revoked_at' => null]), 'name');
    sort($all);
    assertEquals($defined, $all, 'every defined tool is offered to a key that publishes');
});

testBothDrivers('an upload address takes one picture, once, in its time, while its key still writes', function (string $driver) {
    $db = adminSite($driver);
    $keys = mcpKeys($db);
    $media = mediaAdminContainer();
    $start = static function (string $key, string $filename = 'harbour.jpg') use ($media): array {
        return tool($key, 'start_upload', ['filename' => $filename, 'alt' => 'The harbour at dawn'], $media)['structuredContent'] ?? [];
    };
    // Skipped where GD is not, as every test that makes a picture is (imageFixture).
    $jpeg = imageFixture(tmpPath('mcp-upload.jpg'), 640, 400);
    $copy = static function () use ($jpeg): string {
        $file = tmpPath('mcp-upload-' . bin2hex(random_bytes(4)) . '.jpg');
        copy($jpeg, $file);

        return $file;
    };

    $offer = $start($keys['write']);
    assertTrue(preg_match('~^https?://[^/]+/mcp/upload/bxu_[0-9a-f]{48}$~', (string) ($offer['upload_url'] ?? '')) === 1, 'an address: ' . json_encode($offer));
    assertContains("'file=@harbour.jpg'", (string) ($offer['command'] ?? ''), 'and the line that sends the file');
    $token = substr((string) $offer['upload_url'], -52);
    assertEquals(0, (int) ($db->one('SELECT COUNT(*) AS n FROM mcp_uploads WHERE token_hash = ?', [$token])['n'] ?? -1), 'kept only as its hash');

    $sent = mcpUpload($offer['upload_url'], $copy());
    $answer = json_decode($sent->body, true);
    assertEquals(200, $sent->status, 'taken: ' . $sent->body);
    $id = (int) ($answer['id'] ?? 0);
    assertEquals('The harbour at dawn', $answer['picture']['alt']['en'] ?? null, 'described as asked');
    assertEquals('harbour', (string) ($db->one('SELECT filename FROM media WHERE id = ?', [$id])['filename'] ?? ''), 'named as asked');
    assertEquals(['ai_added'], array_column($db->all("SELECT action FROM activity WHERE kind = 'media' AND subject_id = ?", [$id]), 'action'), 'the log says an AI client added it');

    assertEquals(404, mcpUpload($offer['upload_url'], $copy())->status, 'used once, it opens nothing again');

    $late = $start($keys['write']);
    $db->query('UPDATE mcp_uploads SET expires_at = ? WHERE used_at IS NULL', [gmdate('Y-m-d H:i:s', time() - 1)]);
    assertEquals(404, mcpUpload($late['upload_url'], $copy())->status, 'past its time, nothing');

    $revoked = $start($keys['write']);
    McpKeys::revoke($db, (int) ($db->one("SELECT id FROM mcp_keys WHERE name = 'Writes'")['id'] ?? 0));
    assertEquals(404, mcpUpload($revoked['upload_url'], $copy())->status, 'its key revoked, nothing');

    $other = $start($keys['publish']);
    assertEquals(404, mcpUpload(substr($other['upload_url'], 0, -1) . (str_ends_with($other['upload_url'], '0') ? '1' : '0'), $copy())->status, 'a token one character off opens nothing');
    assertEquals(403, mcpUpload($other['upload_url'], $copy(), ['Origin' => 'https://elsewhere.example'])->status, 'a page on another site may not send');
    assertEquals(400, mcpUpload($other['upload_url'], null)->status, 'no file, no claim');
    $text = tmpPath('mcp-upload.txt');
    file_put_contents($text, "not a picture\n");
    $refused = mcpUpload($other['upload_url'], $text);
    assertEquals(422, $refused->status, 'what is no picture is refused: ' . $refused->body);
    assertEquals(404, mcpUpload($other['upload_url'], $copy())->status, 'and the address is spent by the try');

    assertEquals(1, (int) ($db->one('SELECT COUNT(*) AS n FROM media')['n'] ?? 0), 'one picture in the library, the one sent first');
});

test('a picture is never fetched from the server\'s own neighbours', function () {
    // Refused before any request is made: an address written as a number, or a name the site
    // knows to be local. Each would otherwise be called by the server, on a model's say-so.
    foreach ([
        'https://127.0.0.1/a.jpg', 'https://localhost/a.jpg', 'https://10.0.0.5/a.jpg', 'https://172.16.0.1/a.jpg',
        'https://192.168.1.2/a.jpg', 'https://169.254.169.254/latest/meta-data', 'https://0.0.0.0/a.jpg',
        'https://100.64.0.1/a.jpg', 'https://192.0.0.170/a.jpg', 'https://198.18.0.1/a.jpg',
        'https://[::1]/a.jpg', 'https://[::ffff:127.0.0.1]/a.jpg', 'https://[::ffff:7f00:1]/a.jpg', 'https://[::127.0.0.1]/a.jpg', 'https://[fe80::1]/a.jpg', 'https://[fc00::1]/a.jpg',
        'https://[64:ff9b::7f00:1]/a.jpg', 'https://[2002:7f00:1::1]/a.jpg', 'https://[2001:0:4136::1]/a.jpg',
        'https://printer.local/a.jpg', 'https://box.localhost/a.jpg',
    ] as $url) {
        assertThrows(static fn () => McpSite::fetch($url), t('address.private'));
    }
    foreach (['http://pictures.example/a.jpg', 'file:///etc/passwd', 'ftp://pictures.example/a.jpg', 'gopher://127.0.0.1/', 'https://user:pass@pictures.example/a.jpg', '/etc/passwd'] as $url) {
        assertThrows(static fn () => McpSite::fetch($url), t('address.https'));
    }
    // A name is resolved once, and every address it gives must be public.
    $refused = static function (string ...$addresses): string {
        try {
            PublicAddress::check('https://pictures.example/a.jpg', static fn (string $host): array => array_values($addresses));
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }

        return 'called';
    };
    assertEquals(t('address.private'), $refused('100.100.1.1'), 'a name that is the host\'s shared network');
    assertEquals(t('address.private'), $refused('64:ff9b::a00:1'), 'a name that is 10.0.0.1 through NAT64');
    assertEquals(t('address.private'), $refused('93.184.215.14', '169.254.169.254'), 'one inward among public ones');
    assertEquals('called', $refused('93.184.215.14', '2606:4700::1111'), 'public, called');
    // An IPv4 address written as IPv6 is refused even when it is public: PHP 8.1 and 8.2's filters
    // took ::ffff:127.0.0.1 for public (CI, ed2dd30), so the whole range goes by its bytes.
    assertTrue(!PublicAddress::public('::ffff:8.8.8.8'), 'a mapped address, refused whatever it maps');
    assertTrue(PublicAddress::public('100.128.0.1') && PublicAddress::public('100.63.255.255'), 'the shared range\'s neighbours are public');
});

test('what a tool does is reached only through the tools a key is offered', function () {
    // The classes that do a tool's work are made where the gate stands (McpTools::call, after
    // McpServer asked offers(): tools/opengrep/rules/boxlet-mcp-gate.yaml), and in the few places
    // that are a tool's own work: the upload address, claimed by its token, keeps its picture as
    // add_media_from_url does; a menu's language is checked as a page's is.
    $allowed = [
        'McpPages' => ['McpTools.php'],
        'McpTranslate' => ['McpTools.php'],
        'McpNavigation' => ['McpTools.php'],
        'McpSite' => ['McpTools.php', 'McpNavigation.php', 'McpUploads.php', 'McpUploadController.php'],
    ];
    $found = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/app', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!str_ends_with((string) $file, '.php')) {
            continue;
        }
        preg_match_all('~new\s+\\\\?(?:App\\\\Modules\\\\Mcp\\\\)?(McpPages|McpTranslate|McpNavigation|McpSite)\b~', (string) file_get_contents((string) $file), $made);
        foreach (array_unique($made[1]) as $class) {
            $found[$class][] = basename((string) $file);
        }
    }
    foreach ($allowed as $class => $where) {
        $at = $found[$class] ?? [];
        sort($at);
        assertEquals([], array_values(array_diff($at, $where)), "{$class} is made only where its work is gated");
    }
    assertTrue(in_array('McpTools.php', $found['McpPages'] ?? [], true), 'and the measure sees the one place it is made');
});
