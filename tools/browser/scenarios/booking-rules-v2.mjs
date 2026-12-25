// The booking rules of 2026-12-25 on the web: what an invitation says before a
// creator asks, the short New invitation, terms, stars, a visit nobody scanned,
// an objection, closing dates and repeating. Changes data: reseed afterwards.
export default async function ({ as, go, shot, step, expect }) {
    const brand = await as('brand');
    const mia = await as('influencer');
    const leo = await as('influencer2');
    const get = (page, path) => page.evaluate(async (p) => (await fetch(`/api/v1${p}`, { headers: { Accept: 'application/json' } })).json(), path);

    step('an invitation says everything before a creator asks');
    const open = (await get(mia, '/invitations')).data;
    const dinner = open.find((i) => i.title.startsWith('Tasting menu'));
    await go(mia, `/discover/${dinner.code}`);
    await mia.getByText('What the brand asks for').waitFor();
    for (const words of ['Type', 'Content due', 'Use of the content']) await mia.getByText(words, { exact: true }).first().waitFor();
    await shot(mia, 'rules-1-invitation');

    step('stars and a comment for delivered content; the other side waits');
    const past = (await get(brand, '/collaborations?scope=past')).data.find((c) => c.status === 'delivered');
    await go(brand, `/requests/${past.code}`);
    await brand.getByRole('radio', { name: '4 of 5 stars' }).click();
    await brand.getByLabel('Comment (optional)').fill('Great photos, on time.');
    await shot(brand, 'rules-2-stars');
    await brand.getByRole('button', { name: 'Send rating' }).click();
    await brand.getByText('Your rating').waitFor();
    expect((await get(leo, `/collaborations/${past.code}`)).rating.their_stars === null, 'Leo does not see it yet');
    await go(leo, `/bookings/${past.code}`);
    await leo.getByRole('radio', { name: '5 of 5 stars' }).click();
    await leo.getByRole('button', { name: 'Send rating' }).click();
    await leo.getByText('Great photos, on time.').waitFor();
    await shot(leo, 'rules-3-both-rated');

    step('changed terms: the booked creator is asked and accepts');
    const today = (await get(mia, '/collaborations?scope=upcoming')).data[0];
    const brunch = (await get(brand, '/house/invitations?scope=all')).data.find((i) => i.title === today.offer.title);
    await go(brand, `/invitations/${brunch.code}`);
    await brand.getByRole('button', { name: 'Edit', exact: true }).first().click();
    await brand.getByText('Creators already booked keep what you agreed on').waitFor();
    await brand.getByLabel('What you need from the creator').fill('One reel and two stories from the terrace, please, posted within the week.');
    await shot(brand, 'rules-4-edit');
    await brand.getByRole('button', { name: 'Save changes' }).click();
    await brand.getByText('Invitation updated').waitFor();
    await go(mia, `/bookings/${today.code}`);
    await mia.getByText('Harbour Kitchen changed the terms').waitFor();
    await shot(mia, 'rules-5-terms');
    await mia.getByRole('button', { name: 'Accept new terms' }).click();
    await mia.getByText('Harbour Kitchen changed the terms').waitFor({ state: 'detached' });

    step('cancelling on the day says that it is late');
    await mia.getByRole('button', { name: 'Cancel booking' }).click();
    await mia.getByText('counts as a late cancellation').waitFor();
    await mia.getByRole('button', { name: 'Keep it' }).click();

    step('New invitation is short; the rest waits under More options');
    await go(brand, '/invitations/new');
    await brand.getByRole('button', { name: /More options/ }).waitFor();
    expect((await brand.getByText('Minimum followers').count()) === 0, 'the options are closed at first');
    await shot(brand, 'rules-6-new');
    await brand.getByRole('button', { name: /More options/ }).click();
    await brand.getByRole('button', { name: 'Our channels and paid ads' }).click();
    await shot(brand, 'rules-7-more');

    step('repeating copies everything but the dates; a date can be closed');
    await go(brand, `/invitations/${brunch.code}`);
    await shot(brand, 'rules-8-house');
    await brand.getByRole('button', { name: 'Repeat invitation' }).click();
    await brand.getByRole('heading', { name: 'Repeat invitation', level: 1 }).waitFor();
    expect((await brand.getByLabel('Name', { exact: true }).inputValue()) === brunch.title, 'its name is there');
    const day = new Date(Date.now() + 9 * 864e5).toISOString().slice(0, 10);
    await brand.getByLabel('Date', { exact: true }).fill(day);
    await brand.getByRole('button', { name: 'Publish invitation' }).click();
    await brand.getByRole('button', { name: /^Close / }).waitFor();
    await brand.getByRole('button', { name: /^Close / }).click();
    await brand.getByRole('button', { name: /^Reopen / }).waitFor();
    await shot(brand, 'rules-9-closed');

    step('pausing waits for open bookings');
    await go(mia, '/me/leave');
    await mia.getByText('Settle these first').waitFor();
    expect(await mia.getByRole('button', { name: 'Pause membership' }).first().isDisabled(), 'no pause yet');
    await shot(mia, 'rules-10-leave');
}
