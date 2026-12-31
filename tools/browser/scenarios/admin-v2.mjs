// Every admin screen on real sandbox data: renders, no script errors, no
// page that scrolls sideways; then the overrides that have a form (places,
// confirm, ratings, approve, pause). Reseed after.
export default async function ({ as, shot, step, expect }) {
    const page = await as('admin');
    const fits = async (name) => {
        const over = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        expect(over <= 1, `${name} does not scroll sideways (${over}px)`);
    };
    const visit = async (path, name) => {
        step(name);
        await page.goto(path);
        await page.waitForLoadState('networkidle');
        await fits(name);
        await shot(page, `admin-${name}`, { full: true });
    };

    await visit('/admin', 'dashboard');
    await visit('/admin/users', 'members');
    await visit('/admin/membership', 'requests');
    await visit('/admin/invitations', 'invitations');
    await visit('/admin/collaborations', 'bookings');
    await visit('/admin/inbox?from=website&filter=all', 'inbox-website');
    await visit('/admin/settings', 'settings');
    await visit('/admin/inbox', 'inbox');
    await visit('/admin/cancelled-cards', 'cancelled-cards');
    await visit('/admin/log', 'log');

    step('invitation: places');
    await page.goto('/admin/invitations?state=live');
    await page.locator('tr', { hasText: 'Sunday Brunch Club' }).getByRole('link', { name: 'Edit' }).first().click();
    await page.getByRole('tab', { name: /^Dates/ }).click();
    await page.getByRole('heading', { name: /^Dates/ }).waitFor();
    await fits('invitation');
    await shot(page, 'admin-invitation', { full: true });
    const places = page.getByLabel('Places').first();
    await places.fill(String(Number(await places.inputValue()) + 1));
    await page.getByRole('button', { name: 'Save', exact: true }).first().click();
    await shot(page, 'admin-invitation-saved', { full: true });
    await page.getByText('Date saved').waitFor({ timeout: 5000 });

    step('booking: confirm a waiting request');
    await page.goto('/admin/collaborations?status=requested');
    await page.getByRole('link', { name: 'View' }).first().click();
    await fits('booking');
    await shot(page, 'admin-booking', { full: true });
    if (await page.getByRole('button', { name: 'Confirm booking' }).count()) {
        await page.getByLabel(/^Confirm for/).fill('Agreed by phone');
        await page.getByRole('button', { name: 'Confirm booking' }).click();
        await page.getByText('The booking is confirmed').waitFor();
    }

    step('booking: ratings');
    await page.goto('/admin/collaborations?status=completed');
    if (await page.getByRole('link', { name: 'View' }).count()) {
        await page.getByRole('link', { name: 'View' }).first().click();
        await page.getByLabel('The brand about the creator').selectOption('1');
        await page.getByLabel('The creator about the brand').selectOption('1');
        await page.getByLabel('Reason').first().fill('Both confirmed by email');
        await page.getByRole('button', { name: 'Save ratings' }).click();
        await page.getByText('Ratings saved').waitFor();
        await shot(page, 'admin-ratings', { full: true });
    }

    step('member: approve');
    await page.goto('/admin/users?type=influencer');
    await page.getByRole('link', { name: 'Edit' }).first().click();
    await fits('member');
    await shot(page, 'admin-member', { full: true });
    await page.getByLabel('Account status').selectOption('2');
    await page.getByRole('button', { name: 'Save membership' }).click();
    await page.getByText('Account status: Approved member').waitFor();

    step('invitation: pause and make live');
    await page.goto('/admin/invitations?state=live');
    await page.getByRole('link', { name: 'Edit' }).first().click();
    await fits('invitation');
    await shot(page, 'admin-invitation', { full: true });
    await page.getByRole('button', { name: 'Pause' }).click();
    await page.getByText('Paused. Creators no longer see it').waitFor();
    await page.getByRole('button', { name: 'Make live' }).click();
    await page.getByText('Live again').waitFor();
}
