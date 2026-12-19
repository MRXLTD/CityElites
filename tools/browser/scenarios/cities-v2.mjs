// Creator cities in the v2 app: Me → Account → Cities. Add a city, make it
// home, save, then put Lisbon back as home. Changes data: reseed after.
export default async function ({ as, shot, step, expect }) {
    const page = await as('influencer');
    const nav = (name) => page.getByRole('link', { name, exact: true }).filter({ visible: true }).first();

    step('me → account → cities');
    await page.goto('/');
    await page.goto('/settings');
    await page.getByRole('button', { name: 'Your profile' }).click();
    const cities = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Cities', exact: true }) });
    await cities.getByText('Lisbon').first().waitFor();
    await cities.scrollIntoViewIfNeeded();
    await shot(page, 'city-1-account');

    step('add Barcelona and make it home');
    await cities.getByLabel('Add a city').fill('barcel');
    await cities.getByRole('button', { name: /^Barcelona, Spain/ }).click();
    await cities.getByRole('button', { name: 'Make Barcelona your home city' }).click();
    await cities.scrollIntoViewIfNeeded();
    await shot(page, 'city-2-edited');
    await cities.getByRole('button', { name: 'Save' }).click();
    await page.getByText('Saved').first().waitFor();

    step('Discover falls back to the new home city');
    await nav('Discover').click();
    await page.getByText('Showing invitations near Barcelona').waitFor();
    await page.waitForTimeout(1000);
    const y = await page.evaluate(() => window.scrollY);
    expect(y === 0, `a new page opens at the top (scrollY ${y})`);
    await shot(page, 'city-3-discover');

    step('restore Lisbon as home');
    await page.goto('/settings');
    await page.getByRole('button', { name: 'Your profile' }).click();
    await cities.getByRole('button', { name: 'Remove Barcelona' }).click();
    await cities.getByRole('button', { name: 'Save' }).click();
    await page.getByText('Saved').first().waitFor();
    expect(await cities.getByText('Barcelona').count() === 0, 'Barcelona removed');
}
