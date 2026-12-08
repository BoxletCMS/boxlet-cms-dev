<?php

use App\Modules\Mcp\McpKeys;
use App\Modules\Settings\SiteChrome;

// Menus, the header's menu and button, and the footer over MCP (PLAN.md D-303): read by any key,
// changed only by one that publishes, through the same checks the Navigation screen makes.
// tool() and modern() come from mcp_test.php, adminSite() from pages_admin_test.php.

/** A key that publishes. */
function mcpPublishKey(App\Core\Db $db): string
{
    return McpKeys::create($db, 'Publishes', true, MCP_APP_KEY, true)['key'];
}

/**
 * @param array<string, mixed> $arguments
 * @return array<string, mixed> the tool's structured result, or its error text under 'error'
 */
function navigationCall(string $key, string $name, array $arguments = []): array
{
    $result = tool($key, $name, $arguments);

    return ($result['isError'] ?? false) === true ? ['error' => (string) ($result['content'][0]['text'] ?? '')] : (array) ($result['structuredContent'] ?? []);
}

testBothDrivers('a menu is made from pages and addresses, read back, and replaced whole', function (string $driver) {
    $db = adminSite($driver);
    $key = mcpPublishKey($db);
    $about = createPage($db, 'en', 'about', 'About us');
    $team = createPage($db, 'en', 'team', 'The team');
    $croatian = createPage($db, 'hr', 'o-nama', 'O nama');

    $made = navigationCall($key, 'save_menu', ['locale' => 'en', 'name' => 'Main', 'items' => [
        ['page_id' => $about, 'children' => [['page_id' => $team, 'label' => 'Our team']]],
        ['label' => 'Shop', 'url' => 'https://shop.example.com/'],
    ]]);
    assertEquals(true, $made['menu']['made'] ?? null, 'made: ' . json_encode($made));
    assertEquals([
        ['label' => 'About us', 'page_id' => $about, 'url' => null, 'children' => [['label' => 'Our team', 'page_id' => $team, 'url' => null]]],
        ['label' => 'Shop', 'page_id' => null, 'url' => 'https://shop.example.com/', 'children' => []],
    ], $made['menu']['items'] ?? [], 'as given, in order; a page with no label of its own by its title');
    assertContains('not shown anywhere yet', (string) ($made['shown'] ?? ''), 'and it says where it is not yet');
    assertEquals(['ai_created'], array_column($db->all("SELECT action FROM activity WHERE kind = 'menu'"), 'action'), 'the log says an AI client made it');

    $replaced = navigationCall($key, 'save_menu', ['locale' => 'en', 'name' => 'Main', 'items' => [['page_id' => $team]]]);
    assertEquals(false, $replaced['menu']['made'] ?? null, 'the same menu');
    assertEquals(1, (int) ($db->one('SELECT COUNT(*) AS n FROM menu_items')['n'] ?? 0), 'its items replaced, not added to');
    assertEquals(1, (int) ($db->one('SELECT COUNT(*) AS n FROM menus')['n'] ?? 0), 'one menu');

    // Refused, each before anything is written.
    $before = $db->all('SELECT * FROM menu_items ORDER BY id');
    foreach ([
        'a page of another language' => ['items' => [['page_id' => $croatian]]],
        'an address no link may have' => ['items' => [['label' => 'Run', 'url' => 'javascript:alert(1)']]],
        'an address with no label' => ['items' => [['url' => 'https://example.com/']]],
        'a third level' => ['items' => [['page_id' => $about, 'children' => [['page_id' => $team, 'children' => [['page_id' => $about]]]]]]],
        'one good item before a bad one' => ['items' => [['page_id' => $about], ['label' => 'x', 'url' => 'data:text/html,hi']]],
        'a language the site has not' => ['locale' => 'de', 'items' => []],
    ] as $what => $arguments) {
        $answer = navigationCall($key, 'save_menu', $arguments + ['locale' => 'en', 'name' => 'Main']);
        assertTrue(isset($answer['error']), "{$what}: refused");
        assertEquals($before, $db->all('SELECT * FROM menu_items ORDER BY id'), "{$what}: nothing written");
    }

    $read = navigationCall(mcpKey($db, false), 'get_navigation');
    assertEquals('Main', $read['languages']['en']['menus'][0]['name'] ?? null, 'a key that reads sees it');
    assertEquals([], $read['languages']['hr']['menus'] ?? null, 'in its own language only');
});

testBothDrivers('the header\'s menu and button and the footer are set as the Navigation screen sets them, and shown', function (string $driver) {
    $db = adminSite($driver);
    $key = mcpPublishKey($db);
    $about = createPage($db, 'en', 'about', 'About us');
    navigationCall($key, 'save_menu', ['locale' => 'en', 'name' => 'Main', 'items' => [['page_id' => $about, 'label' => 'Who we are']]]);

    $set = navigationCall($key, 'set_header_footer', [
        'header_menu' => 'Main',
        'footer_menus' => ['none', 'Main'],
        'locale' => 'en',
        'button' => ['label' => 'Get in touch', 'page_id' => $about],
        'footer_columns' => [['title' => 'Visit', 'text' => '<p>Harbour 1, <strong>Split</strong><script>alert(1)</script></p>']],
        'small_print' => '© The harbour',
    ]);
    assertTrue(!isset($set['error']), 'set: ' . json_encode($set));
    assertEquals('Main', SiteChrome::menuName($db), 'the header shows the menu');
    assertEquals([1 => 'none', 2 => 'Main', 3 => 'none'], SiteChrome::footerMenus($db), 'and the second footer column');
    $header = SiteChrome::header($db, 'en');
    assertEquals(['Get in touch', 'page:' . $about], [$header['button']['label'], $header['button']['url']], 'the button points at the page, not its address');
    $footer = SiteChrome::footer($db, 'en');
    assertEquals('Visit', $footer['columns'][0]['title'], 'a column\'s title');
    assertTrue(!str_contains($footer['columns'][0]['text'], 'script') && str_contains($footer['columns'][0]['text'], '<strong>Split</strong>'), 'its text through the footer\'s whitelist: ' . $footer['columns'][0]['text']);
    assertEquals('© The harbour', $footer['small_print'], 'the small print');
    assertEquals($about, $set['languages']['en']['button']['page_id'] ?? null, 'read back as the page');
    assertEquals(['ai_header_saved'], array_column($db->all("SELECT action FROM activity WHERE kind = 'design'"), 'action'), 'the log says an AI client changed them');

    // Only what is given changes: a second call with the small print alone leaves the rest.
    navigationCall($key, 'set_header_footer', ['locale' => 'en', 'small_print' => '© 2026']);
    assertEquals(['Get in touch', 'Visit', 'Main'], [SiteChrome::header($db, 'en')['button']['label'], SiteChrome::footer($db, 'en')['columns'][0]['title'], SiteChrome::menuName($db)], 'the rest as it was');

    foreach ([
        'a menu there is not' => ['header_menu' => 'Nowhere'],
        'a footer column\'s menu there is not' => ['footer_menus' => ['Nowhere']],
        'a fourth footer column' => ['footer_menus' => ['none', 'none', 'none', 'none']],
        'a button to a script' => ['locale' => 'en', 'button' => ['label' => 'x', 'url' => 'javascript:alert(1)']],
        'a button to a page of another language' => ['locale' => 'hr', 'button' => ['label' => 'x', 'page_id' => $about]],
        'words with no language' => ['small_print' => 'x'],
    ] as $what => $arguments) {
        $before = $db->all('SELECT `key`, value_json FROM settings ORDER BY `key`');
        assertTrue(isset(navigationCall($key, 'set_header_footer', $arguments)['error']), "{$what}: refused");
        assertEquals($before, $db->all('SELECT `key`, value_json FROM settings ORDER BY `key`'), "{$what}: nothing written");
    }

    $page = dispatch('/about');
    assertContains('Who we are', $page->body, 'a visitor sees the menu in the header');
    assertContains('Get in touch', $page->body, 'and the button');
    assertContains('© 2026', $page->body, 'and the footer');
});
