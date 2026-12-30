// Profiles with several photos, the About and Collaborate tabs, and writing
// them (user decisions 2026-12-26). Reseed after.
//   bin/browse run about-v2 --width mobile|tablet|desktop
import { fileURLToPath } from 'node:url';

const picture = (name) => fileURLToPath(new URL(`../../../public/gfx/images/site/${name}.webp`, import.meta.url));

export default async function ({ as, go, shot, step, expect }) {
    const mia = await as('influencer');
    mia.setDefaultTimeout(8_000);
    const settled = (page) => page.waitForTimeout(600);
    const full = async (page, what) => {
        const [tabs, page_] = await page.evaluate(() => {
            const list = document.querySelector('[role=radiogroup]');
            const box = list.parentElement;

            return [list.getBoundingClientRect().width, box.clientWidth];
        });
        expect(tabs > page_ * 0.85, `${what}: the tabs are as wide as the page (${Math.round(tabs)} of ${Math.round(page_)})`);
    };

    step('a brand, as a creator sees it');
    await go(mia, '/harbour-kitchen');
    await mia.getByRole('radio', { name: 'About' }).waitFor();
    await settled(mia);
    await full(mia, 'a brand');
    await shot(mia, 'ab-1-brand', { full: true });
    expect((await mia.getByRole('radio').first().getAttribute('aria-checked')) === 'true' && (await mia.getByRole('radio', { name: 'About' }).getAttribute('aria-checked')) === 'true', 'About is the first tab, and open');
    await mia.getByText('What we’re known for').waitFor();
    await settled(mia);
    await shot(mia, 'ab-2-brand-about', { full: true });

    step('the tabs follow a swipe over what is below them');
    const strip = mia.locator('.ch-strip-fit').first();
    await strip.evaluate((el) => el.scrollTo({ left: el.scrollWidth, behavior: 'smooth' }));
    await mia.waitForTimeout(800);
    expect((await mia.getByRole('radio', { name: 'Collaborate' }).getAttribute('aria-checked')) === 'true', 'swiped to Collaborate');

    step('the photos: large, one after the other');
    await mia.getByRole('button', { name: /photo/i }).first().click();
    await mia.getByRole('dialog').waitFor();
    await settled(mia);
    await shot(mia, 'ab-3-gallery');
    await mia.keyboard.press('ArrowRight');
    await mia.waitForTimeout(700);
    await shot(mia, 'ab-4-gallery-next');
    await mia.keyboard.press('Escape');

    step('their own: View or Change');
    await go(mia, '/mia-travels');
    await mia.getByRole('radio', { name: 'About' }).waitFor();
    await settled(mia);
    await shot(mia, 'ab-5-own');
    await mia.getByRole('button', { name: /photo/i }).first().click();
    await mia.getByRole('dialog').getByText('View').waitFor();
    await settled(mia);
    await shot(mia, 'ab-6-own-photo');
    await mia.keyboard.press('Escape');
    await mia.getByRole('radio', { name: 'About' }).click();
    await settled(mia);
    await shot(mia, 'ab-7-own-about', { full: true });

    step('Your profile: another photo, framed again, the main one, removed');
    await go(mia, '/me/account');
    await mia.getByRole('button', { name: 'Reframe' }).waitFor();
    await settled(mia);
    await shot(mia, 'ab-8-account', { full: true });
    const photos = mia.getByRole('button', { name: /^Photo \d$/ });
    expect((await photos.count()) === 3, 'three small photos');
    await mia.getByRole('button', { name: 'Add a photo' }).click({ trial: true });
    await mia.locator('input[type=file]').first().setInputFiles(picture('hero-dining'));
    await mia.getByRole('button', { name: 'Use this photo' }).waitFor();
    await mia.keyboard.press('Escape');
    const [chooser] = await Promise.all([mia.waitForEvent('filechooser'), mia.getByRole('button', { name: 'Add a photo' }).click()]);
    await chooser.setFiles(picture('hero-dining'));
    await settled(mia);
    await mia.getByRole('button', { name: 'Use this photo' }).click();
    await mia.getByRole('button', { name: 'Make main photo' }).waitFor();
    expect((await photos.count()) === 4, 'four now');
    await mia.getByRole('dialog').waitFor({ state: 'detached' });
    await settled(mia);
    await shot(mia, 'ab-9-added');
    await mia.getByRole('button', { name: 'Reframe' }).click();
    await mia.getByRole('button', { name: 'Use this photo' }).waitFor();
    await settled(mia);
    await shot(mia, 'ab-10-reframe');
    await mia.getByRole('button', { name: 'Use this photo' }).click();
    await mia.getByRole('dialog').waitFor({ state: 'detached' });
    await mia.getByRole('button', { name: 'Make main photo' }).click();
    await mia.getByText('Main', { exact: true }).waitFor();
    // Both stay on the main photo, the first one resting (user decision 2026-12-30).
    expect(await mia.getByRole('button', { name: 'Make main photo' }).isDisabled(), 'the main one is the main one');
    await photos.nth(1).click();
    await mia.getByRole('button', { name: 'Remove photo' }).click();
    await mia.getByRole('dialog').getByRole('button', { name: 'Remove photo' }).click();
    await mia.getByRole('dialog').waitFor({ state: 'detached' });
    expect((await photos.count()) === 3, 'one removed');

    step('the About page is written');
    await mia.getByLabel('Intro line').fill('Slow travel and long lunches.');
    await mia.getByRole('button', { name: 'Save', exact: true }).click();
    await mia.getByRole('button', { name: 'Saved', exact: true }).waitFor();
    await mia.getByRole('button', { name: 'Edit your About page' }).click();
    await mia.getByRole('heading', { name: 'In your own words' }).waitFor();
    await settled(mia);
    await shot(mia, 'ab-11-write', { full: true });
    await mia.getByRole('button', { name: /On my wish list/ }).click();
    await mia.getByRole('dialog').getByRole('button', { name: 'Remove' }).click();
    await mia.getByRole('dialog').waitFor({ state: 'detached' });
    await mia.getByRole('button', { name: 'Choose a question' }).click();
    await settled(mia);
    await shot(mia, 'ab-12-questions');
    await mia.getByRole('dialog').getByRole('button', { name: /I always bring/ }).click();
    await mia.getByLabel('Your answer').fill('Two lenses and good company.');
    await shot(mia, 'ab-13-answer');
    await mia.getByRole('button', { name: 'Save', exact: true }).click();
    await mia.getByRole('dialog').waitFor({ state: 'detached' });
    await mia.getByRole('button', { name: 'Add a detail' }).click();
    await settled(mia);
    await shot(mia, 'ab-14-details');
    await mia.keyboard.press('Escape');
    await go(mia, '/mia-travels');
    await mia.getByText('Slow travel and long lunches.').filter({ visible: true }).first().waitFor();
    await mia.getByRole('radio', { name: 'About' }).click();
    await mia.getByText('Two lenses and good company.').waitFor();

    step('a brand writes opening hours');
    const brand = await as('brand');
    brand.setDefaultTimeout(8_000);
    await go(brand, '/me/account');
    await brand.getByRole('button', { name: 'Reframe' }).waitFor();
    await settled(brand);
    await shot(brand, 'ab-15-brand-account', { full: true });
    await go(brand, '/me/about');
    await brand.getByRole('button', { name: /Opening hours/ }).click();
    await settled(brand);
    await shot(brand, 'ab-16-hours');
    await brand.getByRole('switch', { name: 'Monday' }).click();
    await brand.getByRole('button', { name: 'Save', exact: true }).click();
    await brand.getByRole('dialog').waitFor({ state: 'detached' });
    await go(brand, '/harbour-kitchen');
    await brand.getByRole('radio', { name: 'About' }).click();
    await brand.getByText('Every day').waitFor();

    step('how bookings stand, in colour');
    await go(mia, '/bookings');
    await settled(mia);
    await shot(mia, 'ab-17-bookings');
    await mia.getByRole('button', { name: /^Past/ }).click();
    await mia.waitForURL('**/bookings/past');
    await mia.getByRole('heading', { name: 'Past', level: 1 }).waitFor();
    await settled(mia);
    await shot(mia, 'ab-18-past');
}
