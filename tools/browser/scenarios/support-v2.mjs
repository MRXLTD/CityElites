// Support, a place of its own (user decision 2026-12-30): a topic, what happened,
// and the earlier requests above; the team answers in the admin; the member closes the request, which stays readable but takes
// no more messages from either side. Reseed after.
export default async function ({ as, go, shot, step, expect }) {
    const mia = await as('influencer');

    step('Settings → Member support: a topic first, then the words');
    await go(mia, '/settings');
    await mia.getByRole('button', { name: 'Member support' }).click();
    await mia.getByRole('heading', { name: 'Member support' }).waitFor();
    const send = mia.getByRole('button', { name: 'Send' });
    await mia.getByLabel('What happened?').fill('My card does not open\nAfter the update it spins and nothing happens.');
    expect(await send.isDisabled(), 'what it is about comes first');
    const topic = mia.getByRole('group', { name: 'What is it about?' }).getByRole('button').nth(1);
    const about = (await topic.innerText()).trim();
    await topic.click();
    await shot(mia, 's-2-new');
    await send.click();
    await mia.waitForURL(/\/me\/support\/T[A-Z]{4}$/);
    await mia.getByText('After the update it spins').waitFor();
    await mia.getByText('Member Support').first().waitFor();
    const url = mia.url();

    await mia.goto('/');

    step('the team answers in the admin');
    const admin = await as('admin');
    await go(admin, '/admin/inbox');
    await admin.getByRole('row', { name: /My card does not open/ }).getByRole('link', { name: /Open/ }).click();
    await admin.getByPlaceholder(/Your answer/).fill('Please update the app and open it again.');
    await admin.getByRole('button', { name: /Send/ }).click();
    await admin.getByText(/Answer sent/).waitFor();
    await shot(admin, 's-3-admin', { full: true });

    step('its number stands on Me (phones) or Settings (beside the menu)');
    await mia.goto('/');
    await mia.getByRole('link', { name: mia.viewportSize().width < 768 ? 'Me' : 'Settings', exact: true }).filter({ visible: true }).first().locator('[data-badge]').getByText('1', { exact: true }).waitFor();
    await shot(mia, 's-3-number');
    await mia.goto(url);

    step('the answer appears in the conversation; the creator writes back');
    await mia.getByText('Please update the app and open it again.').waitFor({ timeout: 15000 });
    await mia.getByLabel('Write a message').first().fill('That worked, thank you!');
    await mia.getByRole('button', { name: 'Send' }).click();
    await mia.getByText('That worked, thank you!').waitFor();
    await shot(mia, 's-4-thread');

    step('the creator closes it: readable, no composer');
    await mia.getByRole('button', { name: 'Close', exact: true }).click();
    await mia.getByRole('button', { name: 'Close request' }).click();
    await mia.getByText(/You closed this request/).waitFor();
    expect(await mia.getByLabel('Write a message').count() === 0, 'no composer on a closed request');
    await shot(mia, 's-5-closed');

    step('it stands under Your requests, not in the Inbox');
    await go(mia, '/me/support');
    const row = mia.getByRole('button', { name: new RegExp(about) }).filter({ hasText: 'Closed' });
    await row.waitFor();
    await shot(mia, 's-6-list');
    await row.click();
    await mia.getByText(/You closed this request/).waitFor();
    await go(mia, '/inbox');
    await mia.getByRole('button', { name: /Harbour Kitchen/ }).first().waitFor();
    expect((await mia.getByRole('button', { name: /Member Support/ }).count()) === 0, 'the Inbox is for people');
    await go(mia, new URL(url).pathname.replace('/me/support', '/inbox'));
    await mia.waitForURL(url);

    step('the admin cannot answer a closed request');
    await admin.reload();
    expect(await admin.getByPlaceholder(/Your answer/).count() === 0, 'no answer form on a closed request');
}
