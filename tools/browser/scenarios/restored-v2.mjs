// Features restored from the original app, end to end in the v2 app:
// account editing, public profiles + brand invite, reschedule, chat event
// cards + file attachment + message edit, brand invitation edit. (Ratings:
// booking-rules-v2.)
// Changes data: reseed after (bin/browse seed).
export default async function ({ as, shot, step, expect }) {
    const mia = await as('influencer');
    const nav = (p, name) => p.getByRole('link', { name, exact: true }).filter({ visible: true }).first();

    step('account: edit known-as and socials, then see the public profile');
    await mia.goto('/');
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await mia.goto('/settings');
    await mia.getByRole('button', { name: 'Your profile' }).click();
    await mia.getByRole('heading', { name: 'Your profile', exact: true }).waitFor();
    for (const name of ['Mia on tour', 'Mia Travels']) {
        await mia.getByLabel('Known as').fill(name);
        await mia.getByRole('button', { name: 'Save', exact: true }).click();
        await mia.getByRole('button', { name: 'Saved', exact: true }).waitFor();
    }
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
    await sheet.getByRole('button', { name: /^(?!Save).*Harbour Kitchen/ }).click();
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
    await mia.getByRole('dialog').getByRole('button', { name: 'Book now' }).click();
    await mia.waitForURL(/\/inbox\/[A-Z]{5}$/);
    const code = mia.url().match(/inbox\/([A-Z]{5})/)[1];
    await mia.goto(`/bookings/${code}`);
    expect(/^C[A-HJ-NP-Z]{4}$/.test(code), `the booking URL uses a C-code (${code})`);
    await mia.getByRole('button', { name: 'Propose another date' }).click();
    await mia.getByRole('dialog').getByRole('radio', { name: /20:00/ }).click();
    await mia.getByRole('dialog').getByRole('button', { name: 'Propose date' }).click();
    await mia.waitForURL(new RegExp(`/inbox/${code}$`));
    await mia.getByText('New date proposed').first().waitFor();
    await mia.goto(`/bookings/${code}`);
    await mia.getByText(/You proposed/).waitFor();
    await shot(mia, 'r-4-reschedule-pending');

    step('the brand accepts the new date in the app');
    const brand = await as('brand');
    await brand.goto('/');
    await brand.getByRole('heading', { name: /Harbour Kitchen/ }).waitFor();
    await nav(brand, 'Bookings').click();
    await brand.getByRole('radio', { name: /^Upcoming/ }).click();
    // Upcoming lists the soonest visit first (Mia's brunch is today), so pick the dinner by name.
    await brand.getByRole('button', { name: /Mia Travels, Tasting menu for two/ }).click();
    await brand.getByRole('button', { name: 'Accept new date' }).click();
    await brand.getByText('Booking moved').waitFor();
    // Agreed: on to the conversation, where it stands (user decision 2026-12-30).
    await brand.waitForURL(new RegExp(`/inbox/${code}$`));
    await brand.getByText('Date changed').first().waitFor();
    await shot(brand, 'r-5-reschedule-accepted');

    step('chat: booking event cards, a file, and an edited message');
    await mia.goto('/');
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    // Messages lists only conversations somebody has written in: this one opens from its booking.
    await nav(mia, 'Bookings').click();
    await mia.getByRole('button', { name: /Tasting menu for two/ }).first().click();
    await mia.getByRole('button', { name: 'Conversation' }).click();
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

    step('brand edits its invitation');
    await brand.goto('/');
    await brand.getByRole('heading', { name: /Harbour Kitchen/ }).waitFor();
    await nav(brand, 'Invitations').click();
    await brand.locator('button').filter({ hasText: 'Tasting menu for two' }).first().click();
    await brand.getByRole('button', { name: 'Edit', exact: true }).click();
    await brand.getByRole('heading', { name: 'Edit invitation', level: 1 }).waitFor();
    await shot(brand, 'r-8-edit-invitation', { full: true });
    await brand.getByRole('button', { name: /^Guests/ }).click();
    const edit = brand.getByRole('dialog');
    await edit.getByRole('button', { name: 'One more' }).click();
    await edit.getByText(/will be asked/).waitFor();
    await edit.getByRole('button', { name: 'Save', exact: true }).click();
    await edit.getByRole('button', { name: 'Saved', exact: true }).waitFor();
    await brand.keyboard.press('Escape');

    step('brand opens a creator profile from a request and invites them');
    // Leo comes in two days: that visit is called off first.
    const off = await brand.evaluate(async () => {
        const list = await fetch('/api/v1/collaborations?scope=upcoming', { headers: { Accept: 'application/json' } }).then((r) => r.json());
        const code = list.data.find((c) => /Leo/.test(JSON.stringify(c.creator ?? c)) && c.offer.title === 'Sunday Brunch Club').code;
        await fetch('/sanctum/csrf-cookie');
        const xsrf = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]);
        return (await fetch(`/api/v1/collaborations/${code}/cancel`, { method: 'POST', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf } })).status;
    });
    expect(off === 200, `called off (${off})`);
    await nav(brand, 'Bookings').click();
    await brand.getByText('Leo Eats').first().click();
    await brand.waitForURL(/\/requests\/C/);
    await brand.getByRole('button', { name: /^Leo Eats/ }).first().click();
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
