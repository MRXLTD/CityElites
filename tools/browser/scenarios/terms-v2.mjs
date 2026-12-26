// Rewards instead of cash: the builder offers Experience, Product, Gift card
// and Custom terms (one or more, each with its own words; no cash anywhere),
// and the creator reads each with the not-part-of-any-payment note on custom
// terms. Changes data: reseed after.
export default async function ({ as, go, shot, step, expect }) {
    const brand = await as('brand');

    step('builder: four rewards, no cash');
    await go(brand, '/invitations/new');
    for (const name of ['Experience', 'Product', 'Gift card', 'Custom terms']) {
        await brand.getByRole('button', { name, exact: true }).waitFor();
    }
    expect(await brand.getByRole('button', { name: /cash|comp/i }).count() === 0, 'no cash or comped option in the builder');
    // Experience is on by default; add a gift card and custom terms.
    await brand.getByRole('button', { name: 'Gift card', exact: true }).click();
    await brand.getByRole('button', { name: 'Custom terms', exact: true }).click();
    await brand.getByText(/does not handle, hold or guarantee any payment\./).waitFor();
    await brand.getByLabel('Name', { exact: true }).fill('Rooftop launch night');
    await brand.getByLabel('What you need from the creator').fill('One reel and three stories, tagged to the brand.');
    await brand.getByLabel('Experience', { exact: true }).fill('Dinner and drinks for two on the rooftop.');
    await brand.getByLabel('Gift card', { exact: true }).fill('A gift card for the bar to come back with a friend.');
    await brand.getByLabel('Custom terms', { exact: true }).fill('For a dedicated reel we propose a fee, to be agreed with you directly.');
    await brand.getByRole('button', { name: 'More options' }).click();
    await brand.getByLabel('The experience').fill('Our new rooftop opens with a tasting of the summer cocktail list.');
    await brand.getByLabel('Minimum followers').fill('5000');
    const niches = brand.locator('section').filter({ has: brand.getByRole('heading', { name: 'Niches', exact: true }) });
    await niches.getByRole('button').first().click();
    await brand.getByLabel('Date', { exact: true }).fill(new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10));
    const chooser = brand.waitForEvent('filechooser');
    await brand.getByRole('button', { name: /Add a cover photo/ }).click();
    await (await chooser).setFiles('public/gfx/images/pictures/10.jpg');
    await brand.getByRole('button', { name: 'Use this photo' }).click();
    await brand.getByRole('img', { name: 'Cover photo' }).waitFor();
    await brand.getByRole('heading', { name: 'What the creator receives' }).scrollIntoViewIfNeeded();
    await shot(brand, 'terms-1-builder');
    await brand.getByRole('button', { name: 'Publish invitation' }).click();
    await brand.getByRole('heading', { name: 'Rooftop launch night' }).waitFor();
    await brand.getByText('Experience + Gift card + Custom terms').first().waitFor();
    const code = new URL(brand.url()).pathname.split('/').pop();
    await shot(brand, 'terms-2-brand-invitation');

    step('the creator reads the rewards');
    const creator = await as('influencer');
    await go(creator, '/discover/' + code);
    await creator.getByText('What you receive').waitFor();
    await creator.getByText('Dinner and drinks for two on the rooftop.').waitFor();
    await creator.getByText(/Issued and honoured by Harbour Kitchen/).waitFor();
    await creator.getByText(/is not part of any payment/).waitFor();
    expect(await creator.getByText(/€|complimentary|comped/i).count() === 0, 'no euro figure or comped wording');
    await shot(creator, 'terms-3-creator', { full: true });
}
