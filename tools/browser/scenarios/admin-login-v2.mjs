// Admins log in at /admin, with a session of its own (user decision 2026-12-31):
// the website goes on as it was, for a guest or for a member.
export default async function ({ as, shot, step, expect }) {
    step('a page of the admin asks for the login first');
    const page = await as('guest');
    await page.goto('/admin/users');
    expect(new URL(page.url()).pathname === '/admin', 'the login is at /admin');
    await shot(page, 'admin-login');
    await page.getByLabel('Email').fill('admin@sandbox.test');
    await page.getByLabel('Password').fill('wrong');
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    await page.getByRole('alert').waitFor();
    await shot(page, 'admin-login-wrong');
    await page.getByLabel('Password').fill('password');
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    await page.waitForURL('**/admin/users');

    step('the website is open to them, and to a member in the same browser');
    await page.goto('/how-it-works');
    await page.getByRole('heading', { level: 1 }).waitFor();
    expect(new URL(page.url()).pathname === '/how-it-works', 'no detour to the admin');
    await page.goto('/login');
    await page.getByLabel('Email').fill('influencer@sandbox.test');
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByRole('button', { name: 'Log in with password' }).click();
    await page.getByLabel('Password').fill('password');
    await page.waitForURL((u) => u.pathname === '/');
    await page.goto('/admin');
    await page.getByRole('heading', { name: 'Dashboard' }).waitFor();

    step('logging out of the admin leaves the member logged in');
    await page.getByRole('button', { name: 'Your account' }).click();
    await page.getByRole('button', { name: 'Log out' }).click();
    await page.getByRole('button', { name: 'Email me a code instead' }).waitFor();
    const who = await (await page.request.get('/api/v1/session', { headers: { Accept: 'application/json', Referer: page.url() } })).json();
    expect(who.user?.email === 'influencer@sandbox.test', 'the member is still there');

    step('a code instead of the password');
    await page.getByLabel('Email').fill('admin@sandbox.test');
    await page.getByRole('button', { name: 'Email me a code instead' }).click();
    await page.getByLabel('Code').waitFor();
    await shot(page, 'admin-login-code');
}
