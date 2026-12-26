// Support: asked in Settings, talked about in the Inbox (user decision
// 2026-12-26), with "Member Support"; the team answers in the admin; the member closes the request, which stays readable but takes
// no more messages from either side. Reseed after.
export default async function ({ as, go, shot, step, expect }) {
    const mia = await as('influencer');

    step('Settings → Member support is for asking something new');
    await go(mia, '/settings');
    await mia.getByRole('button', { name: 'Member support' }).click();
    await mia.getByRole('heading', { name: 'Member support' }).waitFor();
    await mia.getByLabel('How can we help?').fill('My card does not open\nAfter the update it spins and nothing happens.');
    await shot(mia, 's-2-new');
    await mia.getByRole('button', { name: 'Send' }).click();
    await mia.waitForURL(/\/inbox\/T[A-Z]{4}$/);
    await mia.getByText('After the update it spins').waitFor();
    await mia.getByText('Member Support').first().waitFor();
    const url = mia.url();

    step('the team answers in the admin');
    const admin = await as('admin');
    await go(admin, '/admin/inbox');
    await admin.getByRole('row', { name: /My card does not open/ }).getByRole('link', { name: /Open/ }).click();
    await admin.getByPlaceholder(/Your answer/).fill('Please update the app and open it again.');
    await admin.getByRole('button', { name: /Send/ }).click();
    await admin.getByText(/Answer sent/).waitFor();
    await shot(admin, 's-3-admin', { full: true });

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

    step('the Inbox has the conversation, beside those about bookings');
    await go(mia, '/inbox');
    const row = mia.getByRole('button', { name: /Member Support/ });
    await row.getByText('Closed').waitFor();
    await mia.getByRole('button', { name: /Harbour Kitchen/ }).first().waitFor();
    await shot(mia, 's-6-inbox');
    await row.click();
    await mia.getByText(/You closed this request/).waitFor();
    await go(mia, new URL(url).pathname.replace('/inbox', '/me/support'));
    await mia.waitForURL(url);
    await mia.getByText(/You closed this request/).waitFor();

    step('the admin cannot answer a closed request');
    await admin.reload();
    expect(await admin.getByPlaceholder(/Your answer/).count() === 0, 'no answer form on a closed request');
}
