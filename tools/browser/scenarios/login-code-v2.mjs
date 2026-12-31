// Passwordless login: the email step, the emailed 6-digit code (typed digit
// by digit, signs in by itself), a wrong code, and the one-time sign-in link.
// The sandbox writes mail to storage/logs/laravel.log. Reseed after.
import { readFileSync } from 'node:fs';

const LOG = new URL('../../../storage/logs/laravel.log', import.meta.url);
const lastMail = () => {
    const log = readFileSync(LOG, 'utf8');
    const codes = [...log.matchAll(/Subject: (\d{6}) is your /g)];
    const links = [...log.matchAll(/\/login\/link\/([A-Za-z0-9]{48})/g)];
    return { code: codes.at(-1)?.[1], token: links.at(-1)?.[1] };
};
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

export default async function ({ as, shot, step, expect, allow }) {
    allow(/422 POST .*\/auth\/(login-code\/verify|login-link)|status of 422/);
    const page = await as('guest');
    step('email step');
    await page.goto('/login');
    await page.getByLabel('Email').fill('influencer@sandbox.test');
    await shot(page, 'code-1-email');
    const before = lastMail().code;
    await page.getByRole('button', { name: 'Continue' }).click();
    await shot(page, 'code-1b-choose');
    await page.getByRole('button', { name: 'Receive a code' }).click();
    await page.getByRole('heading', { name: 'Check your email' }).waitFor();
    await sleep(500);
    const { code } = lastMail();
    expect(code && code !== before, 'a new code was emailed');

    step('a wrong code shakes and clears');
    const wrong = code === '000000' ? '111111' : '000000';
    const input = page.getByLabel('Login code');
    await input.pressSequentially(wrong.slice(0, 3));
    await shot(page, 'code-2-typing');
    await input.pressSequentially(wrong.slice(3));
    await page.getByText('That code is not right or has expired.').waitFor();
    await sleep(400);
    await shot(page, 'code-3-wrong');

    step('the right code signs in by itself');
    await page.getByLabel('Login code').pressSequentially(code);
    await page.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await shot(page, 'code-4-home');

    step('password step');
    const other = await as('guest');
    await other.goto('/login');
    await other.getByLabel('Email').fill('influencer2@sandbox.test');
    const mailsBefore = lastMail().code;
    // The password choice sends no code (user decision 2026-12-18).
    await other.getByRole('button', { name: 'Continue' }).click();
    await other.getByRole('button', { name: 'Log in with password' }).click();
    await other.getByRole('heading', { name: 'Enter your password' }).waitFor();
    await sleep(500);
    if (lastMail().code !== mailsBefore) throw new Error('choosing the password sent a code');
    await shot(other, 'code-5-password');

    step('without a password the code comes at once, and no password is offered');
    const fresh = await as('guest');
    await fresh.goto('/login');
    await fresh.getByLabel('Email').fill('new@sandbox.test');
    const mails = lastMail().code;
    await fresh.getByRole('button', { name: 'Continue' }).click();
    await fresh.getByRole('heading', { name: 'Check your email' }).waitFor();
    await sleep(500);
    expect(lastMail().code !== mails, 'the code was sent without a choice');
    expect((await fresh.getByRole('button', { name: 'Log in with password' }).count()) === 0, 'no password to log in with');
    await shot(fresh, 'code-5b-no-password');
    await fresh.getByLabel('Login code').pressSequentially(lastMail().code);
    await fresh.getByRole('heading', { name: 'Create a password' }).waitFor();

    step('the emailed link signs in on the web');
    const asker = await as('guest');
    await asker.goto('/login');
    await asker.getByLabel('Email').fill('influencer2@sandbox.test');
    await asker.getByRole('button', { name: 'Continue' }).click();
    await asker.getByRole('button', { name: 'Receive a code' }).click();
    await asker.getByRole('heading', { name: 'Check your email' }).waitFor();
    await sleep(500);
    const { token } = lastMail();
    expect(token, 'the email carries a sign-in link');
    const third = await as('guest');
    await third.goto('/login/link/' + token);
    await third.getByRole('heading', { name: /Hello, Leo/ }).waitFor();
    await shot(third, 'code-6-link-home');

    step('a used link says so');
    const fourth = await as('guest');
    await fourth.goto('/login/link/' + token);
    await fourth.getByText('This link has been used or has expired.').waitFor();
    await shot(fourth, 'code-7-link-used');
}
