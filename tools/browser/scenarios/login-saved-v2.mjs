// A login saved on the device signs in with one look (2026-12-24): the email
// step also has a real password field, out of sight, which the device fills in
// together with the email. Filled as password managers do: both values at once,
// each with a plain input event.
const fill = (page, email, password) =>
    page.evaluate((values) => {
        const set = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set;
        for (const [name, value] of Object.entries(values)) {
            const field = document.querySelector(`form input[name=${name}]`);
            set.call(field, value);
            field.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }, { password, email });

export default async function ({ as, shot, step, expect, allow }) {
    allow(/422 POST .*\/auth\/login|status of 422/);

    step('tap the email, choose the saved login: signed in, no second step');
    const mia = await as('guest');
    await mia.goto('/login');
    const secret = mia.locator('form input[name=password]');
    const field = await secret.evaluate((el) => ({ seen: getComputedStyle(el.closest('.absolute')).opacity !== '0', width: el.offsetWidth, order: el.tabIndex, hidden: !!el.closest('[hidden], [aria-hidden=true]') }));
    expect(!field.seen, 'only the email is seen');
    expect(field.width > 100 && field.order === 0 && !field.hidden, `the password field is a real one, or iPhones would not fill it in (${JSON.stringify(field)})`);
    await shot(mia, 'saved-0-email');
    await mia.getByLabel('Email').click();
    await fill(mia, 'influencer@sandbox.test', 'password');
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();

    step('an outdated one says so, and Continue offers a code or the password');
    const old = await as('guest');
    await old.goto('/login');
    await old.getByLabel('Email').click();
    await fill(old, 'influencer2@sandbox.test', 'an old password');
    await old.getByRole('alert').waitFor();
    await shot(old, 'saved-1-outdated');
    await old.getByRole('button', { name: 'Continue' }).click();
    await old.getByRole('button', { name: 'Receive a code' }).waitFor();
    await old.getByRole('button', { name: 'Log in with password' }).click();
    await old.getByRole('heading', { name: 'Enter your password' }).waitFor();
    expect((await old.getByRole('alert').count()) === 0, 'the old refusal is gone');

    step('filled in by the browser as the page opens: nothing happens before Continue');
    const desk = await as('guest');
    await desk.goto('/login');
    await desk.getByLabel('Email').waitFor();
    await fill(desk, 'influencer2@sandbox.test', 'password');
    await desk.waitForTimeout(700);
    expect(new URL(desk.url()).pathname === '/login', 'still on the login');
    await desk.getByRole('button', { name: 'Continue' }).click();
    await desk.getByRole('heading', { name: /Hello, Leo/ }).waitFor();

    step('typing an email still leads to the choice');
    const typed = await as('guest');
    await typed.goto('/login');
    await typed.getByLabel('Email').pressSequentially('influencer@sandbox.test');
    await typed.keyboard.press('Enter');
    await typed.getByRole('button', { name: 'Receive a code' }).waitFor();
}
