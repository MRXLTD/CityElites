// A profile picture is framed before it is saved (2026-12-24): drag and zoom
// inside a circle, from Your profile and from the picture on one's own page.
// The server keeps the framing. Reseed after.
import { fileURLToPath } from 'node:url';

const wide = fileURLToPath(new URL('../../../public/gfx/images/site/hero-dining.webp', import.meta.url));

export default async function ({ as, shot, step, expect }) {
    const leo = await as('influencer2');
    const photo = () => leo.evaluate(() => fetch('/api/v1/me', { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((me) => me.image_url));
    /** The average colour of the saved picture's corners and middle, to tell one framing from another. */
    const look = (url) => leo.evaluate(async (src) => {
        const img = await createImageBitmap(await (await fetch(src)).blob());
        const c = new OffscreenCanvas(8, 8);
        const g = c.getContext('2d', { willReadFrequently: true });
        g.drawImage(img, 0, 0, 8, 8);
        return { width: img.width, height: img.height, pixels: [...g.getImageData(0, 0, 8, 8).data] };
    }, url);
    const difference = (a, b) => a.pixels.reduce((sum, v, i) => sum + Math.abs(v - b.pixels[i]), 0) / a.pixels.length;

    step('Your profile: choose a wide photo, use it as it is framed first');
    await leo.goto('/me/account');
    const file = () => leo.locator('input[type=file]').first();
    await leo.getByRole('button', { name: 'Change photo' }).waitFor();
    await file().setInputFiles(wide);
    const area = leo.getByRole('application', { name: /Profile picture framing/ });
    await area.waitFor();
    const box = await area.boundingBox();
    expect(Math.abs(box.width - box.height) < 2, `a square frame (${Math.round(box.width)}x${Math.round(box.height)})`);
    await shot(leo, 'crop-1-profile');
    await leo.getByRole('button', { name: 'Use this photo' }).click();
    await area.waitFor({ state: 'detached' });
    await leo.getByText('Saved').first().waitFor();
    const first = await look(await photo());
    expect(first.width === first.height, `saved as a square (${first.width}x${first.height})`);

    step('the picture on one\u2019s own page: zoom in, drag, use it');
    await leo.goto('/me');
    await leo.waitForURL(/\/leo-eats$/);
    await leo.getByRole('button', { name: 'Change your photo' }).waitFor();
    await file().setInputFiles(wide);
    await area.waitFor();
    await leo.getByRole('slider', { name: 'Zoom' }).fill('2.4');
    await leo.waitForTimeout(500); // the sheet has slid in
    const frame = await area.boundingBox();
    await leo.mouse.move(frame.x + frame.width / 2, frame.y + frame.height / 2);
    await leo.mouse.down();
    await leo.mouse.move(frame.x + frame.width / 2 + 120, frame.y + frame.height / 2 + 90, { steps: 6 });
    await leo.mouse.up();
    await shot(leo, 'crop-2-zoomed');
    await leo.getByRole('button', { name: 'Use this photo' }).click();
    await area.waitFor({ state: 'detached' });
    await leo.getByText('Saved').first().waitFor();
    const second = await look(await photo());
    expect(difference(first, second) > 8, `the other framing was kept (${difference(first, second).toFixed(1)} apart)`);

    step('a logo without a background: the frame shows the black it is saved on, in the light theme too');
    await leo.evaluate(() => document.documentElement.setAttribute('data-theme', 'rawtracks-light'));
    const logo = await leo.evaluate(async () => {
        const c = new OffscreenCanvas(400, 400);
        const g = c.getContext('2d');
        g.fillStyle = 'red';
        g.fillRect(150, 150, 100, 100);
        return [...new Uint8Array(await (await c.convertToBlob({ type: 'image/png' })).arrayBuffer())];
    });
    await file().setInputFiles({ name: 'logo.png', mimeType: 'image/png', buffer: Buffer.from(logo) });
    await area.waitFor();
    const behind = await area.evaluate((el) => getComputedStyle(el).backgroundColor);
    expect(behind === 'rgb(0, 0, 0)', `the frame is black (${behind})`);
    await shot(leo, 'crop-3-logo-light');
    await leo.getByRole('button', { name: 'Use this photo' }).click();
    await area.waitFor({ state: 'detached' });
    await leo.getByText('Saved').first().waitFor();
    const corner = (await look(await photo())).pixels.slice(0, 3);
    expect(Math.max(...corner) < 12, `and so is the saved picture's corner (${corner})`);

    step('a file that is no picture says so');
    await file().setInputFiles({ name: 'notes.png', mimeType: 'image/png', buffer: Buffer.from('not a picture') });
    await leo.getByText('That photo could not be used').waitFor();
    expect((await area.count()) === 0, 'and the frame closes');
}
