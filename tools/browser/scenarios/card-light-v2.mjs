// The light on My Card (user decision 2026-12-25: Holo and Glitter redone): all
// ten finishes in both, how the light moves, and that a scanner still reads the
// code wherever the light falls. Leo is City Elite, so every finish is open.
import { existsSync } from 'node:fs';

const FINISHES = ['standard', 'rose', 'desert', 'glacier', 'emerald', 'bordeaux', 'sapphire', 'black', 'gold', 'platinum'];

export default async function ({ as, shot, step, expect }) {
    const leo = await as('influencer2');
    await leo.goto('/');
    await leo.getByRole('heading', { name: /Hello/ }).waitFor();
    const jsqr = new URL('../../../clients/node_modules/jsqr/dist/jsQR.js', import.meta.url).pathname;
    expect(existsSync(jsqr), 'the scanner’s own reader is installed');
    const code = await leo.evaluate(async () => (await (await fetch('/api/v1/me/card', { headers: { Accept: 'application/json' }, credentials: 'include' })).json()).url);

    const wear = (finish, shimmer) => leo.evaluate(async (look) => {
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        const answer = await fetch('/api/v1/me/preferences', { method: 'PATCH', credentials: 'include', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify(look) });
        return answer.status;
    }, { card_finish: finish, card_shimmer: shimmer });
    const card = leo.getByRole('dialog', { name: 'My Card' }).getByRole('region', { name: /member card of/ });
    const open = async () => {
        await leo.goto('/');
        await leo.getByRole('button', { name: 'My Card' }).filter({ visible: true }).first().click();
        await card.waitFor();
        await leo.getByRole('img', { name: /Member code/ }).waitFor();
        await leo.waitForTimeout(350);
    };
    /** Reads the code from a picture of the card, as a brand's phone would: twice as large, since these pictures have one pixel where a real screen has two or three. */
    const read = async (picture) => leo.evaluate(async (data) => {
        const img = new Image();
        img.src = `data:image/png;base64,${data}`;
        await img.decode();
        const canvas = document.createElement('canvas');
        [canvas.width, canvas.height] = [img.width * 2, img.height * 2];
        const g = canvas.getContext('2d');
        g.drawImage(img, 0, 0, canvas.width, canvas.height);
        const pixels = g.getImageData(0, 0, canvas.width, canvas.height);
        return window.jsQR(pixels.data, pixels.width, pixels.height, { inversionAttempts: 'attemptBoth' })?.data ?? null;
    }, picture.toString('base64'));

    for (const shimmer of ['holo', 'glitter']) {
        step(`${shimmer} on all ten finishes: the code can be read wherever the light is`);
        for (const finish of FINISHES) {
            expect((await wear(finish, shimmer)) === 200, `${finish} with ${shimmer} saved`);
            await open();
            expect((await card.locator('[data-effect]').getAttribute('data-effect')) === shimmer, `${finish}: ${shimmer} on the card`);
            if (!(await leo.evaluate(() => Boolean(window.jsQR)))) await leo.addScriptTag({ path: jsqr });
            for (const turn of [0, 12, 24]) {
                await tilt(leo, turn);
                const found = await read(await card.screenshot());
                expect((found ?? '').toLowerCase() === code.toLowerCase(), `${finish}, ${shimmer}, light ${turn}: the code reads ${found}`);
            }
            await shot(leo, `light-${shimmer}-${finish}`);
        }
    }

    step('the light drifts by itself, without a jump, and follows the phone once it turns');
    await wear('sapphire', 'holo');
    await open();
    expect((await card.getAttribute('data-light')) === 'drifts', 'nothing leads it yet');
    const where = () => card.locator('.ch-holo-light').first().evaluate((el) => parseFloat(el.style.transform.match(/translate3d\(0px, (-?[\d.]+)%/)[1]));
    const way = [];
    for (let i = 0; i < 12; i++) {
        way.push(await where());
        await leo.waitForTimeout(80);
    }
    const steps = way.slice(1).map((v, i) => { const d = v - way[i]; return d < -16 ? d + 33.333 : d; });
    expect(steps.every((d) => d > 0 && d < 3), `small steps, all one way (${steps.map((d) => d.toFixed(2)).join(' ')})`);
    const before = await where();
    await tilt(leo, 12);
    await leo.waitForTimeout(500);
    expect((await card.getAttribute('data-light')) === 'follows', 'the phone leads it');
    const moved = Math.abs((await where()) - before);
    expect(moved > 3, `a turn of 12 degrees moves the band across the card (${moved.toFixed(1)}%)`);

    step('it stands still for someone who wants no motion');
    await leo.emulateMedia({ reducedMotion: 'reduce' });
    await open();
    expect((await card.getAttribute('data-light')) === 'still', 'still');
    const rest = await where();
    await leo.waitForTimeout(400);
    expect((await where()) === rest, 'the band stays where it is');
    await leo.emulateMedia({ reducedMotion: null });
}

/** The phone turns to the right by some degrees, a little at a time. */
async function tilt(page, degrees) {
    await page.evaluate((to) => {
        for (let gamma = 0; gamma <= to; gamma += 3) window.dispatchEvent(new DeviceOrientationEvent('deviceorientation', { alpha: 0, beta: 40, gamma }));
    }, degrees);
    await page.waitForTimeout(120);
}
