// App settings: a tick for Email and one for Push for each kind of notice, kept by the
// account; "Turn these emails off" from an email, without a login; a page that
// breaks says so and is reported to the admin.
//   bin/browse run notices-v2 --width mobile|tablet|desktop
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../..', import.meta.url));
/** A link as it stands in an email to `email`. */
const offLink = (email, kind) =>
    execFileSync('/opt/plesk/php/8.5/bin/php', ['artisan', 'tinker', '--execute', `echo App\\Domain\\Notices\\EmailSwitch::url(App\\Models\\User::findByEmail('${email}'), '${kind}');`], {
        cwd: root,
        env: { ...process.env, DB_DATABASE: process.env.SANDBOX_DB ?? 'influencer_browser', APP_URL: process.env.SANDBOX_URL ?? 'http://127.0.0.1:8765' },
        encoding: 'utf8',
    }).trim().replace(/^https?:\/\/[^/]+/, '');

export default async function ({ as, go, shot, step, expect, allow }) {
    for (const [who, kinds] of [['influencer', 7], ['brand', 5]]) {
        step(`${who}: every kind has its two ticks`);
        const page = await as(who);
        await go(page, '/settings/app');
        const switches = page.getByRole('checkbox', { name: /: (Email|Push)$/ });
        await switches.first().waitFor();
        expect((await switches.count()) === kinds * 2, `${who} has ${kinds} kinds: ${await switches.count()}`);
        // In one line each: no switch is pushed out of the page, and the heads stand over their columns.
        const lines = await page.evaluate(() => {
            const wide = document.documentElement.clientWidth;
            const all = [...document.querySelectorAll('[role=checkbox]')].map((s) => s.getBoundingClientRect());
            return { over: all.filter((r) => r.right > wide - 16).length, columns: new Set(all.map((r) => Math.round(r.left))).size };
        });
        expect(lines.over === 0 && lines.columns === 2, `two straight columns inside the page: ${JSON.stringify(lines)}`);
        await switches.last().scrollIntoViewIfNeeded();
        await shot(page, `${who}-switches`);

        const email = page.getByRole('checkbox', { name: 'Reminders: Email' });
        const push = page.getByRole('checkbox', { name: 'Messages: Push' });
        const was = [await email.getAttribute('aria-checked'), await push.getAttribute('aria-checked')];
        // Two at once: both are kept.
        await page.evaluate(() => ['Reminders: Email', 'Messages: Push'].forEach((name) => document.querySelector(`[role=checkbox][aria-label="${name}"]`).click()));
        await page.waitForTimeout(1200);
        await page.reload();
        await email.waitFor();
        expect((await email.getAttribute('aria-checked')) !== was[0], 'the first switch was saved');
        expect((await push.getAttribute('aria-checked')) !== was[1], 'the second one too');
        await email.click();
        await push.click();
        await page.waitForTimeout(1200);
    }

    step('An email’s link turns its kind off without a login');
    const guest = await as('guest');
    await go(guest, offLink('influencer2@sandbox.test', 'requests'));
    await guest.getByRole('heading', { name: 'Turn these emails off?' }).waitFor();
    await shot(guest, 'emails-off');
    await guest.getByRole('button', { name: 'Turn them off' }).click();
    await guest.getByRole('heading', { name: 'Turned off' }).waitFor();
    await shot(guest, 'emails-off-done');
    const leo = await as('influencer2');
    await go(leo, '/settings/app');
    const off = leo.getByRole('checkbox', { name: 'Requests and answers: Email' });
    await off.waitFor();
    expect((await off.getAttribute('aria-checked')) === 'false', 'the switch in App settings is off');
    await off.click();
    await leo.waitForTimeout(800);

    step('A link somebody changed does nothing');
    await go(guest, '/emails/off?member=MAAAA&kind=requests&signature=' + 'a'.repeat(32));
    // The answer is a refusal, which the browser's console mentions.
    allow(/422/);
    await guest.getByRole('button', { name: 'Turn them off' }).click();
    await guest.getByText('This link does not work').waitFor();
    await shot(guest, 'emails-off-invalid');
}
