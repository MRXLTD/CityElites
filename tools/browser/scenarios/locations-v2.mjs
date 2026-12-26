// Brand locations in the v2 app: Settings → Manage locations, search an address (the
// sandbox geocoder returns canned Lisbon/Porto results), add it, see it on the
// map, then remove it again. Changes data: reseed after.
export default async function ({ as, shot, step, expect }) {
    const page = await as('brand');
    const nav = (name) => page.getByRole('link', { name, exact: true }).filter({ visible: true }).first();

    step('me → settings → locations');
    await page.goto('/');
    await nav('Me').click();
    await page.getByRole('heading', { name: 'Harbour Kitchen', level: 1 }).waitFor();
    // The profile has the cog on phones only; elsewhere Settings is in the menu.
    if (page.viewportSize().width < 768) await page.getByRole('button', { name: 'Settings', exact: true }).filter({ visible: true }).first().click();
    else await nav('Settings').click();
    await page.getByRole('heading', { name: 'Settings', level: 1 }).waitFor();
    await shot(page, 'loc-0-settings');
    await page.getByRole('button', { name: 'Manage locations' }).click();
    await page.getByRole('heading', { name: 'Locations', level: 1 }).waitFor();
    await page.getByRole('region', { name: 'Map of your locations' }).waitFor();
    await page.waitForTimeout(800);
    await shot(page, 'loc-1-list');

    step('search an address and add it');
    await page.getByLabel('Search an address').fill('rua augusta');
    const result = page.getByRole('button', { name: /Rua Augusta 100/ });
    await result.waitFor();
    await shot(page, 'loc-2-search');
    await result.click();
    await page.getByText('Location added').waitFor();
    const added = page.getByRole('button', { name: /^Remove Rua Augusta 100/ });
    await added.waitFor();
    expect(await page.getByLabel('Search an address').inputValue() === '', 'the search clears after adding');
    await page.waitForTimeout(600);
    await shot(page, 'loc-3-added');

    step('remove it again');
    await added.click();
    await page.getByText('Location removed').waitFor();
    await added.waitFor({ state: 'detached' });
    await shot(page, 'loc-4-removed');
}
