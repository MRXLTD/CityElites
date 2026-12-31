// The admin frames a photo before it is sent, as members do (2026-12-24): a
// member's picture in its circle, an invitation's cover 16:9. What is saved is
// what stood in the frame. Reseed after.
import { fileURLToPath } from 'node:url';

const wide = fileURLToPath(new URL('../../../public/gfx/images/site/hero-dining.webp', import.meta.url));

export default async function ({ as, shot, step, expect }) {
    const page = await as('admin');
    const frame = page.locator('canvas[aria-label^="Photo framing"]');
    /** Eight by eight colours of a picture or of the frame itself. */
    const look = (selector) => page.evaluate((s) => {
        const c = new OffscreenCanvas(8, 8);
        const g = c.getContext('2d', { willReadFrequently: true });
        g.imageSmoothingQuality = 'high';
        g.drawImage(document.querySelector(s), 0, 0, 8, 8);
        return [...g.getImageData(0, 0, 8, 8).data];
    }, selector);
    const apart = (a, b) => a.reduce((sum, v, i) => sum + Math.abs(v - b[i]), 0) / a.length;
    const drag = async (dx, dy) => {
        await frame.scrollIntoViewIfNeeded();
        const box = await frame.boundingBox();
        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
        await page.mouse.down();
        await page.mouse.move(box.x + box.width / 2 + dx, box.y + box.height / 2 + dy, { steps: 5 });
        await page.mouse.up();
    };

    step('a member: the photo stands in its circle, zoomed and moved');
    await page.goto('/admin/users?type=influencer');
    await page.getByRole('link', { name: 'Edit' }).first().click();
    await page.getByRole('tab', { name: 'Profile', exact: true }).click();
    await page.getByLabel('New photo').waitFor();
    expect(!(await frame.isVisible()), 'nothing to frame before a photo is chosen');
    await page.getByLabel('New photo').setInputFiles(wide);
    await frame.waitFor();
    const centred = await look('canvas');
    await page.getByLabel('Zoom').fill('2.4');
    await drag(70, 50);
    const framed = await look('canvas');
    expect(apart(centred, framed) > 8, `the framing changed the picture (${apart(centred, framed).toFixed(1)} apart)`);
    await shot(page, 'admin-photo-member');
    await page.getByRole('button', { name: /^(Upload|Replace the main photo)$/ }).click();
    await page.getByText('Profile image updated').waitFor();
    await page.waitForFunction(() => document.querySelector('img[alt="Photo 1"]')?.complete);
    const saved = await look('img[alt="Photo 1"]');
    expect(apart(framed, saved) < 8, `saved as it was framed (${apart(framed, saved).toFixed(1)} apart)`);
    await shot(page, 'admin-photo-member-saved');

    step('an invitation: its cover, 16:9');
    await page.goto('/admin/invitations?state=live');
    await page.getByRole('link', { name: 'Edit' }).first().click();
    await page.getByLabel('Cover photo').setInputFiles(wide);
    await frame.waitFor();
    const box = await frame.boundingBox();
    expect(Math.abs(box.width / box.height - 16 / 9) < 0.02, `a 16:9 frame (${Math.round(box.width)}x${Math.round(box.height)})`);
    const over = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(over <= 1, `the page does not scroll sideways (${over}px)`);
    await shot(page, 'admin-photo-cover');

    step('a file that is no picture goes to the server, which says so');
    await page.goto('/admin/users?type=influencer');
    await page.getByRole('link', { name: 'Edit' }).first().click();
    await page.getByRole('tab', { name: 'Profile', exact: true }).click();
    await page.getByLabel('New photo').setInputFiles({ name: 'notes.png', mimeType: 'image/png', buffer: Buffer.from('not a picture') });
    await page.getByRole('button', { name: /^(Upload|Replace the main photo)$/ }).click();
    await page.getByText(/must be an image|must be a file of type/).first().waitFor();
    expect(!(await frame.isVisible()), 'and there is nothing to frame');
}
