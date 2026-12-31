// Discover on phones: drawing the list down opens the large map and drawing it up closes it, each with
// a swipe that begins once the page rests at its top (user decision 2026-12-31).
export default async function ({ as, step, expect }) {
    const p = await as('influencer');
    await p.goto('/discover');
    await p.getByRole('button', { name: 'Open the map' }).waitFor();
    await p.waitForTimeout(800);
    // A finger on the list, by hand: down at `y`, moved by `dy`, let go.
    const draw = (dy) => p.evaluate(async (way) => {
        const on = document.querySelector('button[aria-label="Open the map"], button[aria-label="Close the map"]');
        const y = on.getBoundingClientRect().y + 10;
        const send = (type, at) => {
            const t = new Touch({ identifier: 1, target: on, clientX: 200, clientY: at });
            on.dispatchEvent(new TouchEvent(type, { bubbles: true, cancelable: true, touches: type === 'touchend' ? [] : [t], changedTouches: [t] }));
        };
        send('touchstart', y);
        for (let i = 1; i <= 8; i++) { send('touchmove', y + (way * i) / 8); await new Promise((r) => setTimeout(r, 16)); }
        send('touchend', y + way);
        await new Promise((r) => setTimeout(r, 500));
    }, dy);
    const isOpen = () => p.getByRole('button', { name: 'Close the map' }).count().then((n) => n > 0);

    step('right after the page came back to its top nothing opens');
    await p.evaluate(async () => { window.scrollTo(0, 300); await new Promise((r) => setTimeout(r, 200)); window.scrollTo(0, 0); await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))); });
    await draw(200);
    expect(!(await isOpen()), 'the swing opened the map');

    step('a short swipe is not enough, a long one opens it');
    await draw(70);
    expect(!(await isOpen()), 'a short swipe opened the map');
    await draw(200);
    expect(await isOpen(), 'a long swipe did not open the map');

    step('drawn up it closes');
    await draw(-50);
    expect(await isOpen(), 'a short swipe closed the map');
    await draw(-200);
    expect(!(await isOpen()), 'a long swipe did not close the map');
}
