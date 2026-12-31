// The look (mode + accent) belongs to the account: a member sees theirs from
// the first paint, signing out brings back the default look, and the browser
// keeps nothing for the next person. Changes Mia's saved look, then restores it.
//   bin/browse run appearance-v2 --width mobile|desktop
export default async function ({ as, go, shot, step, expect }) {
    const page = await as('guest');
    const nav = (name) => page.getByRole('link', { name, exact: true }).filter({ visible: true }).first();
    const look = () =>
        page.evaluate(() => ({
            theme: document.documentElement.dataset.theme,
            action: getComputedStyle(document.documentElement).getPropertyValue('--ch-color-action').trim(),
            stored: Object.keys(localStorage).filter((k) => k.startsWith('collabhub.appearance')),
        }));
    const save = (body) =>
        page.evaluate(
            (body) =>
                fetch('/sanctum/csrf-cookie').then(() =>
                    fetch('/api/v1/me/preferences', {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]) },
                        body: JSON.stringify(body),
                    }).then((r) => r.status),
                ),
            body,
        );
    // Lands on Home, or back where she logged out from (Me).
    const logIn = async (landing = page.getByRole('heading', { name: /Hello, Mia/ })) => {
        await page.getByLabel('Email').fill('influencer@sandbox.test');
        await page.getByRole('button', { name: 'Continue' }).click();
        await page.getByRole('button', { name: 'Log in with password' }).click();
        await page.getByLabel('Password').fill('password'); // signs in by itself, as a saved password
        await landing.waitFor();
        await page.waitForTimeout(300);
    };

    step('a guest sees the default look');
    // A browser that ran an older build still holds the last member's look: it is forgotten.
    await go(page, '/login');
    await page.evaluate(() => localStorage.setItem('collabhub.appearance.v3', JSON.stringify({ mode: 'light', accent: 'pink', pinned: null })));
    await page.reload();
    await page.getByLabel('Email').waitFor();
    const plain = await look();
    expect(plain.theme === 'rawtracks', `guest theme is ${plain.theme}`);
    expect(plain.stored.length === 0, `old stored look forgotten: ${plain.stored}`);

    step('Mia signs in and picks light + purple');
    await logIn();
    const before = await page.evaluate(() =>
        fetch('/api/v1/session', { headers: { Accept: 'application/json' } })
            .then((r) => r.json())
            .then((j) => ({ theme_mode: j.user.theme_mode, accent_color: j.user.accent_color })),
    );
    expect((await save({ theme_mode: 'light', accent_color: 'purple' })) === 200, 'look saved');

    step('a reload is hers from the first paint');
    const html = await page.evaluate(() => fetch('/').then((r) => r.text()));
    expect(html.includes('data-mode="light" data-accent="purple"'), 'the page carries her look');
    await page.reload();
    await page.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await page.waitForTimeout(300);
    const hers = await look();
    expect(hers.theme === 'rawtracks-light', `member theme is ${hers.theme}`);
    expect(hers.action !== plain.action, `member accent ${hers.action} differs from the default ${plain.action}`);
    expect(hers.stored.length === 0, 'nothing kept in the browser');
    await shot(page, 'appearance-1-member');

    step('logging out brings back the default look');
    await page.goto('/settings');
    await page.getByRole('button', { name: 'Log out' }).click();
    // Log out leads to the site's Home, from every page (user decision 2026-12-31).
    await page.waitForURL((url) => url.pathname === '/');
    await page.getByRole('button', { name: 'Log in' }).first().waitFor();
    await page.waitForTimeout(300);
    const out = await look();
    expect(out.theme === plain.theme && out.action === plain.action, `after logout: ${out.theme} ${out.action}`);
    await shot(page, 'appearance-2-logged-out');

    step('a guest reload stays on the default look');
    await page.reload();
    await page.getByRole('button', { name: 'Log in' }).first().waitFor();
    const again = await look();
    expect(again.theme === plain.theme && again.action === plain.action, `guest reload: ${again.theme} ${again.action}`);
    expect(!(await page.content()).includes('name="appearance"'), 'a guest page carries no look');

    step('signing in again brings her look back without a reload');
    await page.getByRole('button', { name: 'Log in' }).first().click();
    await logIn(page.getByRole('heading', { name: /Hello, Mia|Settings|^Me$/ }).first());
    const back = await look();
    expect(back.theme === hers.theme && back.action === hers.action, `signed in again: ${back.theme} ${back.action}`);

    expect((await save(before)) === 200, 'her look restored');
}
