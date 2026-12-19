// Activity rows line up (system rows get an avatar-sized tile) and show the
// member's current name; the thread bar's name/photo opens their profile.
export default async function ({ as, shot, step, expect }) {
    step('creator writes, the brand sees it in Activity with the creator as the row');
    const mia = await as('influencer');
    await mia.goto('/inbox');
    await mia.getByText('Sunday Brunch Club').first().click();
    await mia.getByLabel('Write a message').fill('See you on Sunday!');
    await mia.getByRole('button', { name: 'Send' }).click();
    await mia.getByText('See you on Sunday!').waitFor();

    step('the thread bar opens the brand profile');
    await mia.getByRole('button', { name: /Open Harbour Kitchen.s profile/ }).click();
    await mia.getByRole('heading', { name: 'Harbour Kitchen', level: 1 }).waitFor();

    const brand = await as('brand');
    await brand.goto('/activity');
    await brand.getByRole('heading', { name: 'Recent Activity' }).first().waitFor();
    await brand.getByText('See you on Sunday!').first().waitFor();
    const sizes = await brand.evaluate(() =>
        [...document.querySelectorAll('main button, [role=main] button, button')]
            .filter((b) => b.querySelector('span.min-w-0'))
            .map((b) => Math.round(b.firstElementChild.getBoundingClientRect().width))
            .filter((w) => w > 0),
    );
    expect(sizes.length > 0 && sizes.every((w) => w === sizes[0]), `leading tiles all the same width (${[...new Set(sizes)].join(', ')})`);
    await shot(brand, 'activity-1-brand');
}
