<?php

// Snippets over MCP (PLAN.md D-306, the owner): read by any key, made or changed only by one
// that publishes, kept as the Snippets screen keeps them. Nothing is deleted, and a name never
// changes. navigationCall() and mcpPublishKey() come from mcp_navigation_test.php, mcpKey() from
// mcp_test.php, adminSite() from pages_admin_test.php.

testBothDrivers('a snippet is made and changed by a key that publishes, language by language, and read by any key', function (string $driver) {
    $db = adminSite($driver);
    $key = mcpPublishKey($db);

    $made = navigationCall($key, 'save_snippet', ['name' => 'Hours', 'values' => ['en' => 'Mon–Fri <strong>9–17</strong><script>alert(1)</script>']]);
    assertEquals(true, $made['snippet']['made'] ?? null, 'made: ' . json_encode($made));
    assertEquals('hours', $made['snippet']['name'] ?? null, 'its name, lower case as the screen makes it');
    assertEquals('{{snippet:hours}}', $made['snippet']['tag'] ?? null, 'the tag that places it');
    assertEquals('Mon–Fri <strong>9–17</strong>', $made['snippet']['values']['en'] ?? null, 'kept as inline rich text, the script gone');
    assertEquals(['ai_created'], array_column($db->all("SELECT action FROM activity WHERE kind = 'snippet'"), 'action'), 'the log says an AI client added it');

    // Croatian given, English left as it was.
    $changed = navigationCall($key, 'save_snippet', ['name' => 'hours', 'values' => ['hr' => 'pon–pet 9–17']]);
    assertEquals(false, $changed['snippet']['made'] ?? null, 'the same snippet');
    assertEquals(['en' => 'Mon–Fri <strong>9–17</strong>', 'hr' => 'pon–pet 9–17'], App\Modules\Snippets\Snippets::all($db)['hours'] ?? null, 'each language as last given');
    assertEquals(['ai_created', 'ai_saved'], array_column($db->all("SELECT action FROM activity WHERE kind = 'snippet' ORDER BY id"), 'action'), 'and that it changed it');

    // Refused, each before anything is written.
    $before = $db->all('SELECT name, locale, value FROM snippets ORDER BY id');
    foreach ([
        'a name no tag can hold' => ['name' => 'Opening hours!', 'values' => ['en' => 'x']],
        'a language the site has not' => ['name' => 'hours', 'values' => ['de' => 'Mo–Fr']],
        'no words at all' => ['name' => 'hours', 'values' => []],
        'words that are not text' => ['name' => 'hours', 'values' => ['en' => ['x']]],
    ] as $what => $arguments) {
        $answer = navigationCall($key, 'save_snippet', $arguments);
        assertTrue(isset($answer['error']), "{$what}: refused");
        assertEquals($before, $db->all('SELECT name, locale, value FROM snippets ORDER BY id'), "{$what}: nothing written");
    }

    $read = navigationCall(mcpKey($db, false), 'get_snippets');
    assertEquals([['name' => 'hours', 'tag' => '{{snippet:hours}}', 'values' => ['en' => 'Mon–Fri <strong>9–17</strong>', 'hr' => 'pon–pet 9–17']]], $read['snippets'] ?? null, 'a key that reads sees it');
    // Nor a key that writes drafts: refused by the protocol, not offered at all.
    [$message, $headers] = modern('tools/call', ['name' => 'save_snippet', 'arguments' => ['name' => 'x', 'values' => ['en' => 'x']]]);
    assertEquals(-32602, json_decode(mcp($message, mcpKey($db, true), $headers)->body, true)['error']['code'] ?? null, 'a key that writes drafts cannot change one');
    assertEquals(['hours'], array_keys(App\Modules\Snippets\Snippets::all($db)), 'and nothing was made');
});
