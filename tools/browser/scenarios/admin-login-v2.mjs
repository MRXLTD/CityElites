// An admin logging in through the app's login screen lands in /admin at
// once (it used to show the old "Brand tools are on the way" notice until
// a reload).
export default async function ({ as, shot, step, expect }) {
    step('admin logs in on /login and is handed to /admin');
    const page = await as('guest');
    await page.goto('/login');
    await page.getByLabel('Email').fill('admin@sandbox.test');
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByRole('button', { name: 'Log in with password' }).click();
    await page.getByLabel('Password').fill('password'); // signs in by itself, as a saved password
    await page.waitForURL('**/admin**');
    await page.getByRole('heading', { name: 'Dashboard' }).waitFor();
    expect(!(await page.getByText('Brand tools are on the way').count()), 'no brand placeholder');
    await shot(page, 'admin-login-landed');
}
