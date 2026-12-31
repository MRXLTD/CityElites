// A brand without a place of its own (user decision 2026-12-30): it chooses a city in
// place of its address, publishes an invitation for today, a creator asks for it and
// starts it by themselves, and the brand confirms. Reseed after.
import { newInvitation } from '../editor.mjs';

export default async function ({ as, go, shot, step, expect }) {
    const brand = await as('rooftop');
    brand.setDefaultTimeout(10_000);

    step('a city in place of the address');
    await go(brand, '/house/locations');
    await brand.getByRole('radio', { name: 'Remote' }).or(brand.getByRole('tab', { name: 'Remote' })).first().click();
    await brand.getByText('Your first city replaces your locations.').waitFor();
    await brand.getByLabel('City', { exact: true }).fill('Lisb');
    await brand.getByRole('group', { name: 'City' }).getByRole('button', { name: /Lisbon/ }).first().click();
    await brand.getByRole('button', { name: '100 km' }).click();
    await shot(brand, 'remote-1-city');
    await brand.getByRole('button', { name: 'Add this city' }).or(brand.getByRole('button', { name: 'Add a city' })).first().click();
    await brand.getByText('Remote · Lisbon').first().waitFor();
    await shot(brand, 'remote-2-cities');

    step('an invitation: attendance is dimmed, no address to choose');
    await go(brand, '/invitations/new');
    await brand.getByText('Needs a location. Add one under Locations.').waitFor();
    await newInvitation(brand, {
        name: 'Rooftop at home',
        description: 'Our cocktails in a box, to mix and film wherever you like to be.',
        rewards: { Experience: 'A box with three of our cocktails and the glasses for them.' },
        brief: 'Mix one of them and tell us how it tastes.',
        day: new Date().toISOString().slice(0, 10),
        at: (name) => shot(brand, `remote-3-${name}`, { full: true }),
    });
    await brand.getByRole('button', { name: 'Publish invitation' }).click();
    await brand.waitForURL(/invitations\/E/);
    const code = brand.url().match(/E[A-Z]{4}/)[0];
    await go(brand, `/invitations/${code}/edit`).catch(() => {});
    await shot(brand, 'remote-4-house', { full: true });

    step('a creator finds it as Remote and asks');
    const leo = await as('influencer2');
    leo.setDefaultTimeout(10_000);
    await go(leo, `/discover/${code}`);
    await leo.getByRole('dialog').getByText(/Remote/).first().waitFor();
    await shot(leo, 'remote-5-discover');
    await leo.getByRole('dialog').getByRole('button', { name: /Request|Book/ }).last().click();
    await leo.waitForURL(/\/(bookings|requests|inbox)\/C/);
    await shot(leo, 'remote-6-asked');

    step('the brand accepts');
    await go(brand, '/requests');
    await brand.getByRole('radio', { name: /^Requests/ }).or(brand.getByRole('tab', { name: /^Requests/ })).first().click();
    await brand.getByRole('button', { name: /Rooftop at home/ }).first().click();
    await brand.getByRole('button', { name: 'Accept', exact: true }).filter({ visible: true }).first().click();
    await brand.waitForTimeout(800);
    const booking = leo.url().match(/C[A-Z]{4}/)[0];

    step('nobody scans: the creator starts, the brand confirms');
    await go(leo, `/bookings/${booking}`);
    expect((await leo.getByRole('button', { name: 'Open card' }).count()) === 0, 'no card to show');
    await shot(leo, 'remote-7-booking', { full: true });
    await leo.getByRole('button', { name: 'Start', exact: true }).filter({ visible: true }).first().click();
    await leo.getByText('Started. Enjoy it!').waitFor();
    await go(brand, `/bookings/${booking}`);
    await brand.getByText('Leo Eats has started').waitFor();
    await shot(brand, 'remote-8-started', { full: true });
    await brand.getByRole('button', { name: 'Confirm', exact: true }).click();
    await brand.getByText('Leo Eats has started').waitFor({ state: 'detached' });
}
