// The top of a profile (user decision 2026-12-26): the big photo with the name on it on phones, one compact
// row on tablets and desktop; a small photo or none; what a tap on it does; the small title takes over in time.
// Changes data: reseed after (bin/browse seed).
export default async function ({ as, shot, step, expect }) {
    const photo = 'public/gfx/images/site/face-4.webp';
    const wide = (p) => p.viewportSize().width >= 768;
    const heading = (p, name) => p.getByRole('heading', { name, exact: true, level: 1 }).filter({ visible: true });
    const fits = async (p, what) => expect(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${what}: nothing is wider than the screen`);

    step('a creator without a photo: the initials, the name below');
    const mia = await as('influencer');
    await mia.goto('/mia-travels');
    await heading(mia, 'Mia Travels').waitFor();
    expect(await mia.getByText('(Mia Fernandes)').isVisible(), 'their own name below');

    step('another main photo');
    await mia.goto('/me/account');
    const [chooser] = await Promise.all([mia.waitForEvent('filechooser'), mia.getByRole('button', { name: 'Change photo' }).click()]);
    await chooser.setFiles(photo);
    await mia.getByRole('dialog').getByRole('button', { name: 'Use this photo' }).click();
    await mia.getByRole('dialog').waitFor({ state: 'detached' });
    await mia.goto('/mia-travels');
    await heading(mia, 'Mia Travels').waitFor();
    await mia.waitForTimeout(900);
    const cover = mia.locator('.ch-cover img').first();
    expect((await cover.isVisible()) === !wide(mia), 'the big photo is there on phones only');
    const size = await cover.evaluate((i) => i.naturalWidth);
    expect(size > 500, `it is the larger file (${size})`);
    await shot(mia, 'pr-2-own');

    step('a brand looks at it');
    const brand = await as('brand');
    await brand.goto('/mia-travels');
    await heading(brand, 'Mia Travels').waitFor();
    await brand.waitForTimeout(600);
    for (const word of ['Collaborations', 'Replies']) expect(await brand.getByText(word, { exact: true }).filter({ visible: true }).count() > 0, `${word} stands there`);
    await fits(brand, 'a creator');
    await shot(brand, 'pr-3-creator');
    step('Share: first in the three dots, also on one\'s own');
    const order = (p) => p.locator('.ch-top-row button').filter({ visible: true }).evaluateAll((all) => all.map((b) => b.getAttribute('aria-label') ?? b.textContent.trim()));
    const theirs = await order(brand);
    expect(!theirs.includes('Share profile') && theirs.at(-1) === 'More', `theirs: ${theirs}`);
    const own = await order(mia);
    expect(own.at(-2) === 'Edit' && own.at(-1) === 'More', `own: ${own}`);
    await brand.context().grantPermissions(['clipboard-read', 'clipboard-write']);
    // Phones open their own sheet, which a test cannot see: it says what it was given.
    await brand.evaluate(() => { navigator.share = async (d) => { window.given = d; }; });
    await brand.getByRole('button', { name: 'More', exact: true }).click();
    await brand.getByRole('dialog').waitFor();
    await brand.waitForTimeout(400);
    await shot(brand, 'pr-3-more');
    expect((await brand.getByRole('dialog').getByRole('button').filter({ hasText: /\w/ }).first().innerText()).trim() === 'Share profile', 'Share comes first');
    await brand.getByRole('button', { name: 'Share profile' }).click();
    const link = await brand.evaluate(async () => window.given?.url ?? await navigator.clipboard.readText());
    expect(new URL(link).pathname === '/mia-travels', `the link (${link})`);
    step('beside the menu a long name keeps clear of the buttons, and the photo begins and ends where the words do');
    const was = brand.viewportSize();
    for (const width of [768, 1024, 1280, 1440]) {
      await brand.setViewportSize({ width, height: 800 });
      await brand.waitForTimeout(300);
      const at = await brand.evaluate(() => {
        const h1 = document.querySelector('h1[data-page-title]');
        const before = h1.textContent;
        h1.textContent = 'Alexandra Wellington';
        const range = document.createRange(); range.selectNodeContents(h1);
        const name = range.getBoundingClientRect();
        const bar = [...document.querySelectorAll('.ch-top-row button')].filter((b) => b.offsetWidth).map((b) => b.getBoundingClientRect());
        h1.textContent = before;
        const photo = [...h1.closest('.relative').querySelectorAll('.shadow-lg')].find((b) => b.offsetWidth).getBoundingClientRect();
        const facts = document.querySelector('.ch-profile-rest > ul').getBoundingClientRect();
        return { hit: bar.some((b) => b.left < name.right && b.right > name.left && b.bottom > name.top + 4), top: Math.round(photo.top - h1.parentElement.getBoundingClientRect().top), foot: Math.round(photo.bottom - (innerWidth < 1280 ? h1.parentElement.getBoundingClientRect().bottom : facts.bottom)), wide: document.documentElement.scrollWidth - innerWidth };
      });
      expect(!at.hit && Math.abs(at.top) <= 2 && Math.abs(at.foot) <= 2 && at.wide <= 0, `at ${width}: ${JSON.stringify(at)}`);
    }
    await brand.setViewportSize(was);
    await brand.waitForTimeout(300);
    const small = brand.locator('.ch-top-row p');
    expect((await small.evaluate((e) => getComputedStyle(e).opacity)) === '0', 'no small title while the name is on screen');
    await brand.evaluate(() => { document.body.style.minHeight = '250vh'; scrollTo(0, 500); });
    await brand.waitForTimeout(500);
    expect((await small.evaluate((e) => getComputedStyle(e).opacity)) === '1', 'the small title once it has gone');
    if (!wide(brand)) {
        const state = await brand.locator('.ch-cover').evaluate((e) => ({ top: Math.round(e.getBoundingClientRect().top), blur: getComputedStyle(e.querySelector('.ch-cover-photo')).filter, dim: getComputedStyle(e.querySelector('.ch-cover-dim')).opacity }));
        expect(state.top === 0, `the photo stays at the top of the screen (${state.top})`);
        expect(state.blur === 'blur(12px)', `and is blurred (${state.blur})`);
        expect(state.dim === '1', `until nothing of it is left (${state.dim})`);
    }
    await shot(brand, 'pr-4-scrolled');
    for (const y of [60, 130, 220, 300]) {
        await brand.evaluate((to) => scrollTo(0, to), y);
        await brand.waitForTimeout(300);
        const px = wide(brand) ? 0 : await brand.locator('.ch-cover-photo').evaluate((e) => parseFloat(getComputedStyle(e).filter.slice(5)));
        if (y <= 130) expect(px < (y === 60 ? 1 : 3), `the face is still a face at ${y} (${px}px)`);
        await shot(brand, `pr-4-at-${y}`);
    }
    await brand.evaluate(() => scrollTo(0, 0));
    await brand.waitForTimeout(400);
    await brand.getByRole('button', { name: /Mia Travels.s photo|^Photo 1$/ }).filter({ visible: true }).first().click();
    await brand.getByRole('dialog').getByRole('img').first().waitFor();
    await brand.keyboard.press('Escape');

    step('City Elite, and a brand');
    await brand.goto('/leo-eats');
    await heading(brand, 'Leo Eats').waitFor();
    await brand.waitForTimeout(400);
    await shot(brand, 'pr-5-elite');
    await mia.goto('/harbour-kitchen');
    await heading(mia, 'Harbour Kitchen').waitFor();
    await mia.waitForTimeout(400);
    await fits(mia, 'a brand');
    await shot(mia, 'pr-6-brand');

    step('five accounts stand on one line at every width');
    await mia.evaluate(async () => {
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        const socials = ['tiktok', 'instagram', 'x', 'youtube', 'facebook'].map((platform) => ({ platform, username: `mia.${platform}`.replace('.x', 'x') }));
        const r = await fetch('/api/v1/account/socials', { method: 'PUT', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify({ socials }) });
        if (!r.ok) throw new Error(await r.text());
    });
    await mia.waitForTimeout(1500);
    await mia.goto('/mia-travels');
    await heading(mia, 'Mia Travels').waitFor();
    const before = mia.viewportSize();
    for (const width of [320, 360, 390, 430, 600, 768, 900, 1024, 1280, 1440]) {
        await mia.setViewportSize({ width, height: 800 });
        await mia.waitForTimeout(200);
        const line = await mia.locator('.ch-accounts').evaluate((box) => {
            const items = [...box.querySelectorAll('li')].map((e) => e.getBoundingClientRect());
            return { count: items.length, rows: new Set(items.map((r) => Math.round(r.top))).size, over: Math.round(items.at(-1).right - box.getBoundingClientRect().right), size: parseFloat(getComputedStyle(box.firstElementChild).fontSize) };
        });
        expect(line.count === 5 && line.rows === 1 && line.over <= 0, `${width}: five on one line, inside the page (${JSON.stringify(line)})`);
        console.log(`accounts at ${width}: ${line.size.toFixed(1)}px, ${-line.over}px left`);
        if ([320, 390, 768, 1280].includes(width)) await shot(mia, `pr-10-accounts-${width}`);
    }
    await mia.setViewportSize(before);

    step('a guest, and the light theme');
    const guest = await as('guest');
    await guest.goto('/mia-travels');
    await heading(guest, 'Mia Travels').waitFor();
    await guest.waitForTimeout(500);
    await fits(guest, 'a guest');
    await shot(guest, 'pr-7-guest');
    await guest.evaluate(() => scrollTo(0, 260));
    await guest.waitForTimeout(400);
    await shot(guest, 'pr-7-guest-scrolled');
    await guest.evaluate(() => scrollTo(0, 0));
    await mia.evaluate(async () => {
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        await fetch('/api/v1/me/preferences', { method: 'PATCH', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify({ theme_mode: 'light' }) });
    });
    await mia.goto('/mia-travels');
    await heading(mia, 'Mia Travels').waitFor();
    await mia.waitForTimeout(700);
    await shot(mia, 'pr-8-light');
    await mia.evaluate(() => { document.body.style.minHeight = '250vh'; scrollTo(0, 260); });
    await mia.waitForTimeout(400);
    await shot(mia, 'pr-9-light-scrolled');
}
