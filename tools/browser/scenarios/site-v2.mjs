// The public pages: the top menu (phone: the full-screen index), How it works
// with its side switch, Download, how one page changes into the next, About, and
// sending the Contact form. Run at mobile and desktop. Changes data (one contact message): reseed after.
export default async function ({ as, go, shot, step, expect }) {
    const page = await as('guest');
    const phone = (page.viewportSize()?.width ?? 1280) < 1024;
    const menu = (name) => (phone ? page.getByRole('dialog', { name: 'Menu' }) : page.getByRole('navigation', { name: 'Main' }).first()).getByRole('link', { name: new RegExp(name) });
    const open = async (name) => {
        if (phone) {
            await page.getByRole('button', { name: 'Menu', exact: true }).click();
            await page.getByRole('dialog', { name: 'Menu' }).waitFor();
        }
        await menu(name).click();
    };

    step('landing with the top menu');
    await go(page, '/');
    await shot(page, 'site-1-home');

    step('the ribbon is decoration: no player controls, and on an iPhone no player at all');
    const ribbon = await page.locator('.ch-marquee-video').first().evaluate((el) => [el.tagName, el.controls, getComputedStyle(el).pointerEvents]);
    expect(ribbon.join() === 'VIDEO,false,none', `the clip has no controls (${ribbon.join()})`);
    const iphone = await page.context().newPage();
    await iphone.addInitScript(() => {
        Object.defineProperty(navigator, 'vendor', { value: 'Apple Computer, Inc.' });
        Object.defineProperty(navigator, 'maxTouchPoints', { value: 5 });
    });
    await iphone.goto(new URL('/', page.url()).href);
    await iphone.locator('.ch-marquee').first().waitFor();
    expect((await iphone.locator('video').count()) === 0 && (await iphone.locator('img.ch-marquee-video').count()) === 1, 'an iPhone plays the clip as a picture');
    await iphone.close();

    if (phone) {
        step('the phone menu');
        await page.getByRole('button', { name: 'Menu', exact: true }).click();
        await page.getByRole('dialog', { name: 'Menu' }).waitFor();
        await page.waitForTimeout(300);
        await shot(page, 'site-2-menu');
        await page.keyboard.press('Escape');
        await page.getByRole('dialog', { name: 'Menu' }).waitFor({ state: 'detached' });
    }

    step('how it works');
    await open('How it works');
    await page.getByRole('heading', { name: 'From invitation to the door.', level: 1 }).waitFor();
    expect(new URL(page.url()).pathname === '/how-it-works', 'the menu goes to /how-it-works');
    // A desktop has arrows, a phone swipes.
    const turn = async (way) => {
        if (!phone) return page.getByRole('button', { name: way > 0 ? 'Next slide' : 'Previous slide' }).click();
        await page.locator('[aria-roledescription=carousel]').evaluate((el, d) => {
            const at = (x) => [new Touch({ identifier: 1, target: el, clientX: x, clientY: 300 })];
            el.dispatchEvent(new TouchEvent('touchstart', { bubbles: true, touches: at(200), changedTouches: at(200) }));
            el.dispatchEvent(new TouchEvent('touchend', { bubbles: true, touches: [], changedTouches: at(200 - d * 90) }));
        }, way);
    };
    const tall1 = await page.locator('[aria-roledescription=carousel]').evaluate((el) => el.getBoundingClientRect().height);
    await turn(1);
    await page.getByRole('heading', { name: 'Brands worth knowing.', level: 1 }).waitFor();
    const tall2 = await page.locator('[aria-roledescription=carousel]').evaluate((el) => el.getBoundingClientRect().height);
    expect(tall1 === tall2, `every slide has the same height (${tall1} and ${tall2})`);
    await page.waitForTimeout(800);
    const clash = await page.evaluate(() => {
        const box = (e) => e.getBoundingClientRect();
        const hero = [...document.querySelectorAll('[aria-roledescription=carousel]')][0];
        const words = [...hero.querySelectorAll('h1, p')].filter((e) => getComputedStyle(e).visibility === 'visible').map(box);
        return [...hero.querySelectorAll('button')].map(box).filter((a) => a.width).some((a) => words.some((w) => a.left < w.right && a.right > w.left && a.top < w.bottom && a.bottom > w.top));
    });
    expect(!clash, 'the slider\'s buttons keep clear of the words');
    await shot(page, 'site-3-slider');
    await turn(-1);
    await page.getByRole('heading', { name: 'From invitation to the door.', level: 1 }).waitFor();
    await page.getByRole('radio', { name: 'Brands', exact: true }).first().click();
    await page.getByText('Publish an invitation').waitFor();
    const faq = page.getByRole('button', { name: 'Who can join?' });
    const answer = page.locator(`[id="${await faq.getAttribute('aria-controls')}"]`);
    const tall = () => answer.evaluate((el) => Math.round(el.getBoundingClientRect().height));
    expect((await tall()) === 0, 'answers start folded');
    await faq.click();
    await page.waitForTimeout(150);
    const part = await tall();
    await page.waitForTimeout(700);
    expect(part > 0 && part < (await tall()), `the answer unfolds (${part}px on the way to ${await tall()}px)`);
    await page.getByRole('button', { name: 'Do creators pay anything?' }).click();
    await page.waitForTimeout(700);
    expect((await tall()) === 0, 'opening another question folds the first');
    if (!phone) {
        step('pointing at a step softens the others');
        const rows = page.locator('.ch-focus-row');
        await rows.nth(1).hover();
        await page.waitForTimeout(600);
        const look = (i) => rows.nth(i).evaluate((el) => getComputedStyle(el).filter + getComputedStyle(el).opacity);
        expect((await look(1)) === 'none1' && (await look(0)).startsWith('blur'), `${await look(1)} / ${await look(0)}`);
        await shot(page, 'site-3-path');
    }
    await shot(page, 'site-3-how', { full: true });

    step('download: a low photo, then the three ways to use the app');
    await open('Download');
    await page.getByRole('heading', { name: 'Take the club with you.', level: 1 }).waitFor();
    expect(new URL(page.url()).pathname === '/download', 'the menu goes to /download');
    const hero = await page.evaluate(() => document.querySelector('h1').closest('.isolate').getBoundingClientRect().height / innerHeight);
    expect(hero < 0.7, `the photo leaves room for what follows (${Math.round(hero * 100)}% of the screen)`);
    const ways = (await page.locator('main h3').allTextContents()).join(', ');
    // The plans stand below them.
    expect(ways.startsWith('iPhone, Android, Web version'), ways);
    await shot(page, 'site-8-download', { full: true });
    for (const [store, device] of [['App Store', 'iPhone'], ['Google Play', 'Android']]) {
        await page.getByRole('button', { name: new RegExp(store) }).click();
        await page.getByText(`The ${device} app is coming soon.`).first().waitFor();
    }
    await page.getByRole('button', { name: /Web version/ }).click();
    await page.getByRole('heading', { name: 'Welcome' }).waitFor();
    expect(new URL(page.url()).pathname === '/login', 'the web version starts at the login');
    await page.goBack();
    await page.getByRole('heading', { name: 'Take the club with you.', level: 1 }).waitFor();

    step('pages dissolve, open at their top, and Back keeps the place');
    await page.waitForTimeout(700);
    await page.evaluate(() => {
        const start = document.startViewTransition.bind(document);
        window.fades = 0;
        document.startViewTransition = (draw) => { window.fades++; return start(draw); };
        window.scrollTo(0, 420);
    });
    const at = () => page.evaluate(() => Math.round(window.scrollY));
    const left = await at();
    await page.locator('footer').getByRole('link', { name: 'About us' }).evaluate((el) => el.click());
    await page.getByRole('heading', { name: 'A club, not a coupon book.', level: 1 }).waitFor();
    expect((await at()) === 0, `the next page opens at its top (${await at()})`);
    await page.waitForTimeout(700);
    await page.goBack();
    await page.getByRole('heading', { name: 'Take the club with you.', level: 1 }).waitFor();
    await page.waitForTimeout(300);
    expect(left > 0 && Math.abs((await at()) - left) < 2, `Back keeps the place (${left} and ${await at()})`);
    expect((await page.evaluate(() => window.fades)) === 2, `both changes dissolved (${await page.evaluate(() => window.fades)})`);

    step('a member who opens the site goes back to the app');
    const member = await as('influencer');
    await go(member, '/download');
    await member.getByRole('button', { name: /Web version/ }).click();
    await member.getByRole('heading', { name: /Mia/ }).first().waitFor();
    expect(new URL(member.url()).pathname === '/', 'the web version opens the app');

    step('about');
    await open('About us');
    await page.getByRole('heading', { name: 'A club, not a coupon book.', level: 1 }).waitFor();
    await shot(page, 'site-4-about', { full: true });

    step('contact: send a message');
    await open('Contact');
    await page.getByRole('heading', { name: 'Talk to us.', level: 1 }).waitFor();
    await page.getByRole('radio', { name: 'A brand' }).or(page.getByRole('tab', { name: 'A brand' })).or(page.getByRole('button', { name: 'A brand', exact: true })).first().click();
    await page.getByLabel('Your name').fill('Ana Silva');
    await page.getByLabel('Email').fill('ana@example.com');
    await page.getByLabel(/Business or publication/).fill('Casa Ana');
    await page.getByLabel(/Message/).fill('We run a rooftop bar in Lisbon and would love to host creators.');
    await shot(page, 'site-5-contact', { full: true });
    await page.getByRole('button', { name: 'Send message' }).click();
    await page.getByRole('heading', { name: 'Message sent' }).waitFor();
    await shot(page, 'site-6-sent');

    step('the admin sees it');
    const admin = await as('admin');
    await go(admin, '/admin/inbox');
    await admin.getByText('Ana Silva').first().waitFor();
    await shot(admin, 'site-7-admin');
}
