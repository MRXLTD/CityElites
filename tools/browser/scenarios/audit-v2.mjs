// What came out of the admin audit: round avatars, creators edit niches,
// brands edit a date, an unapproved member waits, the admin log, roles and
// two-factor setup. Reseed after.
export default async function ({ as, go, step, expect, shot }) {
    const round = async (page, name) => {
        const bad = await page.evaluate(() => [...document.querySelectorAll('img, [role=img]')].filter((e) => {
            const r = e.getBoundingClientRect();
            const size = Math.round(r.width);
            return [48, 64, 112, 144].includes(size) && Math.abs(r.width - r.height) < 1 && e.className.includes?.('object-cover ring-1') && parseFloat(getComputedStyle(e).borderRadius) < size / 2;
        }).length);
        expect(bad === 0, `${name}: every avatar is a circle`);
    };

    step('creator: niches');
    const mia = await as('influencer');
    await go(mia, '/me/account');
    await round(mia, 'account');
    // The chosen niches sit in a field; the rest below (2026-12-19).
    const group = mia.getByRole('group', { name: 'Add a niche' });
    await group.waitFor();
    await mia.getByRole('group', { name: 'Niches', exact: true }).getByRole('button', { name: /^Remove / }).first().click();
    await group.getByRole('button').first().click();
    await mia.getByRole('button', { name: 'Save', exact: true }).click();
    await mia.getByRole('button', { name: 'Saved', exact: true }).waitFor();
    await group.scrollIntoViewIfNeeded();
    await shot(mia, 'niches');
    await go(mia, '/settings');
    await round(mia, 'me');
    await shot(mia, 'me-round');
    await go(mia, '/mia-travels');
    await round(mia, 'profile');
    await shot(mia, 'profile-round');

    step('brand: edit a date');
    const brand = await as('brand');
    await go(brand, '/club');
    await round(brand, 'club');
    await shot(brand, 'club-round');
    await go(brand, '/requests');
    await round(brand, 'requests');
    await go(brand, '/invitations');
    await brand.getByText('Tasting menu for two').first().click();
    await brand.getByRole('button', { name: 'Edit', exact: true }).first().click();
    await brand.getByRole('button', { name: /^Dates and places/ }).click();
    await brand.getByRole('dialog').first().getByRole('button', { name: /\d\d\.\d\d\.\d{4}/ }).first().click();
    const dialog = brand.getByRole('dialog').last();
    await brand.waitForTimeout(500);
    await shot(brand, 'edit-date');
    await dialog.getByLabel('Places').fill('7');
    await dialog.getByRole('button', { name: 'Save' }).click();
    await brand.getByRole('dialog').first().getByText(/7 places|of 7/).first().waitFor();

    step('admin: unapprove Leo, log, security');
    const admin = await as('admin');
    await admin.goto('/admin/users?q=Leo');
    await admin.getByRole('link', { name: 'Edit' }).first().click();
    await admin.getByLabel('Account status').selectOption('1');
    await admin.getByRole('button', { name: 'Save membership' }).click();
    await admin.getByText('Account status: Email verified').waitFor();
    await admin.goto('/admin/log');
    await admin.getByText('Users status').first().waitFor();
    await shot(admin, 'admin-log', { full: true });
    await admin.goto('/admin/security');
    await admin.getByRole('button', { name: 'Set up' }).click();
    await admin.getByRole('img', { name: /QR code/ }).waitFor();
    await shot(admin, 'admin-security', { full: true });

    step('Leo waits');
    const leo = await as('influencer2');
    await go(leo, '/');
    await leo.getByText('Under review').waitFor();
    await shot(leo, 'pending');
}
