// The v2 app frame at any width: tab bar / rail / sidebar, Discover map and
// filters, the invitation drawer, Activity, Settings (appearance + accent),
// Me, and the brand desk. Changes the creator's saved accent, then restores it.
export default async function ({ as, go, shot, step, expect }) {
    const page = await as('influencer');
    const nav = (name) => page.getByRole('link', { name, exact: true }).filter({ visible: true }).first();

    step('home dashboard');
    await page.goto('/');
    await page.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await page.waitForTimeout(600);
    await shot(page, 'shell-1-home');

    step('discover: map, sort, show, niches');
    await nav('Discover').click();
    await page.getByRole('region', { name: 'Map of invitations' }).waitFor();
    await page.locator('button').filter({ hasText: 'Tasting menu for two' }).waitFor();
    await page.waitForTimeout(1200);
    await shot(page, 'shell-2-discover');
    // Sort, Show and the niches wait behind one button (user decision 2026-12-25).
    await page.getByRole('button', { name: 'Filters' }).click();
    await page.getByRole('radio', { name: 'All', exact: true }).click();
    await page.getByRole('radio', { name: 'Latest' }).click();
    await page.keyboard.press('Escape');
    await page.getByRole('dialog').waitFor({ state: 'detached' });

    step('the invitation opens as a drawer over Discover');
    await page.locator('button').filter({ hasText: 'Tasting menu for two' }).click();
    const sheet = page.getByRole('dialog');
    await sheet.waitFor();
    await sheet.getByRole('button', { name: 'Request a spot' }).waitFor();
    await page.waitForTimeout(500);
    await shot(page, 'shell-3-sheet');
    await sheet.getByRole('button', { name: 'Close' }).click();
    await sheet.waitFor({ state: 'detached' });

    step('settings: light mode and a pink accent, saved to the account');
    await page.goto('/');
    await page.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    // Me is your own profile; its gear opens Settings (the sidebar links it on desktop).
    const settingsLink = page.getByRole('link', { name: 'Settings', exact: true }).filter({ visible: true });
    if (await settingsLink.count()) await settingsLink.first().click();
    else {
        await nav('Me').click();
        await page.getByRole('button', { name: 'Settings', exact: true }).click();
    }
    await page.getByRole('button', { name: 'App settings' }).click();
    await page.getByRole('heading', { name: 'App settings' }).waitFor();
    await shot(page, 'shell-4-settings');
    const saved = page.waitForResponse((r) => r.url().includes('/api/v1/me/preferences') && r.request().method() === 'PATCH');
    await page.getByRole('radio', { name: 'Pink' }).click();
    expect((await saved).ok(), 'the accent is saved');
    await page.getByRole('radio', { name: 'Light' }).click();
    await page.waitForTimeout(500);
    expect((await page.evaluate(() => document.documentElement.dataset.theme)) === 'rawtracks-light', 'light mode applies');
    await shot(page, 'shell-5-settings-light');
    await page.getByRole('radio', { name: 'Auto' }).click();
    const back = page.waitForResponse((r) => r.url().includes('/api/v1/me/preferences') && r.request().method() === 'PATCH');
    await page.getByRole('radio', { name: 'Lime' }).click();
    await back;

    step('me, settings and updates');
    await page.goto('/');
    await page.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await nav('Me').click();
    await page.getByRole('heading', { name: 'Mia', exact: false }).first().waitFor();
    await page.goto('/settings');
    await page.getByRole('button', { name: 'Log out' }).waitFor();
    await shot(page, 'shell-6-me');
    // The old Activity page is the Inbox's Updates tab now.
    await page.goto('/activity');
    await page.getByRole('radio', { name: /^Updates/, checked: true }).waitFor();
    await page.waitForTimeout(400);
    await shot(page, 'shell-7-activity');

    step('brand desk');
    const brand = await as('brand');
    await brand.goto('/');
    await brand.getByRole('heading', { name: /Harbour Kitchen/ }).waitFor();
    await brand.waitForTimeout(500);
    await shot(brand, 'shell-8-desk');

    step('each side only opens its own pages');
    await go(brand, '/discover');
    await brand.getByRole('heading', { name: /Harbour Kitchen/ }).waitFor();
    await go(brand, '/bookings');
    await brand.waitForURL(/\/requests$/);
    await go(page, '/requests');
    await page.waitForURL(/\/bookings$/);
    await go(page, '/invitations/new');
    await page.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await go(brand, '/me/leave');
    await brand.getByRole('button', { name: 'Cancel my membership' }).first().waitFor();
    expect((await brand.getByText(/card/i).filter({ visible: true }).count()) === 0, 'a brand reads nothing about a card');
    await shot(brand, 'shell-9-brand-leave');
}
