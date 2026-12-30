// 0.16.0: what a status brings, saved creators, places for tonight, a
// delivery of links and pictures, the calendar. Reseed after.
export default async function ({ as, shot, step, expect }) {
    const brand = await as('brand');
    const mia = await as('influencer');
    const phone = mia.viewportSize().width < 768;

    step('Card settings say what a status brings');
    await mia.goto('/me/card');
    await mia.getByText('What a status brings').scrollIntoViewIfNeeded();
    await mia.getByText('City Elite: new invitations 24 hours before everyone else').waitFor();
    await shot(mia, 'perks-1-card');

    step('The invitation shows the extra');
    await mia.goto('/discover');
    await mia.getByText('Tasting menu for two').first().click();
    const extra = mia.getByText('On top for Club and up').first();
    await extra.scrollIntoViewIfNeeded();
    await mia.getByText('A glass of champagne on arrival.').waitFor();
    await shot(mia, 'perks-6-extra');
    await brand.goto('/club');
    await brand.getByText('Mia Travels').first().waitFor();
    const wide = !(await brand.getByRole('button', { name: 'Filters', exact: true }).isVisible());

    step('Saving a creator');
    await brand.getByRole('button', { name: 'Save Mia Travels' }).click();
    await brand.getByRole('button', { name: 'Remove Mia Travels from your saved creators' }).waitFor();
    if (!wide) await brand.getByRole('button', { name: 'Filters', exact: true }).click();
    await brand.getByRole('radio', { name: /^Saved/ }).click();
    if (!wide) await brand.getByRole('button', { name: 'Done' }).click();
    await brand.waitForFunction(() => document.querySelectorAll('section[aria-labelledby^="club-"] li').length === 2);
    await shot(brand, 'perks-8-saved');

    step('Places for tonight');
    await brand.goto('/invitations');
    await brand.getByText('Tasting menu for two').first().click();
    await brand.getByRole('button', { name: /Offer places tonight/ }).click();
    const offer = brand.getByRole('dialog');
    const time = offer.getByLabel('Time');
    expect(/^\d\d:\d\d$/.test(await time.inputValue()), 'a time is suggested');
    await time.fill('23:58');
    const place = offer.getByRole('button', { name: /Rua do Porto|Lisbon/ });
    if (await place.count()) await place.first().click();
    await brand.waitForTimeout(400);
    await shot(brand, 'perks-9-tonight');
    await offer.getByRole('button', { name: 'Offer tonight' }).click();
    await brand.getByText(/^Offered for tonight/).waitFor();
    await offer.waitFor({ state: 'detached' });
    await shot(brand, 'perks-10-offered');

    step('Mia books it at once, and puts it into the calendar');
    await mia.goto('/discover');
    await mia.goto('/discover');
    await mia.getByText('Tasting menu for two').first().click();
    await mia.getByRole('radio', { name: /Tonight/ }).or(mia.getByRole('button', { name: /Tonight/ })).first().click();
    await shot(mia, 'perks-11-book');
    await mia.getByRole('button', { name: 'Book a spot' }).click();
    await mia.getByRole('button', { name: 'Add to calendar' }).waitFor();
    await shot(mia, 'perks-12-booked');
    await mia.getByRole('button', { name: 'Add to calendar' }).click();
    await mia.getByRole('dialog').getByText('Google Calendar').waitFor();
    await mia.waitForTimeout(400);
    await shot(mia, 'perks-13-calendar');
    await mia.keyboard.press('Escape');

    step('A phone can take a photo in the chat');
    await mia.goto('/inbox');
    await mia.getByText('Harbour Kitchen').first().click();
    await mia.getByRole('button', { name: 'Attach' }).click();
    await mia.getByRole('dialog').getByRole('button', { name: 'Photo', exact: true }).waitFor();
    const touch = await mia.evaluate(() => matchMedia('(pointer: coarse)').matches);
    expect((await mia.getByRole('dialog').getByRole('button', { name: 'Take a photo' }).isVisible()) === touch, `Take a photo is ${touch ? 'there' : 'left out'}`);
    await mia.waitForTimeout(400);
    await shot(mia, 'perks-14-attach');
    await mia.keyboard.press('Escape');

    step('Leo hands in links and pictures, the brand sees them beside what was agreed on');
    await brand.goto('/requests');
    await brand.getByRole('radio', { name: /^Past/ }).click();
    await brand.getByText('Leo Eats').first().click();
    await brand.getByRole('button', { name: 'Request changes' }).waitFor();
    await brand.getByText('What you agreed on').scrollIntoViewIfNeeded();
    await brand.getByRole('button', { name: 'Picture 2' }).waitFor();
    await shot(brand, 'perks-15-delivery');
    await brand.getByRole('button', { name: 'Request changes' }).click();
    await brand.getByLabel('What should change?').fill('One more picture, please.');
    await brand.getByRole('dialog').getByRole('button', { name: 'Send back' }).click();
    await brand.getByText('You asked for changes').waitFor();
    const leo = await as('influencer2');
    await leo.goto('/bookings');
    await leo.getByRole('radio', { name: 'Delivery' }).click();
    await leo.getByText('Wine pairing night').first().click();
    await leo.getByRole('button', { name: 'Resubmit delivery' }).click();
    const again = leo.getByRole('dialog');
    await again.locator('input[type=file]').setInputFiles(['public/gfx/images/site/face-4.webp', 'public/gfx/images/site/reward-gift.webp']);
    await again.getByRole('button', { name: 'Remove picture 4' }).waitFor();
    await again.getByRole('button', { name: 'Remove picture 1' }).click();
    await again.getByRole('button', { name: 'Remove picture 4' }).waitFor({ state: 'detached' });
    await again.getByRole('button', { name: 'Add a link' }).click();
    await again.getByLabel('Link 3', { exact: true }).fill('https://youtube.com/watch?v=abc');
    const tick = again.getByRole('switch', { name: 'It’s marked as an ad' });
    if ((await tick.getAttribute('aria-checked')) !== 'true') await tick.click();
    await shot(leo, 'perks-16-deliver');
    await again.getByRole('button', { name: 'Resubmit delivery' }).click();
    await leo.getByText('round 2').waitFor();
    await leo.getByRole('button', { name: 'Picture 3' }).waitFor();
    await shot(leo, 'perks-17-delivered');

    step('A new invitation can be for a status, with something on top');
    await brand.goto('/invitations/new');
    await brand.getByRole('button', { name: /More options/ }).click();
    await brand.getByText('Who can request').scrollIntoViewIfNeeded();
    await shot(brand, 'perks-18-builder');
    expect(!phone || (await brand.evaluate(() => document.documentElement.scrollWidth <= innerWidth)), 'nothing sticks out');
}
