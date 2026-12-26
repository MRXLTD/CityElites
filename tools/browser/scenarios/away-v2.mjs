// The server answers with an error: "We'll be right back" with Try again, and
// the page asks again by itself, less and less often (user decision
// 2026-12-25). It used to show an empty Home and ask 15 times a second.
//   bin/browse run away-v2 --width mobile|desktop
export default async function ({ as, shot, step, expect, allow }) {
    allow(/500/);
    for (const [who, page] of [['a member', await as('influencer')], ['a guest', await as('guest')]]) {
        step(`${who} at the front door while the server is down`);
        let asked = 0;
        let down = true;
        await page.route('**/api/v1/session', (route) => {
            asked++;
            return down ? route.fulfill({ status: 500, contentType: 'application/json', body: '{"message":"Server Error"}' }) : route.continue();
        });
        await page.goto('/');
        await page.getByRole('heading', { name: 'We’ll be right back' }).waitFor();
        await page.waitForTimeout(2000);
        expect(asked <= 2, `asked ${asked} times in two seconds`);
        await shot(page, `away-${who === 'a guest' ? 'guest' : 'member'}`);
        await page.waitForTimeout(8500);
        expect(asked >= 2 && asked <= 5, `asked ${asked} times in ten seconds`);
        expect(await page.getByRole('heading', { name: 'We’ll be right back' }).isVisible(), 'the page stays while it asks');

        step('it answers again: Try again opens the app');
        down = false;
        await page.getByRole('button', { name: /Try(ing)? again/ }).click({ timeout: 4000 }).catch(() => undefined);
        await page.getByRole('heading', { name: 'We’ll be right back' }).waitFor({ state: 'detached' });
        await page.unrouteAll({ behavior: 'wait' });
    }
}
