// Account → Social accounts as one block of fields (+ adds, − removes), then
// the profile's audience row (icons over rounded counts, under the Status row).
// Changes data: reseed after.
//   bin/browse run socials-v2 --width mobile|desktop
export default async function ({ as, shot, step, expect }) {
    const page = await as('influencer');
    const nav = (name) => page.getByRole('link', { name, exact: true }).filter({ visible: true }).first();

    step('me → account → social accounts');
    await page.goto('/');
    await page.goto('/settings');
    await page.getByRole('button', { name: 'Your profile' }).click();
    const socials = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Social accounts', exact: true }) });
    await socials.getByLabel('Instagram handle').waitFor();
    await socials.scrollIntoViewIfNeeded();
    await shot(page, 'socials-1-fields');
    expect(await socials.getByLabel('Instagram handle').inputValue() !== '', 'the saved Instagram handle is shown');
    expect(await socials.getByRole('button', { name: 'Remove Instagram' }).count() === 1, 'a saved handle has −');

    step('add YouTube with its +');
    await socials.getByLabel('YouTube handle').fill('@miatravels');
    await socials.getByRole('button', { name: 'Add YouTube' }).click();
    await page.getByText('Saved').first().waitFor();
    await socials.getByRole('button', { name: 'Remove YouTube' }).waitFor();
    await shot(page, 'socials-2-added');
    expect(await socials.getByText(/\d[\d,.]* followers/).count() === 0, 'settings show no counts');

    step('profile: audience row above standing, no counts on the card');
    await page.getByRole('button', { name: 'View my profile' }).click().catch(async () => {
        await page.goto('/mia-travels');
    });
    const audience = page.getByRole('region', { name: 'Audience' });
    await audience.waitFor();
    const items = await audience.getByRole('link').count();
    expect(items >= 3, `audience shows each platform (${items})`);
    expect(await audience.getByText('<1K').count() + await audience.getByText(/^\d+(\.\d)?[KM]$/).count() === items, 'every count is rounded');
    const [aTop, sTop] = await Promise.all([audience.boundingBox(), page.getByText('Status', { exact: true }).first().boundingBox()]);
    expect(aTop && sTop && aTop.y > sTop.y, 'audience sits under the Status row');
    await audience.scrollIntoViewIfNeeded();
    await shot(page, 'socials-3-profile');
}
