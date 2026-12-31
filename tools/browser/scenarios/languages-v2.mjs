// A second language (user decision 2026-12-30): written and switched on in the admin,
// then chosen on the website and in App settings; it stays when somebody logs out.
export default async function ({ as, go, shot, step, expect }) {
    const admin = await as('admin');
    const guest = await as('guest');
    step('one language: no choice anywhere');
    await go(guest, '/');
    expect(!(await guest.getByLabel('Language').count()), 'no button beside Log in');

    step('the admin adds Latvian, writes two texts and switches it on');
    await admin.goto('/admin/texts');
    if (!(await admin.getByRole('button', { name: 'Spreadsheet, remove' }).count())) {
        await admin.getByRole('button', { name: 'Add language' }).click();
        await admin.locator('#code').selectOption('lv');
        await admin.getByRole('button', { name: 'Add', exact: true }).click();
    }
    for (const [text, own] of [['Log in', 'Ienākt'], ['Appearance', 'Izskats'], ['Log out', 'Iziet']]) {
        await admin.goto(`/admin/texts/all?language=lv&q=${encodeURIComponent(text)}`);
        await admin.locator(`textarea[aria-label="${text}"]`).first().fill(own, { timeout: 5000 });
        await admin.getByRole('button', { name: 'Save and publish' }).click();
        await admin.waitForLoadState('networkidle');
    }
    await admin.goto('/admin/texts');
    await admin.getByLabel('Members can choose it').check();
    await admin.locator('form', { has: admin.getByLabel('Members can choose it') }).getByRole('button', { name: 'Save' }).click();
    await admin.waitForLoadState('networkidle');
    await shot(admin, 'languages-admin');

    step('a guest chooses it beside Log in');
    await guest.reload();
    // The words change where they stand: the page isn't loaded again, and stays where it was.
    await guest.waitForTimeout(900);
    await guest.evaluate(() => { window.sameP = true; scrollTo(0, 300); });
    await guest.getByLabel('Language').selectOption('lv');
    await guest.getByRole('button', { name: 'Ienākt' }).first().waitFor();
    expect((await guest.locator('html').getAttribute('lang')) === 'lv', 'the page says which language it is in');
    expect(await guest.evaluate(() => window.sameP === true && scrollY === 300), 'the same page, at the same place');
    await shot(guest, 'languages-site');
    await guest.getByLabel('Language').selectOption('en');
    await guest.getByRole('button', { name: 'Log in' }).first().waitFor();
    await guest.getByLabel('Language').selectOption('lv');
    await guest.getByRole('button', { name: 'Ienākt' }).first().waitFor();

    step('a member chooses it in App settings');
    const mia = await as('influencer');
    await go(mia, '/settings/app');
    await mia.getByRole('group', { name: 'Language' }).scrollIntoViewIfNeeded();
    await shot(mia, 'languages-settings');
    await mia.evaluate(() => { window.sameP = true; });
    await mia.getByRole('group', { name: 'Language' }).getByRole('button', { name: 'Latv' }).click();
    await mia.getByText('Izskats').first().waitFor();
    expect(await mia.evaluate(() => window.sameP === true), 'App settings weren’t loaded again');
    await shot(mia, 'languages-settings-lv');

    step('and it stays after logging out');
    await go(mia, '/me/leave');
    await mia.context().clearCookies({ name: /session/ });
    await mia.goto('/');
    await mia.getByRole('button', { name: 'Ienākt' }).first().waitFor();

    step('switched off: English again');
    await admin.goto('/admin/texts');
    await admin.getByLabel('Members can choose it').uncheck();
    await admin.locator('form', { has: admin.getByLabel('Members can choose it') }).getByRole('button', { name: 'Save' }).click();
    await admin.waitForLoadState('networkidle');
    await guest.goto('/');
    await guest.getByRole('button', { name: 'Log in' }).first().waitFor();
    expect(!(await guest.getByLabel('Language').count()), 'and no choice any more');
}
