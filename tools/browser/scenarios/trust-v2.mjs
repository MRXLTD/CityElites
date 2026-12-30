// Reporting and blocking (user decision 2026-12-25): a guest and a member report
// a profile, a creator an invitation and a chat; an admin decides. A block hides
// each from the other and waits for a booking still ahead. Reseed after.
//   bin/browse run trust-v2 --width mobile|desktop
export default async function ({ as, go, shot, step, expect, allow }) {
    // A booking still ahead stops the block; whoever is blocked is gone.
    allow(/409 POST .*\/blocks|status of 409|404 GET .*\/profiles\/|status of 404/);
    const settled = (page) => page.waitForTimeout(500);
    const more = (page) => page.getByRole('button', { name: 'More', exact: true }).click();
    const send = async (page, reason) => {
        await page.getByRole('radio', { name: reason }).click();
        await page.getByLabel('Tell us more').fill('Look at the last pictures, they are somebody else’s.');
        await page.getByRole('button', { name: 'Send report' }).click();
        await page.getByText('Thank you').waitFor();
    };

    step('a guest reports a profile and says who they are');
    const guest = await as('guest');
    guest.setDefaultTimeout(8_000);
    await go(guest, '/leo-eats');
    await guest.getByRole('button', { name: /^Report Leo/ }).click();
    await guest.getByLabel('Your name').fill('Paula Reis');
    await guest.getByLabel('Email').fill('paula@example.test');
    await settled(guest);
    await shot(guest, 'trust-1-guest');
    await send(guest, 'Pretends to be someone else');
    await guest.getByText(/paula@example\.test/).waitFor();
    await settled(guest);
    await shot(guest, 'trust-2-sent');

    step('a creator reports an invitation');
    const mia = await as('influencer');
    mia.setDefaultTimeout(8_000);
    await go(mia, '/harbour-kitchen');
    await mia.getByRole('radio', { name: 'Collaborate' }).click();
    await settled(mia);
    await mia.getByRole('button', { name: /Tasting menu for two/ }).first().click();
    await mia.getByRole('button', { name: 'Report this invitation' }).click();
    await send(mia, 'False or misleading');
    await mia.getByRole('button', { name: 'Done' }).click();
    await mia.getByText('Thank you').waitFor({ state: 'detached' });

    step('and a conversation');
    await go(mia, '/inbox');
    await mia.getByRole('main').getByRole('button').filter({ hasText: 'Harbour Kitchen' }).first().click();
    await mia.getByRole('button', { name: 'More', exact: true }).waitFor();
    await settled(mia);
    await shot(mia, 'trust-3-chat');
    await more(mia);
    await settled(mia);
    await shot(mia, 'trust-4-more');
    await mia.getByRole('button', { name: 'Report this conversation' }).click();
    await send(mia, 'Harassment or hate');
    await mia.getByRole('button', { name: 'Done' }).click();
    await mia.getByText('Thank you').waitFor({ state: 'detached' });

    step('blocking waits for a booking that is still ahead');
    await more(mia);
    await mia.getByRole('button', { name: 'Block Harbour Kitchen' }).click();
    await mia.getByRole('heading', { name: 'Block Harbour Kitchen?' }).waitFor();
    await settled(mia);
    await shot(mia, 'trust-5-block');
    await mia.getByRole('button', { name: 'Block', exact: true }).click();
    await mia.getByText(/You have an upcoming booking/).waitFor();
    await settled(mia);
    await shot(mia, 'trust-6-booked');
    await mia.getByRole('button', { name: 'Open the booking' }).click();
    await mia.waitForURL(/\/bookings\/C[A-Z]{4}$/);

    step('a brand blocks a creator: gone from the Club, and back again');
    const brand = await as('brand');
    brand.setDefaultTimeout(8_000);
    const inClub = () => brand.getByRole('main').getByRole('button').filter({ hasText: 'Leo Eats' });
    await go(brand, '/club');
    await inClub().first().waitFor();
    // Leo comes in two days, and a gift is on its way to them: both are called off first.
    const off = await brand.evaluate(async () => {
        await fetch('/sanctum/csrf-cookie');
        const xsrf = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]);
        const answers = [];
        for (const scope of ['now', 'upcoming']) {
            const list = await fetch(`/api/v1/collaborations?scope=${scope}`, { headers: { Accept: 'application/json' } }).then((r) => r.json());
            for (const c of list.data.filter((c) => /Leo/.test(c.creator.name) && c.status === 'confirmed')) {
                answers.push((await fetch(`/api/v1/collaborations/${c.code}/cancel`, { method: 'POST', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf } })).status);
            }
        }
        return answers.join();
    });
    expect(off === '200,200', `called off (${off})`);
    await go(brand, '/leo-eats');
    await more(brand);
    await brand.getByRole('button', { name: 'Block Leo Eats' }).click();
    await brand.getByRole('button', { name: 'Block', exact: true }).click();
    await brand.getByText('Leo Eats is blocked').waitFor();
    await brand.waitForURL('**/club');
    await settled(brand);
    expect((await inClub().count()) === 0, 'not in the Club any more');
    await go(brand, '/settings/privacy');
    await brand.getByRole('button', { name: 'Unblock Leo Eats' }).waitFor();
    await settled(brand);
    await shot(brand, 'trust-7-blocked', { full: true });
    await brand.getByRole('button', { name: 'Unblock Leo Eats' }).click();
    await brand.getByText('Leo Eats is no longer blocked').waitFor();
    await go(brand, '/club');
    await inClub().first().waitFor();

    step('the admin has the reports');
    const admin = await as('admin');
    admin.setDefaultTimeout(8_000);
    await go(admin, '/admin/reports');
    expect((await admin.locator('tbody tr').count()) >= 3, 'the three reports');
    await shot(admin, 'trust-8-admin', { full: true });
}
