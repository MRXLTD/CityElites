// Your plan in the iPhone app's drawer (user decision 2026-12-31): the address the
// app asks for logs in, and the page stands alone, without the menu and without Back.
// Paying leads back to it. Reseed after.
//   bin/browse run drawer-v2 --width mobile
export default async function ({ as, go, shot, step, expect, allow }) {
    // The second try with the same address.
    allow(/422 POST .*login-link|status of 422/);
    step('the app asks for the address');
    const app = await as('brand');
    await go(app, '/settings');
    const url = await app.evaluate(async () => {
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]);
        const answer = await fetch('/api/v1/house/plan/website', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify({ drawer: true }) });
        return (await answer.json()).url;
    });
    expect(/\/login\/link\/\w+\?to=%2Fsettings%2Fplan&drawer=1$/.test(url), `an address that logs in: ${url}`);

    step('it opens the plans, logged in and alone');
    const drawer = await as('guest');
    drawer.setDefaultTimeout(8_000);
    await drawer.goto(url);
    await drawer.waitForURL((u) => u.pathname === '/settings/plan');
    const alone = async () => {
        await drawer.getByRole('heading', { name: 'Your plan', level: 1 }).waitFor();
        await drawer.getByRole('button', { name: /^(Choose|Change to) P/ }).first().waitFor();
        expect((await drawer.getByRole('navigation').count()) === 0, 'no menu');
        expect((await drawer.getByRole('button', { name: 'Back', exact: true }).count()) === 0, 'no way back: the app has the X');
    };
    await alone();
    await drawer.waitForTimeout(700);
    await shot(drawer, 'drawer-1-plan', { full: true });

    step('paying leads back to it');
    await drawer.getByRole('button', { name: 'Choose Plus' }).click();
    await drawer.getByText('You’re on Plus now').waitFor();
    await alone();
    await shot(drawer, 'drawer-2-paid', { full: true });

    step('the address works once');
    const late = await as('guest');
    await late.goto(url);
    await late.getByRole('button', { name: 'Back to log in' }).waitFor();
}
