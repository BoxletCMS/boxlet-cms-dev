<?php

/**
 * BOXLETCMS.ORG FOR v0.2.1 (PLAN.md D-305; the owner, 2026-12-08: "napravi v0.2.1 izdanje i
 * ažuriraj boxletcms.org"). The AI apps page names what an AI app may now do (menus, the header's
 * menu and button and the footer with a key that publishes; pictures from its own computer) and
 * says, as the owner chose (D-303), that such a key replaces a menu's items; the home page stops
 * promising that nothing goes live and nothing is deleted; Why says when v0.2.1 came out; the
 * changelog gets v0.2.1 first. Every claim checked against McpTools, McpNavigation, McpUploads,
 * PublicAddress and the commits since v0.2.0.
 *
 *   php tools/site/content-8.php <site root> <site address> <folder of the new pictures> [--dry]
 */

use App\Support\RichText;

$newPictures = [];

require __DIR__ . '/kit.php';

$released = '8 December 2026';
$links = static fn (string $html): string => RichText::sanitize((string) preg_replace_callback('~(?<=href=")site:([a-z0-9/-]*)(?=")~', static fn (array $m): string => $reference($m[1]), $html));
/** A block's richtext field changed from what it was ($from, exactly or as a part) to $to. */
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

// ---- the AI apps page ------------------------------------------------------------------------
$page('features/ai-apps', static function (array $blocks, array $sections) use ($swap): array {
    $said = [];
    if ($swap($blocks, '<li>Read your pages, pictures, the blocks there are and your design.</li>', '<li>Read your pages, pictures, menus, header and footer, the blocks there are and your design.</li>')) {
        $said[] = 'reads menus, header and footer';
    }
    if ($swap($blocks, '<li>Add pictures from an address on the web, with their descriptions.</li>', '<li>Add pictures from an address on the web, or send them from the computer it runs on, with their descriptions.</li><li>With a key that publishes: make and change menus, and choose the header\'s menu and button and what the footer says.</li>')) {
        $said[] = 'pictures from its computer; menus, header and footer';
    }
    if ($swap($blocks, '<li><strong>And publish pages:</strong> only a key like this may put a page live without you.</li>', '<li><strong>And publish:</strong> only a key like this may put a page live, or change the menus, the header\'s button and the footer, without you. Those have no draft: they change on the site at once.</li>')) {
        $said[] = 'what a key that publishes may';
    }
    if ($swap($blocks, '<p>An AI app can\'t delete anything. Every change', '<p>An AI app can\'t delete anything, except that a key that publishes replaces a menu\'s items when it saves the menu. Every change')) {
        $said[] = 'nothing deleted but a menu\'s items';
    }

    return [$blocks, $sections, $said];
});

// ---- home: a key that publishes changes the site at once --------------------------------------
$page('', static function (array $blocks, array $sections) use ($swap): array {
    $said = $swap($blocks, '<p>Nothing goes live until you publish it, nothing is deleted, and every change is in the activity log.</p>', '<p>A page goes live when you publish it, unless you gave the app a key that publishes, and every change is in the activity log.</p>')
        ? ['the AI section\'s promise'] : [];

    return [$blocks, $sections, $said];
});

// ---- Why: when the versions came out ----------------------------------------------------------
$page('why', static function (array $blocks, array $sections) use ($swap, $released): array {
    foreach ($blocks as $i => $block) {
        foreach ($block['content']['items'] ?? [] as $n => $item) {
            $answer = (string) ($item['answer'] ?? '');
            if (str_contains($answer, 'and v0.2.0 on 1 November.')) {
                $blocks[$i]['content']['items'][$n]['answer'] = str_replace('v0.1.0 came out on 15 October 2026 and v0.2.0 on 1 November.', "v0.1.0 came out on 15 October 2026, v0.2.0 on 1 November and v0.2.1 on {$released}.", $answer);

                return [$blocks, $sections, ['v0.2.1 named']];
            }
        }
    }

    return [$blocks, $sections, []];
});

// ---- the changelog's v0.2.1, first ----------------------------------------------------------------
$entry = ['text', ['heading' => "v0.2.1 · {$released}", 'body' => $links('<ul>'
    // Stored without the <p> inside a list item: the sanitiser keeps a list item's words bare.
    . '<li><p><strong>AI apps do more.</strong> With a key that publishes, an app makes and changes menus and sets the header\'s menu and button and the footer. Any key that writes can send pictures from the computer the app runs on, through an address that works once. Asked to translate, an app uses Boxlet\'s own AI translation, so each page is linked to its original. <a href="site:features/ai-apps">AI apps</a></p></li>'
    . '<li><p>Security: a picture an AI app asks for, and a form\'s web address, can\'t reach the server\'s own network by more kinds of address. Libraries updated, two with security fixes.</p></li>'
    . '<li><p>The activity log says whether a message from a form that keeps none was emailed or sent on.</p></li>'
    . '</ul>')], '', []];
$page('changelog', static function (array $blocks, array $sections) use ($entry, $has, $insert): array {
    if ($has($blocks, $entry[1]['heading'])) {
        return [$blocks, $sections, []];
    }
    [$blocks, $sections] = $insert($blocks, $sections, 0, [['style' => [], 'blocks' => [$entry]]]);

    return [$blocks, $sections, ['v0.2.1 added']];
});

$finish();
