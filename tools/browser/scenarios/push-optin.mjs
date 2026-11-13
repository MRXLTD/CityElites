// Web push opt-in UI: the dashboard prompt (permission still "default"),
// then the App Settings toggle with permission granted. Headless Chromium
// has no push service, so subscribe() can't be exercised there — this
// checks the UI states, the push-only worker registration, and that
// the legacy-SW cleanup leaves that worker alone. Real delivery needs a
// real device (Admin → user → Send Test Notification).
export default async function ({ as, go, shot, step, expect }) {
    // Headless Chromium reports Notification.permission as "denied";
    // simulate a user who hasn't decided yet for the prompt checks.
    const fresh = await as('influencer');
    await fresh.addInitScript(() => {
        Object.defineProperty(Notification, 'permission', { get: () => 'default' });
    });

    step('dashboard shows the one-time prompt while permission is "default"');
    await go(fresh, '/dashboard');
    const prompt = fresh.locator('#push-prompt-card');
    await prompt.scrollIntoViewIfNeeded();
    expect(await prompt.isVisible(), 'push prompt card visible');
    expect(await prompt.locator('[data-push-mode="ask"]').isVisible(), 'ask-mode copy visible');
    await shot(fresh, 'push-prompt');

    step('"Not Now" hides it for good on this device');
    await prompt.locator('[data-push-dismiss]').filter({ visible: true }).click();
    expect(!(await prompt.isVisible()), 'prompt hidden after Not Now');
    await go(fresh, '/dashboard');
    expect(!(await fresh.locator('#push-prompt-card').isVisible()), 'prompt stays hidden');

    const page = await as('influencer');

    step('App Settings shows the per-device toggle');
    await page.context().grantPermissions(['notifications']);
    await go(page, '/app-settings');
    const row = page.locator('#pref-push-row');
    await row.scrollIntoViewIfNeeded();
    expect(await row.isVisible(), 'push toggle row visible');
    await shot(page, 'push-settings');

    // Headless Chromium has no push service (subscribe() logs a Chrome
    // console error), so register the worker the way app-push.js does —
    // through the patched register() that the legacy cleanup allows.
    step('the push worker registers through the cleanup allowlist');
    const scope = await page.evaluate(async () => {
        await navigator.serviceWorker.register(window.APP_PUSH_SW_PATH, { scope: '/' });
        await navigator.serviceWorker.ready;
        const reg = await navigator.serviceWorker.getRegistration('/');
        const worker = reg && (reg.active || reg.waiting || reg.installing);
        return worker ? new URL(worker.scriptURL).pathname : null;
    });
    expect(scope === '/push-sw.js', 'push worker registered (got ' + scope + ')');

    step('a navigation keeps the push worker (legacy cleanup spares it)');
    await go(page, '/dashboard');
    await page.waitForTimeout(1000);
    const still = await page.evaluate(async () => !!(await navigator.serviceWorker.getRegistration('/')));
    expect(still, 'push worker still registered after navigation');
}
