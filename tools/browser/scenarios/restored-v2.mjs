// Features restored from the original app, end to end in the v2 app:
// account editing, public profiles + brand invite, reschedule, blind rating,
// chat event cards + file attachment + message edit, brand invitation edit.
// Changes data: reseed after (bin/browse seed).
const api = (page, method, path, body) =>
    page.evaluate(async ({ method, path, body }) => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN=')).split('=')[1]);
        const r = await fetch(`/api/v1${path}`, { method, credentials: 'include', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf }, body: body ? JSON.stringify(body) : undefined });
        return { status: r.status, body: await r.json().catch(() => null) };
    }, { method, path, body });

export default async function ({ as, shot, step, expect }) {
    const mia = await as('influencer');
    const nav = (p, name) => p.getByRole('link', { name, exact: true }).filter({ visible: true }).first();

    step('account: edit known-as and socials, then see the public profile');
    await mia.goto('/');
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await mia.goto('/settings');
    await mia.getByRole('button', { name: 'Your profile' }).click();
    await mia.getByRole('heading', { name: 'Your profile', exact: true }).waitFor();
    await mia.getByLabel('Known as').fill('Mia Travels');
    await mia.getByRole('button', { name: 'Save' }).first().click();
    await mia.getByText('Saved').first().waitFor();
    await shot(mia, 'r-1-account');
    await mia.getByRole('button', { name: 'View my profile' }).click();
    await mia.getByRole('heading', { name: 'Mia Travels', exact: true }).waitFor();
    await mia.waitForTimeout(400);
    await shot(mia, 'r-2-profile');

    step('the brand profile opens from the invitation drawer');
    await mia.goto('/');
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await nav(mia, 'Discover').click();
    await mia.locator('button').filter({ hasText: 'Tasting menu for two' }).click();
    const sheet = mia.getByRole('dialog');
    await sheet.getByRole('button', { name: /Harbour Kitchen/ }).click();
    await mia.getByRole('heading', { name: 'Harbour Kitchen', exact: true }).waitFor();
    await shot(mia, 'r-3-brand-profile');

    step('request an instant-book date, then propose another one');
    await mia.goto('/');
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await nav(mia, 'Discover').click();
    await mia.locator('button').filter({ hasText: 'Tasting menu for two' }).click();
    await mia.getByRole('dialog').getByRole('button', { name: /19:30/ }).click();
    const loc = mia.getByRole('dialog').getByRole('button', { name: /Rua do Porto/ });
    if (await loc.count()) await loc.click();
    await mia.getByRole('dialog').getByRole('button', { name: 'Request a spot' }).click();
    await mia.waitForURL(/\/bookings\/[A-Z]{5}$/);
    const code = mia.url().match(/bookings\/([A-Z]{5})/)[1];
    expect(/^C[A-HJ-NP-Z]{4}$/.test(code), `the booking URL uses a C-code (${code})`);
    await mia.getByRole('button', { name: 'Change date' }).click();
    await mia.getByRole('dialog').getByRole('radio', { name: /20:00/ }).click();
    await mia.getByRole('dialog').getByRole('button', { name: 'Propose date' }).click();
    await mia.getByText(/You proposed/).waitFor();
    await shot(mia, 'r-4-reschedule-pending');

    step('the brand accepts the new date in the app');
    const brand = await as('brand');
    await brand.goto('/');
    await brand.getByRole('heading', { name: /Harbour Kitchen/ }).waitFor();
    await nav(brand, 'Requests').click();
    await brand.getByRole('radio', { name: 'Upcoming' }).click();
    // Upcoming lists the soonest visit first (Mia's brunch is today), so pick the dinner by name.
    await brand.locator('button').filter({ hasText: 'Mia Travels' }).filter({ hasText: 'Tasting menu for two' }).click();
    await brand.getByRole('button', { name: 'Accept new date' }).click();
    await brand.getByText('Booking moved').waitFor();
    await shot(brand, 'r-5-reschedule-accepted');

    step('chat: booking event cards, a file, and an edited message');
    await mia.goto('/');
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await nav(mia, 'Inbox').click();
    await mia.getByText('Tasting menu for two').first().click();
    await mia.getByText('Date changed').first().waitFor();
    await mia.getByLabel('File', { exact: true }).setInputFiles({ name: 'media-kit.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%test\n') });
    await mia.waitForTimeout(300);
    await shot(mia, 'r-6a-attached');
    await mia.getByRole('button', { name: 'Send', exact: true }).click();
    await mia.waitForTimeout(1500);
    await shot(mia, 'r-6b-sent');
    await mia.getByRole('link', { name: 'media-kit.pdf' }).waitFor();
    await mia.getByLabel('Write a message').fill('See you on Tuesdy');
    await mia.getByRole('button', { name: 'Send', exact: true }).click();
    await mia.getByText('See you on Tuesdy').waitFor();
    await mia.getByRole('button', { name: 'Edit', exact: true }).last().click();
    await mia.getByLabel('Write a message').fill('See you on Tuesday');
    await mia.getByRole('button', { name: 'Save', exact: true }).click();
    await mia.getByText('See you on Tuesday').waitFor();
    await shot(mia, 'r-6-thread');

    step('blind rating: check in today\'s brunch over the API, then both sides rate');
    const list = await api(mia, 'GET', '/collaborations?scope=upcoming');
    const brunch = list.body.data.find((c) => c.offer.title === 'Sunday Brunch Club');
    const member = (await api(mia, 'GET', '/me')).body.code;
    const checked = await api(brand, 'POST', '/house/scan', { collaboration_id: brunch.id, card: member });
    expect(checked.status === 200, `checked in (${checked.status})`);
    await mia.goto('/');
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await nav(mia, 'Bookings').click();
    await mia.getByRole('radio', { name: 'Delivery' }).click();
    await mia.getByText('Sunday Brunch Club').first().click();
    await mia.getByText('How was it?').waitFor();
    await mia.getByRole('button', { name: 'Yes', exact: true }).click();
    await mia.getByText(/Ratings stay hidden/).first().waitFor();
    await shot(mia, 'r-7-rated-blind');
    const rated = await api(brand, 'POST', `/collaborations/${brunch.code}/rating`, { positive: true });
    expect(rated.status === 200 && rated.body.rating.revealed === true, 'both rated: revealed');

    step('brand edits its invitation');
    await brand.goto('/');
    await brand.getByRole('heading', { name: /Harbour Kitchen/ }).waitFor();
    await nav(brand, 'Invitations').click();
    await brand.locator('button').filter({ hasText: 'Tasting menu for two' }).first().click();
    await brand.getByRole('button', { name: 'Edit', exact: true }).click();
    const edit = brand.getByRole('dialog');
    await edit.getByLabel('Guests allowed').fill('2');
    await shot(brand, 'r-8-edit-invitation');
    await edit.getByRole('button', { name: 'Save changes' }).click();
    await brand.getByText('Invitation updated').first().waitFor();

    step('brand opens a creator profile from a request and invites them');
    await nav(brand, 'Requests').click();
    await brand.getByText('Leo Eats').first().click();
    await brand.getByRole('button', { name: /Leo Eats/ }).click();
    await brand.getByRole('heading', { name: 'Leo Eats', exact: true }).waitFor();
    await brand.getByRole('button', { name: 'Invite' }).click();
    const inv = brand.getByRole('dialog');
    await inv.getByRole('radio', { name: 'Sunday Brunch Club' }).click();
    // A date is required; only dates still ahead with a place left are offered.
    await inv.getByRole('radiogroup', { name: 'Date' }).getByRole('radio').first().click();
    const place = inv.getByRole('radio', { name: /Rua do Porto/ });
    if (await place.count()) await place.click();
    await shot(brand, 'r-9-invite');
    await inv.getByRole('button', { name: 'Send invitation' }).click();
    await brand.waitForTimeout(1500);
    await shot(brand, 'r-9b-after-invite');
    await brand.getByText('Invitation sent').first().waitFor();
}
