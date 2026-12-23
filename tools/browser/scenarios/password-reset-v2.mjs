// Forgot password: the emailed code (a wrong one first) or the emailed link,
// then a new password, which signs in at once. Reseed after (it changes the
// passwords of Mia and Leo).
import { readFileSync } from 'node:fs';

const LOG = new URL('../../../storage/logs/laravel.log', import.meta.url);
const lastMail = () => {
    const log = readFileSync(LOG, 'utf8');
    const codes = [...log.matchAll(/Subject: (\d{6}) is your [^\n]*/g)];
    const links = [...log.matchAll(/\/password\/reset\/([A-Za-z0-9]{40,})/g)];
    return { code: codes.at(-1)?.[1], token: links.at(-1)?.[1] };
};
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

export default async function ({ as, shot, step, expect, allow }) {
    allow(/422 POST .*\/auth\/reset-password\/code|status of 422/);
    const page = await as('guest');
    step('ask for a code');
    await page.goto('/password/forgot');
    await page.getByLabel('Email').fill('influencer@sandbox.test');
    await shot(page, 'reset-1-email');
    await page.getByRole('button', { name: 'Send code' }).click();
    await page.getByRole('heading', { name: 'Check your email' }).waitFor();
    await sleep(500);
    const { code } = lastMail();
    expect(code, 'a code was emailed');

    step('a wrong code');
    await page.getByLabel('6-digit reset code').pressSequentially(code === '000000' ? '111111' : '000000');
    await page.getByText('That code is not right or has expired.').waitFor();
    await sleep(400);
    await shot(page, 'reset-2-wrong');

    step('the right code, a new password, signed in');
    await page.getByLabel('6-digit reset code').pressSequentially(code);
    await page.getByRole('heading', { name: 'New password' }).waitFor();
    await page.getByLabel('New password').fill('N3w-passw0rd!');
    await page.getByLabel('Repeat password').fill('N3w-passw0rd!');
    await sleep(400);
    await shot(page, 'reset-3-new-password');
    await page.getByRole('button', { name: 'Save and log in' }).click();
    await page.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await shot(page, 'reset-4-home');

    step('the emailed link does the same');
    const asker = await as('guest');
    await asker.goto('/password/forgot');
    await asker.getByLabel('Email').fill('influencer2@sandbox.test');
    await asker.getByRole('button', { name: 'Send code' }).click();
    await asker.getByRole('heading', { name: 'Check your email' }).waitFor();
    await sleep(500);
    const { token } = lastMail();
    expect(token, 'the email carries a link');
    const other = await as('guest');
    await other.goto('/password/reset/' + token + '?email=influencer2%40sandbox.test');
    await other.getByLabel('New password').fill('N3w-passw0rd!');
    await other.getByLabel('Repeat password').fill('N3w-passw0rd!');
    await other.getByRole('button', { name: 'Save and log in' }).click();
    await other.getByRole('heading', { name: /Hello, Leo/ }).waitFor();
}
