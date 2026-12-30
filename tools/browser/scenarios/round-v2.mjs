// This round: Discover tags (Ineligible, greyscale), All/Eligible filter,
// swipeable invitation photos on cards and in the drawer, desktop Discover one
// screen tall, the full-width thread bar without page scroll, booking ->
// Conversation -> Back to where you came from, the profile hero, and the
// brand's gallery editor.
export default async function ({ as, shot, step, expect }) {
    const mia = await as('influencer');
    const width = mia.viewportSize().width;
    const fits = () => mia.evaluate(() => document.documentElement.scrollHeight <= window.innerHeight + 1);

    step('Discover: For you first (the default), then All, ineligible cards are grey with a quiet tag');
    await mia.goto('/discover');
    await mia.getByRole('heading', { name: 'Discover' }).waitFor();
    const radios = await mia.getByRole('group', { name: 'Show' }).getByRole('button').allTextContents();
    expect(radios.join('|').toLowerCase() === 'for you|all|saved', `Show options: ${radios.join(', ')}`);
    await mia.getByRole('button', { name: 'All', exact: true }).click();
    await mia.waitForTimeout(400);
    expect((await mia.getByText('Eligible', { exact: true }).filter({ visible: true }).count()) === 0, 'no Eligible pill on cards');
    const greys = await mia.evaluate(() => [...document.querySelectorAll('img')].filter((i) => getComputedStyle(i).filter.includes('grayscale')).length);
    const ineligible = await mia.getByText('Ineligible', { exact: true }).count();
    expect(ineligible === 0 || greys > 0, `ineligible cards greyscale (${ineligible} tags, ${greys} grey photos)`);
    if (width >= 1024) {
        expect(await fits(), 'desktop Discover is one screen tall');
    }
    await shot(mia, 'round-1-discover-all');

    step('a card shows its other photos as small previews: nothing to swipe on it (user decision 2026-12-30)');
    const card = mia.locator('.ch-card-photo').filter({ has: mia.getByText('Tasting menu for two') }).first();
    await card.waitFor();
    if (width < 768) expect((await card.locator('img').filter({ visible: true }).count()) === 4, 'the cover and three previews');
    expect((await card.locator('[aria-roledescription=carousel]').count()) === 0, 'nothing to swipe');
    await card.scrollIntoViewIfNeeded();
    await shot(mia, 'round-2-card');

    step('opened, they can all be swiped');
    await mia.locator('button').filter({ hasText: 'Tasting menu for two' }).first().click();
    const drawer = mia.getByRole('dialog');
    await drawer.waitFor();
    await drawer.locator('[aria-roledescription=carousel]').waitFor();
    expect((await drawer.locator('[aria-roledescription=carousel] > div').first().locator('img').count()) === 4, 'four photos in the drawer');
    await mia.waitForTimeout(400);
    await shot(mia, 'round-3-drawer-gallery');
    await mia.keyboard.press('Escape');

    step('thread: full-width bar, no page scroll from tablets up');
    await mia.getByRole('link', { name: 'Inbox' }).filter({ visible: true }).first().click();
    await mia.getByRole('heading', { name: 'Inbox', level: 1 }).waitFor();
    await mia.getByText('Sunday Brunch Club').first().click();
    await mia.getByLabel('Write a message').waitFor();
    await mia.waitForTimeout(300);
    const bar = await mia.locator('header:has(> .ch-header-glass)').first().evaluate((el) => [Math.round(el.getBoundingClientRect().width), Math.round(el.parentElement.getBoundingClientRect().width)]);
    expect(bar[0] === bar[1], `bar spans the page (${bar[0]} of ${bar[1]})`);
    if (width >= 768) expect(await fits(), 'thread is one screen tall');
    await shot(mia, 'round-4-thread');
    const threadUrl = mia.url();

    step('booking has Conversation; Back returns to the thread');
    await mia.getByRole('button', { name: 'Open booking' }).filter({ visible: true }).first().click();
    await mia.getByRole('button', { name: /^Conversation/ }).waitFor();
    await shot(mia, 'round-5-booking');
    await mia.getByRole('button', { name: 'Back' }).first().click();
    await mia.getByLabel('Write a message').waitFor();
    expect(mia.url() === threadUrl, `Back went to ${mia.url()}`);
    await mia.getByRole('button', { name: 'Open booking' }).filter({ visible: true }).first().click();
    await mia.getByRole('button', { name: /^Conversation/ }).click();
    await mia.getByLabel('Write a message').waitFor();

    step('profile: name and niches beside the photo on a blurred backdrop');
    await mia.goto('/harbour-kitchen');
    await mia.getByRole('heading', { name: 'Harbour Kitchen', level: 1 }).waitFor();
    await mia.waitForTimeout(400);
    await shot(mia, 'round-6-brand-profile');
    // Give Mia a photo (one of the sandbox covers) so the blurred backdrop shows.
    const uploaded = await mia.evaluate(async () => {
        const inv = await fetch('/api/v1/invitations', { headers: { Accept: 'application/json' } }).then((r) => r.json());
        const blob = await fetch(inv.data[0].cover_url).then((r) => r.blob());
        await fetch('/sanctum/csrf-cookie');
        const fd = new FormData();
        fd.append('photo', new File([blob], 'me.webp', { type: blob.type }));
        const xsrf = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]);
        return (await fetch('/api/v1/account/photo', { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf } })).status;
    });
    expect(uploaded === 200, `photo uploaded (${uploaded})`);
    const me = await mia.evaluate(() => fetch('/api/v1/me', { headers: { Accept: 'application/json' } }).then((r) => r.json()));
    await mia.goto('/' + me.username);
    await mia.getByRole('heading', { level: 1 }).first().waitFor();
    const side = await mia.evaluate(() => {
        const h1 = document.querySelector('header h1');
        const h = h1.getBoundingClientRect();
        const img = [...h1.closest('.relative').querySelectorAll('.shadow-lg')].find((b) => b.offsetWidth)?.getBoundingClientRect() ?? { right: Infinity, bottom: 0 };
        return h.left > img.right && h.top < img.bottom;
    });
    // On phones the photo fills the top, with the name on it (user decision 2026-12-26).
    if (mia.viewportSize().width >= 768) expect(side, 'name sits to the right of the photo');
    await mia.waitForTimeout(400);
    await shot(mia, 'round-7-own-profile');

    step('brand: the gallery editor on the invitation page and in the builder');
    const brand = await as('brand');
    await brand.goto('/invitations');
    await brand.locator('button').filter({ hasText: 'Tasting menu for two' }).first().click();
    await brand.getByRole('button', { name: 'Edit', exact: true }).first().click();
    await brand.getByRole('button', { name: /Remove this photo/ }).first().waitFor();
    expect((await brand.getByRole('button', { name: /^Photo \d$/ }).count()) === 4, 'four photos listed');
    const chosen = brand.getByRole('button', { name: 'Photo 3', exact: true });
    const third = await chosen.locator('img').getAttribute('src');
    await chosen.click();
    await brand.getByRole('button', { name: 'Make this the cover' }).click();
    await brand.waitForFunction((src) => document.querySelector('button[aria-label="Photo 1"] img')?.getAttribute('src') === src, third);
    await brand.waitForTimeout(400);
    await shot(brand, 'round-8-house-gallery');
    await brand.goto('/invitations/new');
    await brand.getByText('Add a cover photo').waitFor();
    await shot(brand, 'round-9-builder');

    step('brand: Scan is in the menu, on phones on Home; the menu\'s own closes it again');
    await brand.goto('/');
    await brand.getByRole('heading', { name: 'Harbour Kitchen' }).waitFor();
    const scan = brand.getByRole('button', { name: 'Scan', exact: true }).filter({ visible: true }).first();
    await scan.click();
    await brand.getByRole('heading', { name: 'Scan a card' }).waitFor();
    await shot(brand, 'round-10-scan');
    if (brand.viewportSize().width < 768) return;
    expect(await scan.isVisible(), 'Scan button still shown on /scan');
    await scan.click();
    await brand.getByRole('heading', { name: 'Harbour Kitchen' }).waitFor();
    expect(!brand.url().endsWith('/scan'), `scanner closed (${brand.url()})`);
}
