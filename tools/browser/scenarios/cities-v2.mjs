// A creator's city, one since 2026-12-30: Your profile → City. Type, choose, Save;
// Discover then begins there. Puts Lisbon back. Changes data: reseed after.
export default async function ({ as, shot, step, expect }) {
    const page = await as('influencer');
    page.setDefaultTimeout(8_000);
    const nav = (name) => page.getByRole('link', { name, exact: true }).filter({ visible: true }).first();
    const city = page.locator('section').filter({ has: page.getByRole('heading', { name: 'City', exact: true }) });
    const field = city.getByLabel('City');
    const choose = async (letters, name) => {
        await field.click();
        await field.pressSequentially(letters);
        await city.getByRole('button', { name }).click();
        await city.getByRole('button', { name: 'Save', exact: true }).click();
        await city.getByRole('button', { name: 'Saved', exact: true }).waitFor();
    };

    step('Your profile → City: one city');
    await page.goto('/settings');
    await page.getByRole('button', { name: 'Your profile' }).click();
    await field.waitFor();
    expect((await field.inputValue()).startsWith('Lisbon'), 'the one they have');
    await city.scrollIntoViewIfNeeded();
    await shot(page, 'city-1-account');

    step('typed and left without a choice: the one before stands');
    await field.click();
    await field.pressSequentially('barcel');
    await city.getByRole('button', { name: /^Barcelona, Spain/ }).waitFor();
    await shot(page, 'city-2-typing');
    await page.getByLabel('Known as').focus();
    expect((await field.inputValue()).startsWith('Lisbon'), 'Lisbon again');

    step('another city');
    await choose('barcel', /^Barcelona, Spain/);
    expect((await field.inputValue()).startsWith('Barcelona'), 'Barcelona now');
    await shot(page, 'city-3-saved');

    step('Discover begins there');
    await nav('Discover').click();
    await page.getByText('Showing invitations near Barcelona').waitFor();
    await page.waitForTimeout(1000);
    const y = await page.evaluate(() => window.scrollY);
    expect(y === 0, `a new page opens at the top (scrollY ${y})`);
    await shot(page, 'city-4-discover');

    step('and back to Lisbon');
    await page.goto('/me/account');
    await choose('lisb', /^Lisbon, Portugal/);
}
