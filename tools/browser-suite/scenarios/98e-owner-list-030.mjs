/*
 * THE OWNER'S LIST FOR v0.3.0 (PLAN.md D-306), each through the admin a person uses:
 *   - Updates: "From a file" folded to its title, opened by it;
 *   - Languages: the languages Boxlet carries visitor words in listed first, marked included;
 *   - Page cache: the kept pages listed by address, one removed, the others kept;
 *   - Forms: Cloudflare Turnstile switched on with the test keys Cloudflare publishes, a visitor's
 *     form sent through it, and switched off again.
 *
 * ON THE COPY. It changes the copy and puts every change back in the same run: the VERSION file
 * it writes so the Updates screen draws its panels (a checkout has none), Turnstile switched off,
 * the message it sent deleted by its own words, the admin's theme as it was. The Turnstile part
 * needs Cloudflare: without an answer from it, that part is NOT CHECKABLE.
 */
import { existsSync, unlinkSync, writeFileSync } from 'node:fs';
import { COPY_BASE as BASE, COPY_ADMIN as ADMIN, SITE_DIR } from '../config.mjs';
import { login } from '../harness.mjs';

const PROBE = 'Turnstile scenario message, deleted by the same run.';
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

export default {
  name: 'owner-list-030',
  copy: true,

  async run({ page, browser, report }) {
    if (!await login(page, BASE, ADMIN.email, ADMIN.password)) {
      report.fail('owner-list-030: log in', `could not log in as ${ADMIN.email || '(no admin configured)'}`);
      return;
    }
    await page.setViewport({ width: 1280, height: 900, deviceScaleFactor: 1 });
    page.on('dialog', (dialog) => dialog.accept());

    // Updates: a VERSION file of its own, or the copy is a checkout and offers no update at all.
    const version = `${SITE_DIR}/VERSION`;
    const wroteVersion = !existsSync(version);
    try {
      if (wroteVersion) writeFileSync(version, 'v0.2.1');
      await page.goto(`${BASE}/admin/updates`, { waitUntil: 'networkidle2' });
      // checkVisibility(), not a height: Chrome lays a closed <details>' content out all the same.
      const closed = await page.$eval('details.panel-fold', (d) => !d.open && !document.getElementById('package').checkVisibility()).catch(() => null);
      await page.click('details.panel-fold > summary');
      const opened = await page.$eval('details.panel-fold', (d) => d.open && document.getElementById('package').checkVisibility()).catch(() => null);
      report.verdict('Updates: "From a file" is folded to its title, and the title opens it', closed === true && opened === true, `closed ${closed}, opened ${opened}`);
      await page.$eval('details.panel-fold', (d) => d.scrollIntoView({ block: 'center' }));
      await report.shot(page, '01-updates-file-open', { fullPage: false });
    } finally {
      if (wroteVersion && existsSync(version)) unlinkSync(version);
    }

    // Languages: the included ones first, each marked.
    await page.goto(`${BASE}/admin/settings/languages`, { waitUntil: 'networkidle2' });
    const groups = await page.$$eval('#language-code optgroup', (g) => g.map((x) => ({ label: x.label, marked: [...x.children].every((o) => o.textContent.includes('·')), count: x.children.length }))).catch(() => []);
    report.verdict('Languages: those Boxlet carries visitor words in come first, each marked, the rest after',
      groups.length === 2 && groups[0].marked && groups[0].count > 0 && !groups[1].marked && groups[1].count > 100, JSON.stringify(groups));

    // Page cache: three pages kept by a visitor's visits, one removed.
    const visitor = await browser.createBrowserContext();
    try {
      const v = await visitor.newPage();
      for (const path of ['/', '/about', '/journal']) await v.goto(`${BASE}${path}`, { waitUntil: 'networkidle2' });
      await page.goto(`${BASE}/admin/settings/maintenance`, { waitUntil: 'networkidle2' });
      const rows = () => page.$$eval('.cache-pages tbody tr td:first-child', (cells) => cells.map((c) => c.textContent.trim()));
      const before = await rows();
      const index = before.indexOf('/about');
      if (index >= 0) {
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2' }), page.click(`.cache-pages tbody tr:nth-child(${index + 1}) form button`)]);
      }
      const after = await rows();
      report.verdict('Page cache: the kept pages are listed by address, and one is removed without the others',
        ['/', '/about', '/journal'].every((p) => before.includes(p)) && !after.includes('/about') && after.includes('/') && after.includes('/journal'), `before ${JSON.stringify(before)}, after ${JSON.stringify(after)}`);
      await page.$eval('#cache', (panel) => panel.scrollIntoView({ block: 'start' }));
      await report.shot(page, '02-cache-list', { fullPage: false });

      // Forms: Turnstile on with Cloudflare's always-passing test keys; a visitor sends a form.
      await page.goto(`${BASE}/admin/settings/forms`, { waitUntil: 'networkidle2' });
      // Emptied first: a key saved before is in its field, and typing would add to it.
      for (const field of ['#turnstile_site_key', '#turnstile_secret']) {
        await page.$eval(field, (input) => { input.value = ''; });
      }
      await page.type('#turnstile_site_key', '1x00000000000000000000AA');
      await page.type('#turnstile_secret', '1x0000000000000000000000000000000AA');
      await page.$eval('input[name=turnstile_on]', (c) => { c.checked = true; });
      await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2' }), page.click('#turnstile form button[type=submit]')]);
      const saved = await page.$eval('input[name=turnstile_on]', (c) => c.checked).catch(() => false);
      report.verdict('Forms: Turnstile is switched on with both keys', saved, saved ? 'on' : 'not saved');
      try {
        // A window of a size, and the form in view: as the probe that got its token had it.
        await v.setViewport({ width: 1100, height: 900, deviceScaleFactor: 1 });
        await v.goto(`${BASE}/visit`, { waitUntil: 'networkidle2' });
        await v.evaluate(() => document.querySelector('.site-form').scrollIntoView({ block: 'center' }));
        let token = '';
        for (let i = 0; i < 30 && token === ''; i++) {
          await sleep(1000);
          token = await v.evaluate(() => document.querySelector('[name="cf-turnstile-response"]')?.value || '');
        }
        if (token === '') {
          report.skip('Forms: a send checked by Cloudflare Turnstile', 'Cloudflare\'s widget gave no token in 30 s: no answer from Cloudflare here');
        } else {
          await v.type('[name="f[name]"]', 'Scenario');
          await v.type('[name="f[email]"]', 'scenario@example.test');
          await v.type('[name="f[message]"]', PROBE);
          await sleep(3500);
          await Promise.all([v.waitForNavigation({ waitUntil: 'networkidle2' }), v.click('.site-form button[type=submit]')]);
          const thanked = await v.evaluate(() => (document.querySelector('.form-block-sent')?.textContent || '').trim());
          report.verdict('Forms: with Turnstile on, a person\'s send passes Cloudflare and is thanked', thanked !== '', `answer "${thanked}"`);
          // The message this run sent, found by its own words, deleted through Messages.
          await page.goto(`${BASE}/admin/forms/1/messages`, { waitUntil: 'networkidle2' });
          const links = await page.$$eval('a[href*="/admin/forms/1/messages/"]', (a) => a.map((x) => x.getAttribute('href')).filter((h) => /messages\/\d+$/.test(h)));
          for (const link of links.slice(0, 3)) {
            await page.goto(`${BASE}${link}`, { waitUntil: 'networkidle2' });
            if (await page.evaluate((words) => document.body.innerText.includes(words), PROBE)) {
              await page.$eval('form[action$="/delete"] button', (b) => b.removeAttribute('data-confirm'));
              await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2' }), page.click('form[action$="/delete"] button')]);
              break;
            }
          }
        }
      } finally {
        await page.goto(`${BASE}/admin/settings/forms`, { waitUntil: 'networkidle2' });
        await page.$eval('input[name=turnstile_on]', (c) => { c.checked = false; });
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2' }), page.click('#turnstile form button[type=submit]')]);
      }
      const widget = await (await fetch(`${BASE}/visit`)).text();
      report.verdict('the scenario\'s Turnstile is off again', !widget.includes('cf-turnstile'), widget.includes('cf-turnstile') ? 'still drawn' : 'gone');
    } finally {
      await visitor.close();
    }
  },
};
