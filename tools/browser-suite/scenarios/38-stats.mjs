/*
 * Visit statistics (PLAN.md D-051): a visitor's view reaching the Statistics screen, the
 * screen and the dashboard card on a desktop and a phone, and the panel in Settings.
 *
 * It writes one thing, the way a visitor would: one view of the home page, from a browser
 * no one else uses, so it is a new visitor. That adds one to today's counts, which is what
 * the check reads. The country database is downloaded only when the site has none, as the
 * owner would with the button. Nothing is saved in Settings and "Delete all statistics" is
 * never pressed — the counts on the development site are real views, and removing them is
 * the owner's choice.
 */
import { BASE, ADMIN } from '../config.mjs';
import { login } from '../harness.mjs';

export default {
  name: 'stats',

  async run({ page, report, browser }) {
    if (!await login(page, BASE, ADMIN.email, ADMIN.password)) {
      report.fail('stats: log in', `could not log in as ${ADMIN.email || '(no admin configured)'}`);
      return;
    }

    // The country database, fetched from DB-IP with the button when the site has none.
    await page.goto(`${BASE}/admin/statistics/settings`, { waitUntil: 'networkidle2' });
    const hadDatabase = await page.$eval('#statistics', (el) => /Location database in use/.test(el.textContent));
    if (!hadDatabase) {
      // Fetched in place since D-237: no page load, the sentence above the buttons changes.
      await page.click('form[action$="/statistics/countries"] button');
      await page.waitForFunction(() => /Location database in use/.test(document.querySelector('[data-geo-in-use]').textContent)
        || !!document.querySelector('[data-geo-notice].notice-error:not([hidden])'), { timeout: 180000 }).catch(() => {});
    }
    // The date as the admin writes dates since D-306 (1 Dec 2026), so no one format is assumed.
    const geo = await page.$eval('#statistics', (el) => el.textContent.replace(/\s+/g, ' ').match(/Location database in use, from [^.]+\./)?.[0] ?? '');
    const said = await page.$$eval('.notice', (els) => els.map((e) => e.textContent.trim()).join(' | '));
    report.verdict(hadDatabase ? 'the country database is in use' : 'the download button puts the country database in use', geo !== '', `${geo} ${said}`);

    // Today's visitors, as the screen shows them, before and after one visitor's view.
    const todayVisitors = async () => {
      await page.goto(`${BASE}/admin/statistics?period=today`, { waitUntil: 'networkidle2' });
      return page.$eval('.stats-figure .metric-value', (el) => Number(el.textContent.replace(/[^0-9]/g, '')));
    };
    const before = await todayVisitors();
    const visitor = await browser.createBrowserContext();
    const tab = await visitor.newPage();
    // A real browser's User-Agent (a headless one is a program and not counted), made
    // unique so the view is a new visitor's.
    await tab.setUserAgent(`Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0 suite-${Date.now()}`);
    const visit = await tab.goto(`${BASE}/`, { waitUntil: 'networkidle2' });
    const cookies = await tab.cookies();
    await visitor.close();
    report.verdict('a visitor gets the page and no cookie', visit.status() === 200 && cookies.length === 0,
      `status ${visit.status()}, cookies ${JSON.stringify(cookies.map((c) => c.name))}`);
    const after = await todayVisitors();
    report.verdict('one visitor\'s view adds one visitor to today', after === before + 1, `before ${before}, after ${after}`);
    const own = await todayVisitors();
    report.verdict('the admin looking at the screen is not counted', own === after, `after ${after}, then ${own}`);

    // The world map and narrowing by clicking (O-20).
    await page.goto(`${BASE}/admin/statistics?period=30d`, { waitUntil: 'networkidle2' });
    const map = await page.$$eval('.stats-map a path', (paths) => paths.map((p) => p.getAttribute('class')));
    const shaded = await page.$('.stats-map a');
    report.verdict('the map shades the countries visitors came from', map.length > 0 && map.every((c) => /^map-step-[1-5]$/.test(c)),
      JSON.stringify(map.slice(0, 6)));
    if (shaded) {
      const country = await page.$eval('.stats-map a', (a) => a.getAttribute('href'));
      await page.goto(`${BASE}${country}`, { waitUntil: 'networkidle2' });
      const chips = await page.$$eval('.stats-chip', (els) => els.map((e) => e.textContent.replace(/\s+/g, ' ').trim()));
      report.verdict('clicking a country narrows the screen to it, and says so', chips.length === 1 && /Country/i.test(chips[0]),
        `${country} → ${JSON.stringify(chips)}`);
      await report.shot(page, '06-map-narrowed', { fullPage: false });
    }

    await page.goto(`${BASE}/admin/statistics?period=30d`, { waitUntil: 'networkidle2' });
    const credit = await page.$eval('body', (el) => el.textContent.includes('IP geolocation by DB-IP'));
    report.verdict('the screen credits DB-IP', credit, `credit ${credit}`);

    // The period, the range and the days it covers are one control row: side by side where
    // there is room, in rows of their own where there is not. Measured by their tops, which
    // is the only thing "one line" means.
    // One line means: the row is no taller than its tallest part. Tops cannot say it —
    // the parts are centred on the line, so three different heights give three tops.
    const rowShape = () => page.evaluate(() => {
      const row = document.querySelector('.stats-controls');
      const parts = [...row.children].map((p) => Math.round(p.getBoundingClientRect().height));
      return { row: Math.round(row.getBoundingClientRect().height), parts };
    });
    await page.setViewport({ width: 1400, height: 1000, deviceScaleFactor: 1 });
    await page.goto(`${BASE}/admin/statistics?period=30d`, { waitUntil: 'networkidle2' });
    const wide = await rowShape();
    report.verdict('on a wide screen the period, the range and the days share one line',
      wide.parts.length === 3 && wide.row <= Math.max(...wide.parts) + 2, JSON.stringify(wide));

    await page.setViewport({ width: 700, height: 900, deviceScaleFactor: 1 });
    await page.goto(`${BASE}/admin/statistics?period=30d`, { waitUntil: 'networkidle2' });
    const narrow = await rowShape();
    report.verdict('on a narrow one they wrap into rows instead of scrolling sideways',
      narrow.row > Math.max(...narrow.parts) + 2, JSON.stringify(narrow));
    await report.shot(page, '07-controls-narrow', { fullPage: false });

    for (const [name, viewport] of [['03-screen-desktop', { width: 1400, height: 1000 }], ['04-screen-phone', { width: 390, height: 844 }]]) {
      await page.setViewport({ ...viewport, deviceScaleFactor: 2 });
      await page.goto(`${BASE}/admin/statistics?period=30d`, { waitUntil: 'networkidle2' });
      await report.shot(page, name);
      const sideways = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
      report.verdict(`${name}: the screen does not push the page sideways`, !sideways, `scrollWidth > width: ${sideways}`);
    }
    await page.setViewport({ width: 1400, height: 1000, deviceScaleFactor: 2 });
    await page.goto(`${BASE}/admin`, { waitUntil: 'networkidle2' });
    // The Overview's visitors tile, which leads to the screen (D-052).
    const card = await page.$('.metric[href*="/admin/statistics"]');
    await report.shot(page, '05-dashboard', { fullPage: false });
    report.verdict('the Overview shows visitors, and the rail a Statistics link',
      card !== null && await page.$('.rail-nav a[href$="/admin/statistics"]') !== null, `visitors tile ${card !== null}`);

    for (const [name, viewport] of [['01-desktop', { width: 1400, height: 1000 }], ['02-phone', { width: 390, height: 844 }]]) {
      await page.setViewport({ ...viewport, deviceScaleFactor: 2 });
      await page.goto(`${BASE}/admin/statistics/settings`, { waitUntil: 'networkidle2' });
      const panel = await page.$eval('#statistics', (el) => ({
        text: el.textContent.replace(/\s+/g, ' ').trim(),
        boxes: [...el.querySelectorAll('input[type=checkbox]')].map((c) => c.name + '=' + c.checked),
        retention: el.querySelector('#stats_retention')?.value,
        erase: !!el.querySelector('button[data-confirm]'),
        // How much of where a visitor is, and the two databases (D-055). The big one is
        // never pressed here: it would fetch 57 MB on every run of the suite.
        levels: [...el.querySelectorAll('input[name="stats_location"]')].map((r) => r.value + (r.checked ? '*' : '')),
        cityButton: [...el.querySelectorAll('form')].some((f) => /statistics\/cities$/.test(f.getAttribute('action') || '')),
      }));
      await page.$eval('#statistics', (el) => el.scrollIntoView({ block: 'start' }));
      await report.shot(page, name, { fullPage: false });
      if (name === '01-desktop') {
        // By name, not by how many: a switch added later is not a failure, a missing one is.
      const wanted = ['stats_enabled', 'stats_dnt', 'stats_group', 'stats_missing'];
      const named = wanted.every((name) => panel.boxes.some((box) => box.startsWith(name + '=')));
      report.verdict('the panel says statistics are on, with its switches, the retention and the delete button',
          /Statistics are on\./.test(panel.text) && named && panel.retention !== undefined && panel.erase,
          JSON.stringify(panel));
      report.verdict('the panel offers the three location levels and the city database',
          panel.levels.length === 3 && panel.levels.some((l) => l.endsWith('*')) && panel.cityButton,
          JSON.stringify({ levels: panel.levels, cityButton: panel.cityButton }));
      } else {
        const sideways = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
        report.verdict('on a phone the panel does not push the page sideways', !sideways, `scrollWidth > width: ${sideways}`);
      }
    }
    await page.setViewport({ width: 1400, height: 1000, deviceScaleFactor: 2 });

    // The suggested privacy text, opened in Croatian.
    await page.goto(`${BASE}/admin/statistics/settings`, { waitUntil: 'networkidle2' });
    await page.$eval('details.stats-privacy:has(textarea[lang="hr"])', (el) => { el.open = true; el.scrollIntoView({ block: 'center' }); });
    await report.shot(page, '06-privacy-hr', { fullPage: false });
    const text = await page.$eval('textarea[lang="hr"]', (el) => el.value);
    report.verdict('the Croatian privacy text names this site\'s retention and its country database',
      /nakon 24 mjeseca/.test(text) && /DB-IP/.test(text), text.slice(0, 120));
  },
};
