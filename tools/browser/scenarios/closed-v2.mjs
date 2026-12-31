// The team closes the club for a while: visitors, and members with a page open, see
// "We’ll be right back"; admins still work; once open again the page comes back by itself. Reseed after.
export default async function ({ as, go, shot, step, expect, allow }) {
    allow(/503|Failed to load resource/);
    const member = await as('influencer');
    await go(member, '/bookings');
    const admin = await as('admin');
    admin.setDefaultTimeout(8_000);

    step('closing');
    await go(admin, '/admin/settings');
    admin.once('dialog', (d) => d.accept());
    await admin.getByRole('button', { name: 'Close the club' }).click();
    await admin.getByText('The club is closed').first().waitFor();
    await shot(admin, 'closed-1-admin');

    step('a visitor and a member');
    const guest = await as('guest');
    const answer = await guest.goto('/about');
    expect(answer.status() === 503, 'a closed page says 503');
    await guest.getByRole('heading', { name: /be right back/ }).waitFor();
    await shot(guest, 'closed-2-guest');
    await member.getByRole('link', { name: /Inbox/ }).first().click();
    await member.getByRole('heading', { name: /be right back/ }).waitFor();
    await shot(member, 'closed-3-member');
    await guest.goto('/login');
    await guest.getByLabel('Email').waitFor();

    step('open again');
    admin.once('dialog', (d) => d.accept());
    await admin.getByRole('button', { name: 'Open again' }).click();
    await admin.getByText('The club is open').first().waitFor();
    await member.reload();
    await member.getByRole('heading', { name: /be right back/ }).waitFor({ state: 'detached' });
    expect((await guest.goto('/about')).status() === 200, 'open again');
}
