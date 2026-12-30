// The requests that had been lost or undone (user's answers of 2026-12-25): the
// order of the buttons, the brand's note, what a brand sent apart from what it
// received, places by street, a country for the phone, older messages, Enter.
// Changes data: reseed afterwards.
export default async function ({ as, go, shot, step, expect }) {
    const brand = await as('brand');
    const mia = await as('influencer');
    const phone = brand.viewportSize().width < 768;
    const post = (page, path, body) => page.evaluate(async ([p, b]) => {
        await fetch('/sanctum/csrf-cookie');
        const xsrf = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]);
        const r = await fetch(`/api/v1${p}`, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf }, body: JSON.stringify(b) });
        return { status: r.status, body: await r.json().catch(() => null) };
    }, [path, body]);
    const get = (page, path) => page.evaluate(async (p) => (await fetch(`/api/v1${p}`, { headers: { Accept: 'application/json' } })).json(), path);

    step('Scan: no floating button on phones, but on Home and in two bars; always in the side menu');
    await go(brand, '/');
    const scans = (page) => page.getByRole('button', { name: 'Scan', exact: true }).filter({ visible: true });
    await brand.getByRole('region', { name: /waiting/ }).waitFor();
    // A tile on Home, beside the menu's own from tablets up.
    expect((await scans(brand).count()) === (brand.viewportSize().width < 768 ? 1 : 2), 'Home has its tile');
    for (const [path, wanted] of [['/requests', 1], ['/invitations', 1], ['/inbox', 0], ['/club', 0], ['/me/account', 0], ['/invitations/new', 0]]) {
        await go(brand, path);
        await brand.waitForTimeout(500);
        const found = await scans(brand).count();
        expect(phone ? found === wanted : found === 1, `${path}: ${found} Scan button(s)`);
    }

    step('a request: Accept, Decline, Start conversation, in this order');
    const asked = (await get(brand, '/collaborations?scope=requests')).data[0];
    await go(brand, `/requests/${asked.code}`);
    await brand.getByRole('button', { name: /^Write to / }).waitFor();
    const words = await brand.getByRole('button').allInnerTexts();
    const at = (w) => words.findIndex((x) => x.trim().toLowerCase() === w.toLowerCase());
    expect(at('Accept') >= 0 && at('Accept') < at('Decline') && at('Decline') < words.findIndex((x) => /^write to /i.test(x.trim())), `order: ${words.join(' | ')}`);
    await brand.getByText('A note from Leo Eats').waitFor();

    step('an invitation the brand sends: in Sent, and the creator reads its note');
    const invitations = (await get(brand, '/house/invitations?scope=live')).data;
    const offer = invitations.find((i) => i.title.startsWith('Tasting menu'));
    const slot = offer.slots.find((s) => new Date(s.starts_at) > new Date() && s.held < s.capacity);
    const invited = await post(brand, `/house/invitations/${offer.code}/invite`, { username: 'mia-travels', slot_id: slot.id, location_id: offer.locations[0].id, note: 'We would love to host you.\nBring a friend.' });
    expect(invited.status === 201, `invited (${invited.status} ${JSON.stringify(invited.body)?.slice(0, 160)})`);
    await go(brand, '/requests');
    await brand.getByRole('radio', { name: /^Requests/ }).click();
    // Once the page has slid there.
    await brand.waitForTimeout(1000);
    await brand.getByRole('button', { name: 'Sent', exact: true }).click();
    await brand.getByRole('button', { name: /Mia Travels/ }).first().waitFor();
    await shot(brand, 'restored-sent');
    await go(mia, `/bookings/${invited.body.code}`);
    await mia.getByText('A note from Harbour Kitchen').waitFor();
    await mia.getByText('We would love to host you.').waitFor();
    await shot(mia, 'restored-note');

    step('a phone number: the country, then the rest');
    await go(brand, '/me/account');
    await brand.getByLabel('Country code').selectOption('UA');
    await brand.getByLabel('Number', { exact: true }).fill('050 123 45 67');
    await shot(brand, 'restored-phone');
    await brand.getByRole('button', { name: 'Save', exact: true }).click();
    await brand.getByRole('button', { name: 'Saved', exact: true }).waitFor();
    const saved = (await get(brand, '/account')).contact_phone;
    expect(saved === '+380501234567', `saved with the plus and the code (${saved})`);

    step('older messages come by scrolling up, and what is read stays in place');
    const today = (await get(mia, '/collaborations?scope=upcoming')).data[0];
    for (let n = 1; n <= 70; n++) {
        const sent = await post(n % 2 ? mia : brand, `/collaborations/${today.code}/messages`, { body: `Line ${n}` });
        if (sent.status >= 400) throw new Error(`message ${n}: ${sent.status}`);
    }
    await go(mia, `/inbox/${today.code}`);
    await mia.getByText('Line 70', { exact: true }).waitFor();
    expect((await mia.getByText('Line 5', { exact: true }).count()) === 0, 'the first ones are not there yet');
    const box = mia.locator('.scroll-still');
    await box.evaluate((el) => el.scrollTo(0, 300));
    await mia.getByText('Line 5', { exact: true }).waitFor({ state: 'attached' });
    expect(await mia.getByText('Line 25', { exact: true }).isVisible(), 'what was in view is still there');
    expect((await box.evaluate((el) => el.scrollTop)) > 600, 'the page grew above what is being read');

    step('Shift and Enter begins a new line; Send sends');
    const field = mia.getByLabel('Write a message');
    await field.click();
    await mia.keyboard.type('One');
    await mia.keyboard.press('Shift+Enter');
    await mia.keyboard.type('Two');
    expect((await field.inputValue()) === 'One\nTwo', 'both lines wait in the field');
    await mia.getByRole('button', { name: 'Send', exact: true }).click();
    await mia.waitForTimeout(600);
    expect((await field.inputValue()) === '', 'sent');
}
