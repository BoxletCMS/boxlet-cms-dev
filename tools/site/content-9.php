<?php

/**
 * BOXLETCMS.ORG FOR v0.3.0 (PLAN.md D-308; the owner, 2026-12-09: "ok, idemo na v0.3.0", as D-305
 * did for v0.2.1). Forms say that Cloudflare Turnstile may be added for every form, off until the
 * owner turns it on; Privacy says the same, as it sends a visitor's details to Cloudflare; Speed
 * says the kept pages are listed and removed one by one; the AI apps page names snippets (read by
 * every key, added and changed by a key that publishes, no draft); Why says when v0.3.0 came
 * out; the changelog gets v0.3.0 first. Every claim checked against Turnstile, TurnstileController,
 * PageCache::kept/forget, McpSnippets and McpTools.
 *
 *   php tools/site/content-9.php <site root> <site address> <folder of the new pictures> [--dry]
 */

use App\Support\RichText;

$newPictures = [];

require __DIR__ . '/kit.php';

$released = '9 December 2026';
$links = static fn (string $html): string => RichText::sanitize((string) preg_replace_callback('~(?<=href=")site:([a-z0-9/-]*)(?=")~', static fn (array $m): string => $reference($m[1]), $html));
/** A block's richtext field changed from what it was ($from, as a part) to $to. */
$swap = static function (array &$blocks, string $from, string $to, string $field = 'body'): bool {
    foreach ($blocks as $i => $block) {
        $now = $block['content'][$field] ?? null;
        if (is_string($now) && str_contains($now, $from)) {
            $blocks[$i]['content'][$field] = str_replace($from, $to, $now);

            return true;
        }
    }

    return false;
};

// ---- Forms: Turnstile as well, if the owner wants it --------------------------------------------
$page('features/forms', static function (array $blocks, array $sections) use ($swap): array {
    $said = $swap($blocks, '<p>A hidden field, a timing check and a per-sender limit.</p>', '<p>A hidden field, a timing check and a per-sender limit, always on. Cloudflare Turnstile as well, if you want it: switched on for every form in Settings → Forms, with the two keys Cloudflare gives you. It is off until you turn it on, because it sends a visitor\'s details to Cloudflare.</p>')
        ? ['Turnstile'] : [];

    return [$blocks, $sections, $said];
});

// ---- Privacy: what Turnstile would send ----------------------------------------------------------
$page('features/privacy', static function (array $blocks, array $sections) use ($swap): array {
    $said = $swap($blocks, 'Forms keep a salted hash of the sender\'s IP for spam limits, never the address.</p>', 'Forms keep a salted hash of the sender\'s IP for spam limits, never the address. Cloudflare Turnstile, which you may add to your forms, is off until you turn it on: it sends a visitor\'s details to Cloudflare.</p>')
        ? ['Turnstile off until turned on'] : [];

    return [$blocks, $sections, $said];
});

// ---- Speed: the kept pages, listed ---------------------------------------------------------------
$page('features/speed-seo', static function (array $blocks, array $sections) use ($swap): array {
    $said = $swap($blocks, '<li>A page cache that empties the moment you change anything.</li>', '<li>A page cache that empties the moment you change anything. Settings lists the pages it keeps, to remove one or all.</li>')
        ? ['the kept pages listed'] : [];

    return [$blocks, $sections, $said];
});

// ---- the AI apps page: snippets ------------------------------------------------------------------
$page('features/ai-apps', static function (array $blocks, array $sections) use ($swap): array {
    $said = [];
    if ($swap($blocks, '<li>Read your pages, pictures, menus, header and footer, the blocks there are and your design.</li>', '<li>Read your pages, pictures, menus, header and footer, snippets, the blocks there are and your design.</li>')) {
        $said[] = 'reads snippets';
    }
    if ($swap($blocks, 'make and change menus, and choose the header\'s menu and button and what the footer says.</li>', 'make and change menus and snippets, and choose the header\'s menu and button and what the footer says.</li>')) {
        $said[] = 'a key that publishes changes snippets';
    }
    if ($swap($blocks, 'or change the menus, the header\'s button and the footer, without you.', 'or change the menus, the header\'s button, the footer and the snippets, without you.')) {
        $said[] = 'snippets have no draft';
    }

    return [$blocks, $sections, $said];
});

// ---- Why: when the versions came out -------------------------------------------------------------
$page('why', static function (array $blocks, array $sections) use ($released): array {
    foreach ($blocks as $i => $block) {
        foreach ($block['content']['items'] ?? [] as $n => $item) {
            $answer = (string) ($item['answer'] ?? '');
            if (str_contains($answer, 'v0.2.0 on 1 November and v0.2.1 on 8 December 2026.')) {
                $blocks[$i]['content']['items'][$n]['answer'] = str_replace('v0.2.0 on 1 November and v0.2.1 on 8 December 2026.', "v0.2.0 on 1 November, v0.2.1 on 8 December and v0.3.0 on {$released}.", $answer);

                return [$blocks, $sections, ['v0.3.0 named']];
            }
        }
    }

    return [$blocks, $sections, []];
});

// ---- the changelog's v0.3.0, first ---------------------------------------------------------------
$entry = ['text', ['heading' => "v0.3.0 · {$released}", 'body' => $links('<ul>'
    // Stored without the <p> inside a list item: the sanitiser keeps a list item's words bare.
    . '<li><p><strong>Cloudflare Turnstile for forms</strong>, if you want it: Settings → Forms turns it on for every form, on top of the checks that are always on. Off until you choose it. <a href="site:features/forms">Forms</a></p></li>'
    . '<li><p><strong>The page cache, listed.</strong> Settings shows the pages it keeps and when; remove one, or all.</p></li>'
    . '<li><p><strong>AI apps and snippets.</strong> Every key reads them; a key that publishes adds and changes them. <a href="site:features/ai-apps">AI apps</a></p></li>'
    . '<li><p>Adding a language lists first the ones Boxlet has visitor words for, marked included. After a location database update, Statistics says which one is in use by its date. llms.txt is served as UTF-8 on Apache; on nginx, Settings gives the line to add.</p></li>'
    . '</ul>')], '', []];
$page('changelog', static function (array $blocks, array $sections) use ($entry, $has, $insert): array {
    if ($has($blocks, $entry[1]['heading'])) {
        return [$blocks, $sections, []];
    }
    [$blocks, $sections] = $insert($blocks, $sections, 0, [['style' => [], 'blocks' => [$entry]]]);

    return [$blocks, $sections, ['v0.3.0 added']];
});

$finish();
