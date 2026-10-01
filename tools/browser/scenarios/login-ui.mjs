// Real UI login through the action-sheet (the `as()` helper logs in via a
// direct POST for speed — this exercises the actual sheet instead).
export default async function ({ as, go, shot, step, expect }) {
    const page = await as('guest');

    step('open the Sign In sheet from the guest home');
    await go(page, '/');
    await page.getByText('Log In', { exact: true }).filter({ visible: true }).first().click();
    const form = page.locator('form[action$="/login"]').filter({ has: page.locator('input[name="password"]') });
    await form.locator('input[name="email"]').waitFor({ state: 'visible' });
    await shot(page, 'login-sheet');

    step('submit credentials');
    await form.locator('input[name="email"]').fill('influencer@sandbox.test');
    await form.locator('input[name="password"]').fill('password');
    await form.locator('button[type="submit"]').click();
    await page.waitForURL('**/dashboard');
    await go(page);
    await shot(page, 'login-landed');
    expect(page.url().endsWith('/dashboard'), 'landed on /dashboard');
}
