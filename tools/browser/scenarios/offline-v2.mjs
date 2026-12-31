// Without internet (user decision 2026-12-25): what was loaded last can still
// be read, My Card always opens, and nothing stays after Log out.
//   bin/browse run offline-v2 --width mobile|desktop
export default async function ({ as, go, shot, step, expect, allow }) {
    allow(/ERR_INTERNET_DISCONNECTED|Failed to fetch|ERR_FAILED/);
    const mia = await as('influencer', { serviceWorkers: 'allow' });
    const net = mia.context();

    step('a member looks around; the app puts itself away');
    await go(mia, '/bookings');
    await go(mia, '/');
    const ready = () => mia.evaluate(async () => !!(await caches.match('/__shell')) && !!navigator.serviceWorker.controller);
    for (let i = 0; i < 40 && !(await ready()); i++) await mia.waitForTimeout(500);
    expect(await ready(), 'the page and its files are kept');
    await mia.waitForTimeout(2000);

    step('no internet, with the app open');
    await net.setOffline(true);
    await mia.getByRole('link', { name: 'Bookings' }).first().click();
    await mia.getByText('You’re offline', { exact: true }).waitFor({ timeout: 15_000 });
    expect(await mia.getByRole('heading', { name: /Upcoming/ }).count() > 0, 'the bookings are there');
    // The tab is there; the lists beside it that were never opened say so out of sight.
    await mia.waitForTimeout(800);
    const boxes = await Promise.all((await mia.getByText(/hasn’t been opened here/).all()).map((l) => l.boundingBox()));
    expect(boxes.every((b) => !b || b.x >= mia.viewportSize().width || b.x + b.width <= 0), 'a page that has its list is not missing');
    await shot(mia, 'offline-1-bookings');

    step('the app opened anew without internet: My Card, never opened before');
    await mia.goto('/card');
    await mia.getByRole('dialog', { name: 'My Card' }).getByText('MEMBER', { exact: false }).first().waitFor();
    await shot(mia, 'offline-2-card');
    await mia.goto('/');
    await mia.getByRole('heading').first().waitFor();
    await mia.waitForTimeout(700);
    await shot(mia, 'offline-3-home');

    step('a page that was never opened says so, and a tap that needs the server too');
    await mia.goto('/me/about');
    await mia.getByText(/hasn’t been opened here before/).waitFor();
    await shot(mia, 'offline-4-missing');

    step('the internet is back: the page loads by itself');
    await net.setOffline(false);
    await mia.getByText(/hasn’t been opened here before/).waitFor({ state: 'detached', timeout: 20_000 });
    await mia.getByText('You’re back online').waitFor({ timeout: 5000 }).catch(() => undefined);

    step('after Log out nothing of theirs stays');
    await go(mia, '/settings');
    await mia.getByRole('button', { name: 'Log out' }).first().click();
    await mia.waitForURL((url) => url.pathname === '/');
    await mia.getByRole('button', { name: 'Log in' }).first().waitFor();
    await mia.waitForTimeout(800);
    // A page of the app still asks to log in first.
    await mia.goto('/settings');
    await mia.waitForURL('**/login');
    const left = await mia.evaluate(async () => {
        const db = await new Promise((done) => { const r = indexedDB.open('offline', 1); r.onsuccess = () => done(r.result); });
        const count = (s) => new Promise((done) => { const r = db.transaction(s).objectStore(s).count(); r.onsuccess = () => done(r.result); });
        return { caches: await caches.keys(), answers: await count('answers'), owner: await count('owner') };
    });
    expect(left.caches.length === 0 && left.answers === 0 && left.owner === 0, `left behind: ${JSON.stringify(left)}`);
}
