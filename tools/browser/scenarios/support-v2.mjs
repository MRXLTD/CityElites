// Me → Support as conversations (2026-12-18): "New request" is the round
// button in the bar (2026-12-24), with and without a history; the team answers
// in the admin; the member closes the request, which stays readable but takes
// no more messages from either side. Reseed after.
export default async function ({ as, go, shot, step, expect }) {
    const mia = await as('influencer');

    const newRequest = async (when) => {
        const box = await mia.getByRole('button', { name: 'New request' }).boundingBox();
        expect(Math.abs(box.width - box.height) < 0.5 && box.y < 20 && box.x + box.width > mia.viewportSize().width * 0.9, `${when}: New request is one round button at the top right (${JSON.stringify(box)})`);
    };

    step('no history: New request in the bar');
    await go(mia, '/settings');
    await mia.getByRole('button', { name: 'Member support' }).click();
    await mia.getByRole('heading', { name: 'How can we help?' }).waitFor();
    await newRequest('no history');
    await shot(mia, 's-1-empty');

    step('the creator opens a request');
    await mia.getByRole('button', { name: 'New request' }).click();
    await mia.getByLabel('How can we help?').fill('My card does not open\nAfter the update it spins and nothing happens.');
    await shot(mia, 's-2-new');
    await mia.getByRole('button', { name: 'Send' }).click();
    await mia.waitForURL(/\/me\/support\/T[A-Z]{4}$/);
    await mia.getByText('After the update it spins').waitFor();
    const url = mia.url();

    step('the team answers in the admin');
    const admin = await as('admin');
    await go(admin, '/admin/support');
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

    step('the list has the history, New request still in the bar');
    await go(mia, '/me/support');
    await mia.getByText('My card does not open').waitFor();
    await newRequest('with a history');
    await shot(mia, 's-6-list');
    await go(mia, new URL(url).pathname);
    await mia.getByText(/You closed this request/).waitFor();

    step('the admin cannot answer a closed request');
    await admin.reload();
    expect(await admin.getByPlaceholder(/Your answer/).count() === 0, 'no answer form on a closed request');
}
