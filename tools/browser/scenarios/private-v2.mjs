// Public profile (user decisions 2026-12-31): switched off, visitors find a blurred page that asks
// them to log in, members and brands still see everything; blocked, paused, suspended and cancelled
// ones are "currently not available"; nobody at all is a 404. Logging in from any of these pages,
// and from a public profile, opens a window over the page and stays on it. Reseed after.
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../..', import.meta.url));
const change = (set) =>
    execFileSync('/opt/plesk/php/8.5/bin/php', ['artisan', 'tinker', '--execute', `App\\Models\\User::query()->where('username', 'leo-eats')->first()->forceFill(${set})->save();`], {
        cwd: root, env: { ...process.env, DB_DATABASE: process.env.SANDBOX_DB ?? 'influencer_browser' }, encoding: 'utf8',
    });

export default async function ({ as, go, shot, step, expect, allow }) {
    allow(/403 GET .*\/(profiles|past)\/|404 GET .*nobody-at-all|422 POST .*auth\/login|status of 4(03|04|22)/);
    const mia = await as('influencer');
    step('Your profile: the switch saves at once');
    await go(mia, '/me/account');
    const on = mia.getByRole('switch', { name: 'Public profile' });
    await on.scrollIntoViewIfNeeded();
    expect(await on.isChecked(), 'public to begin with');
    await on.click();
    await mia.getByText('Saved').first().waitFor();
    await mia.waitForTimeout(400);
    await shot(mia, 'private-1-switch');
    await mia.reload();
    await mia.getByRole('switch', { name: 'Public profile' }).waitFor();
    expect(!(await mia.getByRole('switch', { name: 'Public profile' }).isChecked()), 'and stays off');

    step('a visitor finds a private profile, and nothing of hers');
    const guest = await as('guest');
    await go(guest, '/mia-travels');
    await guest.getByRole('heading', { name: 'This profile is private' }).waitFor();
    await guest.waitForTimeout(700);
    await shot(guest, 'private-2-visitor');
    const body = await guest.locator('body').innerHTML();
    expect(!/Mia Travels|mia_travels/.test(body), 'no name on the page');

    step('Log in opens a window over it, which stays on the page');
    await guest.getByRole('main').getByRole('button', { name: 'Log in' }).click();
    const box = guest.getByRole('dialog');
    await box.getByLabel('Email').waitFor();
    await guest.waitForTimeout(500);
    expect(new URL(guest.url()).pathname === '/mia-travels', 'still on the profile');
    await shot(guest, 'private-3-window');
    await box.getByLabel('Email').fill('brand@sandbox.test');
    await box.getByRole('button', { name: 'Continue' }).click();
    await box.getByRole('button', { name: 'Log in with password' }).click();
    await guest.waitForTimeout(400);
    await shot(guest, 'private-4-password');
    await box.getByLabel('Password').fill('wrong-one');
    await box.getByText('not correct').waitFor();
    await box.getByLabel('Password').fill('');
    await box.getByLabel('Password').fill('password');
    await guest.getByRole('heading', { name: 'Mia Travels' }).first().waitFor();
    await guest.getByRole('button', { name: 'Invite' }).first().waitFor();
    expect(new URL(guest.url()).pathname === '/mia-travels', 'and now sees it there');
    expect((await guest.getByRole('dialog').count()) === 0, 'the window is gone');
    await guest.waitForTimeout(400);
    await shot(guest, 'private-5-member');

    step('the same window from a public profile, its menu and its strip');
    const other = await as('guest');
    await go(other, '/harbour-kitchen');
    await other.getByRole('button', { name: 'Log in' }).filter({ visible: true }).first().click();
    await other.getByRole('dialog').getByLabel('Email').waitFor();
    await other.waitForTimeout(400);
    await shot(other, 'private-6-public');
    await other.keyboard.press('Escape');
    await other.getByRole('dialog').waitFor({ state: 'detached' });
    await other.getByRole('button', { name: /Collaborate with us/ }).first().click();
    await other.getByRole('dialog', { name: /Collaborate with/ }).getByRole('button', { name: 'Log in' }).click();
    await other.getByRole('dialog', { name: 'Log in' }).getByLabel('Email').waitFor();
    await other.getByRole('dialog').getByRole('button', { name: 'Request access' }).click();
    await other.waitForURL('**/access');

    step('paused, suspended: currently not available, to visitors and members');
    for (const [n, set] of ["['paused_at' => now()]", "['paused_at' => null, 'suspended_at' => now()]"].entries()) {
        change(set);
        for (const [who, page] of [['visitor', other], ['member', mia]]) {
            await go(page, '/leo-eats');
            await page.getByRole('heading', { name: 'This profile is currently not available' }).waitFor();
            await page.waitForTimeout(500);
            if (n === 0) await shot(page, `private-7-unavailable-${who}`);
        }
    }

    step('nobody at all: a plain 404');
    for (const [who, page] of [['visitor', other], ['member', mia]]) {
        const answer = await page.goto('/nobody-at-all');
        expect(answer.status() === 404, 'the page says 404');
        await page.getByRole('heading', { name: 'Page not found' }).waitFor();
        await page.waitForTimeout(500);
        await shot(page, `private-8-nobody-${who}`);
    }
    await other.getByRole('button', { name: 'To the home page' }).click();
    await other.waitForURL((u) => u.pathname === '/');
}
