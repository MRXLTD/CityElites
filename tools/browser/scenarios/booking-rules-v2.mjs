// The booking rules of 2026-12-25 on the web: what an invitation says before a
// creator asks, the short New invitation, terms, stars, a visit nobody scanned,
// an objection, closing dates and repeating. Changes data: reseed afterwards.
import { addDate } from '../editor.mjs';

export default async function ({ as, go, shot, step, expect }) {
    const brand = await as('brand');
    const mia = await as('influencer');
    const leo = await as('influencer2');
    const get = (page, path) => page.evaluate(async (p) => (await fetch(`/api/v1${p}`, { headers: { Accept: 'application/json' } })).json(), path);

    step('an invitation says everything before a creator asks');
    const open = (await get(mia, '/invitations')).data;
    const dinner = open.find((i) => i.title.startsWith('Tasting menu'));
    await go(mia, `/discover/${dinner.code}`);
    for (const words of ['When', 'Where', 'You receive', 'You create']) await mia.getByRole('dialog').getByText(words, { exact: true }).first().waitFor();
    expect((await mia.getByText('Use of the content').count()) === 0, 'a booking gives no right to use the content elsewhere');
    await shot(mia, 'rules-1-invitation');

    step('stars and a comment for delivered content; the other side waits');
    const past = (await get(brand, '/collaborations?scope=now')).data.find((c) => c.status === 'delivered');
    await go(brand, `/requests/${past.code}`);
    // Only once it is completed (user decision 2026-12-30).
    expect((await brand.getByRole('radio', { name: '4 of 5 stars' }).count()) === 0, 'no stars before it is completed');
    await brand.getByRole('button', { name: 'Approve and complete' }).click();
    // The conversation says it too, and there may be something to write (user decision 2026-12-30).
    await brand.waitForURL(new RegExp(`/inbox/${past.code}$`));
    await go(brand, `/requests/${past.code}`);
    await brand.getByRole('radio', { name: '4 of 5 stars' }).click();
    await brand.getByLabel('Comment (optional)').fill('Great photos, on time.');
    await shot(brand, 'rules-2-stars');
    await brand.getByRole('button', { name: 'Send rating' }).click();
    await brand.getByText('Your rating', { exact: true }).last().waitFor();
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
    await brand.getByRole('heading', { name: 'Edit invitation', level: 1 }).waitFor();
    await brand.getByRole('button', { name: /^They create/ }).click();
    const edit = brand.getByRole('dialog');
    await edit.getByLabel('What to show').fill('The terrace in the morning light, please, and the table when the food arrives.');
    await edit.getByText(/creators? will be asked/).waitFor();
    await shot(brand, 'rules-4-edit');
    await edit.getByRole('button', { name: 'Save', exact: true }).click();
    await edit.getByRole('button', { name: 'Saved', exact: true }).waitFor();
    await go(mia, `/bookings/${today.code}`);
    await mia.getByText('Harbour Kitchen changed the terms').waitFor();
    await shot(mia, 'rules-5-terms');
    await mia.getByRole('button', { name: 'Accept new terms' }).click();
    // Agreed: on to the conversation, where it stands (user decision 2026-12-30).
    await mia.waitForURL(`**/inbox/${today.code}`);
    await mia.getByText('New terms accepted').first().waitFor();
    await shot(mia, 'rules-5b-agreed');
    await go(mia, `/bookings/${today.code}`);
    expect((await mia.getByText('Harbour Kitchen changed the terms').count()) === 0, 'answered');

    step('cancelling on the day says that it is late');
    await mia.getByRole('button', { name: 'Cancel this booking' }).click();
    await mia.getByText('counts as a late cancellation').waitFor();
    await mia.getByRole('button', { name: 'Keep it' }).click();

    step('repeating copies everything but the dates; a date can be closed');
    await go(brand, `/invitations/${brunch.code}`);
    await shot(brand, 'rules-8-house');
    await brand.getByRole('button', { name: 'Publish it again with new dates' }).first().click();
    await brand.getByRole('heading', { name: 'Repeat invitation', level: 1 }).waitFor();
    expect((await brand.getByLabel('Name', { exact: true }).inputValue()) === brunch.title, 'its name is there');
    await brand.getByRole('button', { name: 'Next: what they receive' }).click();
    await brand.getByRole('button', { name: 'Next: who, when and where' }).click();
    expect(await brand.getByRole('button', { name: 'Next: look at it' }).isDisabled(), 'only the dates are missing');
    await addDate(brand, new Date(Date.now() + 9 * 864e5).toISOString().slice(0, 10));
    await brand.getByRole('button', { name: 'Next: look at it' }).click();
    await brand.getByRole('button', { name: /^Publish/ }).click();
    await brand.getByRole('button', { name: 'Edit', exact: true }).first().click();
    await brand.getByRole('button', { name: /^Dates and places/ }).click();
    await brand.getByRole('dialog').getByRole('button', { name: /Any time/ }).first().click();
    await brand.getByRole('switch', { name: 'Open for requests' }).click();
    await brand.getByRole('dialog').getByText(/Closed/).first().waitFor();
    await shot(brand, 'rules-9-closed');

    step('pausing waits for open bookings');
    await go(mia, '/me/leave');
    await mia.getByText('Settle these first').waitFor();
    expect(await mia.getByRole('button', { name: 'Pause membership' }).first().isDisabled(), 'no pause yet');
    await shot(mia, 'rules-10-leave');
}
