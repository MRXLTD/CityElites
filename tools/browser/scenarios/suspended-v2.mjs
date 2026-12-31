// A suspended member (user decision 2026-12-25): the page that says so takes the
// place of whatever they had open, at every address; Get support is answered by
// email; they log out and in again. Let back in, the app opens by itself. Then a
// pause: logging in welcomes the member back once. Leaves the data as it was,
// with one support request more.
//   bin/browse run suspended-v2 --width mobile|tablet|desktop
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const LOG = new URL('../../../storage/logs/laravel.log', import.meta.url);
const root = fileURLToPath(new URL('../../..', import.meta.url));
/** Pauses a member, whatever they still have open (the page itself: leave-v2). */
const pause = (email) =>
    execFileSync('/opt/plesk/php/8.5/bin/php', ['artisan', 'tinker', '--execute', `App\\Models\\User::findByEmail('${email}')->forceFill(['paused_at' => now()])->save();`], {
        cwd: root,
        env: { ...process.env, DB_DATABASE: process.env.SANDBOX_DB ?? 'influencer_browser' },
        encoding: 'utf8',
    });
const SUSPENDED = { name: 'Card deactivated' };

export default async function ({ as, go, shot, step, expect, allow }) {
    // What a suspended member's app still asks for is refused, and the console mentions it.
    allow(/403 (GET|POST) .*\/api\/v1\/|status of 403/);
    const logIn = async (page, email) => {
        await go(page, '/login');
        await page.getByLabel('Email').fill(email);
        await page.getByRole('button', { name: 'Continue' }).click();
        await page.getByRole('button', { name: 'Log in with password' }).click();
        await page.getByLabel('Password').fill('password');
    };
    const switchSuspension = async (page, button) => {
        await go(page, '/admin/users?q=mia');
        await page.getByRole('link', { name: 'Edit' }).first().click();
        await page.getByRole('button', { name: button, exact: true }).click();
        await page.getByText(button === 'Suspend' ? 'Account suspended.' : 'Account unsuspended.').waitFor();
    };

    step('suspended while the Inbox is open: the page takes its place');
    const mia = await as('influencer');
    mia.setDefaultTimeout(8_000);
    // The pages ask again now and then: the clock is moved on instead of waited for.
    await mia.clock.install();
    await go(mia, '/inbox');
    await mia.getByRole('heading', { name: /Messages|Inbox/ }).first().waitFor();
    const admin = await as('admin');
    admin.setDefaultTimeout(8_000);
    await switchSuspension(admin, 'Suspend');
    await shot(admin, 'susp-0-admin', { full: true });
    await mia.clock.fastForward(25_000);
    await mia.getByRole('heading', SUSPENDED).waitFor();
    await mia.waitForTimeout(500);
    await shot(mia, 'susp-1-page');
    expect((await mia.getByRole('navigation').count()) === 0, 'no menu is left');
    expect((await mia.getByRole('button').allInnerTexts()).join().toLowerCase() === 'log out,get support', 'Log out comes first, then Get support, and nothing else');
    for (const path of ['/', '/inbox', '/me/support', '/card', '/harbour-kitchen']) {
        await go(mia, path);
        await mia.getByRole('heading', SUSPENDED).waitFor();
    }

    step('Get support: a message, answered by email');
    await mia.getByRole('button', { name: 'Get support' }).click();
    const field = mia.getByLabel('How can we help?');
    await field.waitFor();
    expect(await field.evaluate((el) => document.activeElement === el), 'the cursor is in the message');
    expect(await mia.getByRole('button', { name: 'Send' }).isDisabled(), 'nothing to send yet');
    await field.fill('Why was I suspended? I was at every visit.');
    await shot(mia, 'susp-2-write');
    await mia.getByRole('button', { name: 'Send' }).click();
    await mia.getByRole('heading', { name: 'Message sent' }).waitFor();
    await shot(mia, 'susp-3-sent');
    await mia.getByRole('button', { name: 'Done' }).click();
    await mia.getByRole('heading', SUSPENDED).waitFor();

    step('the admin answers by email');
    await go(admin, '/admin/inbox');
    await admin.locator('tbody').getByRole('link', { name: 'Open' }).first().click();
    await admin.getByText('This member is suspended').waitFor();
    await shot(admin, 'susp-4-ticket', { full: true });
    await admin.getByPlaceholder(/gets it by email/).fill('It was a mistake on our side, sorry.');
    await admin.getByRole('button', { name: 'Send' }).click();
    await admin.getByText('Answer emailed.').waitFor();
    expect(readFileSync(LOG, 'utf8').slice(-60_000).includes('Reply to this email to carry on the conversation.'), 'the whole answer went out by email');

    step('they log out, and in again');
    await mia.getByRole('button', { name: 'Log out' }).click();
    await mia.getByRole('button', { name: 'Request membership' }).first().waitFor();
    expect(new URL(mia.url()).pathname === '/', 'Log out leads to the site’s Home');
    await logIn(mia, 'influencer@sandbox.test');
    await mia.getByRole('heading', SUSPENDED).waitFor();

    step('let back in: the app opens by itself');
    await switchSuspension(admin, 'Let them back in');
    await mia.clock.fastForward(61_000);
    await mia.getByRole('heading', { name: /Hello/ }).waitFor();

    step('a pause, and welcome back');
    for (const [email, who, body, home] of [
        ['influencer@sandbox.test', 'creator', 'brands can find you in the Club', /Hello/],
        ['brand@sandbox.test', 'brand', 'creators can see your invitations', /^Harbour Kitchen$/],
    ]) {
        pause(email);
        const back = await as('guest');
        back.setDefaultTimeout(8_000);
        await logIn(back, email);
        await back.getByRole('heading', { name: 'Welcome back', exact: true }).waitFor();
        await back.getByText(body).waitFor();
        await back.waitForTimeout(500);
        await shot(back, `susp-5-welcome-back-${who}`);
        await back.reload();
        await back.getByRole('button', { name: 'Continue' }).click();
        await back.getByRole('heading', { name: home }).first().waitFor();
        await back.reload();
        await back.getByRole('heading', { name: home }).first().waitFor();
        expect((await back.getByRole('heading', { name: /Welcome back/ }).count()) === 0, 'only once');
    }
}
