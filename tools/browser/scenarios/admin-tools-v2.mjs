// The admin's inbox, announcements, health and the website's texts (user decisions 2026-12-25).
export default async function ({ as, go, shot, step, expect }) {
    step('one inbox, with what members and the website wrote');
    const admin = await as('admin');
    await go(admin, '/admin/inbox?filter=all');
    await admin.getByRole('heading', { name: 'Inbox' }).waitFor();
    await shot(admin, 'tools-1-inbox');

    step('an announcement goes out');
    await go(admin, '/admin/announcements');
    await admin.getByLabel('Title').fill('Two new cities');
    await admin.getByLabel('Text').fill('Porto and Riga are open. Have a look at what is on there.');
    await admin.getByLabel(/A tap opens/).fill('/discover');
    await shot(admin, 'tools-2-announcement');
    admin.once('dialog', (dialog) => dialog.accept());
    await admin.getByRole('button', { name: 'Send', exact: false }).last().click();
    await admin.getByText(/On its way/).waitFor();
    await admin.getByText('Being sent').waitFor();
    await shot(admin, 'tools-3-being-sent');
    await admin.getByRole('button', { name: 'Stop' }).click();
    await admin.getByText(/Stopped\./).waitFor();

    step('health');
    await go(admin, '/admin/health');
    await admin.getByText('Follower counts').first().waitFor();
    await shot(admin, 'tools-4-health', { full: true });
    await admin.getByRole('button', { name: 'Send me a test email' }).click();
    await admin.getByText(/Sent to/).waitFor();

    step('the website says what the admin wrote');
    await go(admin, '/admin/texts');
    await shot(admin, 'tools-5-texts');
    await admin.getByRole('link', { name: /^Home/ }).click();
    const title = admin.getByRole('textbox', { name: 'Where brands meet influencers.' });
    await title.fill('Good company, by invitation.');
    await shot(admin, 'tools-6-home');
    await admin.getByRole('button', { name: 'Save' }).click();
    await admin.getByText(/The website says it now/).waitFor();
    const guest = await as('guest');
    await go(guest, '/');
    await guest.getByRole('heading', { name: 'Good company, by invitation.' }).waitFor();
    await shot(guest, 'tools-7-site');
    await go(guest, '/about');
    expect(await guest.getByRole('heading', { name: 'A club, not a coupon book.' }).count() > 0, 'the other texts stay');
}
