<?php

use App\Core\Container;
use App\Core\Session;
use App\Modules\Forms\FormState;
use App\Modules\Forms\FormToken;
use App\Modules\Forms\Turnstile;
use App\Support\Secret;

// Cloudflare Turnstile on every form, as an addition (PLAN.md D-306, the owner). Cloudflare is
// never asked: the container's turnstile_post answers in its place. formSite(), FORM_KEY and
// storedMessages() come from form_submit_test.php.

const TURNSTILE_SITE = '0x4AAAAAAAtestSiteKey';
const TURNSTILE_SECRET = '0x4AAAAAAAtestSecretKey';

/**
 * A send from a visitor whose browser holds $token from the widget, Cloudflare answering $answer
 * (or throwing it, when it is a Throwable). What Cloudflare was sent lands in $asked.
 *
 * @param array<string, mixed> $site formSite()'s
 * @param array<string, mixed>|Throwable $answer
 * @param list<array<string, string>> $asked
 */
function turnstileSend(array $site, string $token, array|Throwable $answer, array &$asked): App\Core\Response
{
    FormState::clear();

    return dispatch("/form/{$site['form']}", null, 'POST', [
        'page' => (string) $site['page'],
        'started' => FormToken::issue($site['form'], FORM_KEY, time() - 5),
        'website' => '',
        Turnstile::FIELD => $token,
        'f' => ['name' => 'Ana', 'email' => 'ana@example.org', 'message' => 'Hello there'],
    ], '198.51.100.7', static function (Container $container) use ($site, $answer, &$asked): void {
        $container->set('mail_transport', static fn () => $site['mail']);
        // Not an arrow function outside: one captures by value, and $asked would stay empty.
        $container->set('turnstile_post', static function () use ($answer, &$asked): Closure {
            return static function (string $url, array $headers, string $body) use ($answer, &$asked): array {
                parse_str($body, $sent);
                $asked[] = ['url' => $url] + array_map(static fn (mixed $v): string => is_string($v) ? $v : '(not text)', $sent);
                if ($answer instanceof Throwable) {
                    throw $answer;
                }

                return [200, (string) json_encode($answer)];
            };
        });
    });
}

testBothDrivers('the owner switches Turnstile on with both keys, the secret kept sealed and never shown whole', function (string $driver) {
    $site = formSite($driver);
    $db = $site['db'];
    $_SESSION['admin_id'] = (int) ($db->one('SELECT id FROM admin')['id'] ?? 0);
    $post = static fn (array $fields): App\Core\Response => dispatch('/admin/settings/forms', null, 'POST', $fields + ['_csrf' => (new Session())->csrfToken()]);

    // Refused, nothing saved: on without keys, and keys that are not keys.
    $post(['turnstile_on' => '1', 'turnstile_site_key' => '', 'turnstile_secret' => '']);
    assertEquals(['on' => false, 'site_key' => '', 'secret' => ''], Turnstile::stored($db), 'on with no keys');
    $post(['turnstile_on' => '1', 'turnstile_site_key' => 'a key" onload="x', 'turnstile_secret' => TURNSTILE_SECRET]);
    assertEquals('', Turnstile::stored($db)['site_key'], 'a site key that is not one');

    $post(['turnstile_on' => '1', 'turnstile_site_key' => TURNSTILE_SITE, 'turnstile_secret' => TURNSTILE_SECRET]);
    $stored = Turnstile::stored($db);
    assertTrue($stored['on'] && $stored['site_key'] === TURNSTILE_SITE, 'on, with its site key');
    assertTrue(!str_contains($stored['secret'], TURNSTILE_SECRET) && Secret::open($stored['secret'], FORM_KEY) === TURNSTILE_SECRET, 'the secret sealed with APP_KEY');
    $tab = dispatch('/admin/settings/forms')->body;
    assertTrue(!str_contains($tab, TURNSTILE_SECRET), 'the secret is never drawn whole');
    assertContains('value="' . TURNSTILE_SITE . '"', $tab, 'the site key is');
    assertContains(e(t('turnstile.always.trap')), $tab, 'and what is always on is said');

    // Saved again with the secret's field left empty, as the tab draws it: the secret is kept.
    $post(['turnstile_site_key' => TURNSTILE_SITE, 'turnstile_secret' => '']);
    assertEquals(false, Turnstile::stored($db)['on'], 'switched off');
    assertEquals(TURNSTILE_SECRET, Secret::open(Turnstile::stored($db)['secret'], FORM_KEY), 'the secret kept');
    assertEquals(['turnstile_on', 'turnstile_off'], array_column($db->all("SELECT action FROM activity WHERE kind = 'settings' ORDER BY id"), 'action'), 'each change in the log');
});

testBothDrivers('the widget is drawn on a page with a form only while Turnstile is on, its script once', function (string $driver) {
    $site = formSite($driver);
    $db = $site['db'];
    assertTrue(!str_contains(dispatch('/contact')->body, 'cf-turnstile'), 'off: no widget');

    Turnstile::save($db, ['on' => true, 'site_key' => TURNSTILE_SITE, 'secret' => TURNSTILE_SECRET], FORM_KEY);
    // A second form on the same page: still one script.
    $second = App\Modules\Forms\Form::create($db, 'en', 'Second');
    createPage($db, 'en', 'two', 'Two forms', true, [
        ['type' => 'form', 'content' => ['form' => $site['form']]],
        ['type' => 'form', 'content' => ['form' => $second]],
    ]);
    $body = dispatch('/two')->body;
    assertEquals(2, substr_count($body, 'data-sitekey="' . TURNSTILE_SITE . '"'), 'a widget in each form');
    assertEquals(1, substr_count($body, 'src="' . Turnstile::SCRIPT . '"'), 'Cloudflare\'s script once');
    assertContains('name="website"', $body, 'the honeypot stays');
});

testBothDrivers('with Turnstile on, a send Cloudflare refuses is not kept; one it passes is, and one it cannot judge is let through', function (string $driver) {
    $site = formSite($driver);
    $db = $site['db'];
    Turnstile::save($db, ['on' => true, 'site_key' => TURNSTILE_SITE, 'secret' => TURNSTILE_SECRET], FORM_KEY);
    $asked = [];

    $refused = turnstileSend($site, 'robot-token', ['success' => false, 'error-codes' => ['invalid-input-response']], $asked);
    assertEquals(422, $refused->status, 'refused');
    assertContains(e(site_t('site.form.turnstile', 'en')), $refused->body, 'told why, in the page\'s language');
    assertContains('value="Ana"', $refused->body, 'what was typed kept');
    assertEquals([], storedMessages($db), 'nothing kept');
    assertEquals([['url' => Turnstile::VERIFY, 'secret' => TURNSTILE_SECRET, 'response' => 'robot-token', 'remoteip' => '198.51.100.7']], $asked, 'Cloudflare asked with the secret, the token and the address');

    $asked = [];
    assertEquals(422, turnstileSend($site, '', ['success' => true], $asked)->status, 'no token at all: refused');
    assertEquals([], $asked, 'without asking Cloudflare');

    assertEquals(303, turnstileSend($site, 'person-token', ['success' => true], $asked)->status, 'a person: thanked');
    assertEquals(1, count(storedMessages($db)), 'and kept');

    // Cloudflare down, or the owner's secret wrong: the other checks still hold, and it is let through.
    assertEquals(303, turnstileSend($site, 'person-token', new RuntimeException('down'), $asked)->status, 'Cloudflare unreachable');
    assertEquals(303, turnstileSend($site, 'person-token', ['success' => false, 'error-codes' => ['invalid-input-secret']], $asked)->status, 'a secret Cloudflare does not know');
    assertEquals(3, count(storedMessages($db)), 'both kept');
});
