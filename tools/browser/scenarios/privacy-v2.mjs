// Privacy & security (user decision 2026-12-25), the same page for creators and
// brands: a password (with the old one, or a code by email), the places one is
// logged in at, who sees the profile, the member's own data as a file, and the
// terms and the privacy policy, which the site's footer links too. Reseed after.
//   bin/browse run privacy-v2 --width mobile|desktop
import { readFileSync } from 'node:fs';

const LOG = new URL('../../../storage/logs/laravel.log', import.meta.url);
const last = (re) => [...readFileSync(LOG, 'utf8').matchAll(re)].at(-1)?.[1];

export default async function ({ as, go, shot, step, expect, allow }) {
    // A wrong password, and a profile guests may not see, are refused on purpose.
    allow(/422 PUT .*\/account\/password|status of 422|404 GET .*\/profiles\/mia-travels|status of 404/);
    const settled = (page) => page.waitForTimeout(500);

    step('the settings, in their order');
    const mia = await as('influencer');
    mia.setDefaultTimeout(8_000);
    const rows = async (page) => (await page.getByRole('main').getByRole('button').allInnerTexts()).map((x) => x.trim()).filter((x) => x && !/log out/i.test(x));
    await go(mia, '/settings');
    await mia.getByRole('button', { name: 'Privacy & security' }).waitFor();
    expect((await rows(mia)).join() === 'Your profile,Card settings,App settings,Privacy & security,Member support', `the creator's settings (${await rows(mia)})`);
    const brand = await as('brand');
    brand.setDefaultTimeout(8_000);
    await go(brand, '/settings');
    await brand.getByRole('button', { name: 'Privacy & security' }).waitFor();
    // The first row says which brand it is.
    expect((await rows(brand)).slice(1).join() === 'Your profile,Manage team,Manage locations,Your plan,App settings,Privacy & security,Support', `the brand's settings (${await rows(brand)})`);
    await shot(brand, 'privacy-1-settings');

    step('a second browser is logged in, and out again');
    const other = await as('influencer');
    await other.context().clearCookies();
    await go(other, '/login');
    await other.getByLabel('Email').fill('influencer@sandbox.test');
    await other.getByRole('button', { name: 'Continue' }).click();
    await other.getByRole('button', { name: 'Log in with password' }).click();
    await other.getByLabel('Password').fill('password');
    await other.getByRole('heading', { name: /Hello/ }).waitFor();
    await mia.getByRole('button', { name: 'Privacy & security' }).click();
    await mia.getByText('This device').waitFor();
    await settled(mia);
    await shot(mia, 'privacy-2-page', { full: true });
    const outs = mia.getByRole('button', { name: /^Log out Chrome/ });
    expect((await outs.count()) >= 1, 'the other browser is there');
    await mia.getByRole('button', { name: 'Log out everywhere else' }).click();
    await mia.getByText('Logged out').waitFor();
    await outs.first().waitFor({ state: 'detached' });
    await go(other, '/');
    await other.getByRole('button', { name: 'Request membership' }).first().waitFor();

    step('a new password');
    await mia.getByRole('button', { name: 'Change password' }).click();
    await mia.getByLabel('Current password').fill('nonsense');
    await mia.getByLabel('New password', { exact: true }).fill('another-Secret-1');
    await mia.getByLabel('Repeat password').fill('another-Secret-1');
    await mia.getByRole('button', { name: 'Save password' }).click();
    await mia.getByText('That password is not right.').waitFor();
    await settled(mia);
    await shot(mia, 'privacy-3-wrong');
    await mia.getByRole('button', { name: 'I don’t know it' }).click();
    await mia.getByText(/We sent a 6-digit code/).waitFor();
    const code = last(/(\d{6}) is your [^\n]*code/g);
    expect(code, 'a code was logged');
    await mia.getByLabel('Login code').fill(code);
    await settled(mia);
    await shot(mia, 'privacy-4-code');
    await mia.getByRole('button', { name: 'Save password' }).click();
    await mia.getByText('Password saved.').waitFor();
    await mia.getByRole('dialog').waitFor({ state: 'detached' });

    step('the profile for members only');
    const guest = await as('guest');
    guest.setDefaultTimeout(8_000);
    await go(guest, '/mia-travels');
    await guest.getByRole('heading', { name: 'Mia Travels' }).waitFor();
    await mia.getByRole('switch', { name: 'Show my profile to everyone' }).click();
    await mia.getByText('Saved').first().waitFor();
    await go(guest, '/mia-travels');
    await guest.getByText('Nobody here').waitFor();
    await shot(guest, 'privacy-5-hidden');
    await go(brand, '/mia-travels');
    await brand.getByRole('heading', { name: 'Mia Travels' }).first().waitFor();
    await mia.getByRole('switch', { name: 'Show my profile to everyone' }).click();

    step('my data as a file');
    const [file] = await Promise.all([mia.waitForEvent('download'), mia.getByRole('button', { name: 'Download my data' }).click()]);
    expect(/\.zip$/.test(file.suggestedFilename()), `a file (${file.suggestedFilename()})`);

    step('the terms and the privacy policy');
    await mia.getByRole('button', { name: 'Terms of service' }).click();
    await mia.waitForURL('**/terms');
    await mia.getByRole('heading', { name: 'Terms of service', level: 1 }).waitFor();
    await mia.getByRole('heading', { name: /Who we are/ }).waitFor();
    await settled(mia);
    await shot(mia, 'privacy-6-terms');
    await go(guest, '/');
    await guest.getByRole('contentinfo').getByRole('link', { name: 'Privacy policy' }).click();
    await guest.waitForURL('**/privacy');
    await guest.getByRole('heading', { name: 'Privacy policy', level: 1 }).waitFor();
    await settled(guest);
    await shot(guest, 'privacy-7-policy', { full: true });
    await guest.getByRole('contentinfo').getByText(/14174587/).waitFor();
}
