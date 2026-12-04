// Account → Social accounts as tabs with one Save, then the profile's audience
// row (icons over rounded counts, above Standing; none on the top card).
// Changes data: reseed after.
//   bin/browse run socials-v2 --width mobile|desktop
export default async function ({ as, shot, step, expect }) {
    const page = await as('influencer');
    const nav = (name) => page.getByRole('link', { name, exact: true }).filter({ visible: true }).first();

    step('me → account → social accounts');
    await page.goto('/');
    await nav('Me').click();
    await page.getByRole('button', { name: 'Account' }).click();
    const socials = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Social accounts', exact: true }) });
    await socials.getByRole('radio', { name: 'Instagram' }).waitFor();
    await socials.scrollIntoViewIfNeeded();
    await shot(page, 'socials-1-instagram');
    expect(await socials.getByLabel('Instagram handle').inputValue() !== '', 'the saved Instagram handle is shown');

    step('switch to YouTube and add a handle');
    await socials.getByRole('radio', { name: 'YouTube' }).click();
    await socials.getByLabel('YouTube handle').fill('@miatravels');
    await socials.getByText('We count your YouTube followers as soon as you save.').waitFor();
    await shot(page, 'socials-2-youtube');

    step('one save for all');
    await socials.getByRole('button', { name: 'Save all accounts' }).click();
    await page.getByText('Saved').first().waitFor();
    await socials.getByText(/Counting your followers|followers, counted on YouTube/).first().waitFor();

    step('profile: audience row above standing, no counts on the card');
    await page.getByRole('button', { name: 'View my profile' }).click().catch(async () => {
        await page.goto('/mia-travels');
    });
    const audience = page.getByRole('region', { name: 'Audience' });
    await audience.waitFor();
    const items = await audience.getByRole('link').count();
    expect(items >= 3, `audience shows each platform (${items})`);
    expect(await audience.getByText('<1K').count() + await audience.getByText(/^\d+(\.\d)?[KM]$/).count() === items, 'every count is rounded');
    const [aTop, sTop] = await Promise.all([audience.boundingBox(), page.getByText('Standing', { exact: true }).first().boundingBox()]);
    expect(aTop && sTop && aTop.y < sTop.y, 'audience sits above Standing');
    expect(await page.getByText(/An audience of/).count() === 0, 'no audience line on the top card');
    await audience.scrollIntoViewIfNeeded();
    await shot(page, 'socials-3-profile');
}
