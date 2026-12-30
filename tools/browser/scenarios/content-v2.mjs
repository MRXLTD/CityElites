// Advertisement content review (the original app's "request changes"):
// the brand opens Leo's delivered ad, sends it back with a note; Leo sees the
// note, resubmits; the brand approves. Seeds: BrowserSeed.php (Leo's
// "Wine pairing night"). Reseed after.
export default async function ({ as, shot, step, expect }) {
    const nav = (p, name) => p.getByRole('link', { name }).filter({ visible: true }).first();

    step('the brand opens the delivered advertisement');
    const brand = await as('brand');
    await brand.goto('/');
    await nav(brand, 'Bookings').click();
    await brand.getByRole('radio', { name: /^Now/ }).click();
    await brand.getByRole('button', { name: /Wine pairing/ }).first().click();
    await brand.getByText('https://instagram.com/p/winepairing').waitFor();
    await brand.getByText(/needs your sign-off/).waitFor();
    await shot(brand, 'c-1-brand-review');

    step('the brand sends it back with a note');
    await brand.getByRole('button', { name: 'Request changes' }).click();
    await brand.waitForTimeout(600);
    const send = brand.getByRole('dialog').getByRole('button', { name: 'Send back' });
    expect(await send.isDisabled(), 'Send back waits for a note');
    await brand.getByLabel('What should change?').fill('Please tag @harbourkitchen and mention the date.');
    await shot(brand, 'c-2-request-sheet');
    await send.click();
    await brand.waitForURL(/\/inbox\/C[A-Z]{4}$/);
    await brand.getByText('Changes requested').first().waitFor();
    await brand.goto(brand.url().replace('/inbox/', '/requests/'));
    await brand.getByText('You asked for changes').waitFor();
    await brand.getByText('Checked in', { exact: true }).first().waitFor();
    await shot(brand, 'c-3-brand-sent-back');

    step('Leo sees the note and resubmits');
    const leo = await as('influencer2');
    await leo.goto('/');
    await nav(leo, 'Bookings').click();
    await leo.getByRole('radio', { name: /^Now/ }).click();
    await leo.getByText('Wine pairing night').first().click();
    await leo.getByText('Harbour Kitchen asked for changes').waitFor();
    await shot(leo, 'c-4-creator-changes');
    await leo.getByRole('button', { name: 'Resubmit delivery' }).click();
    await leo.waitForTimeout(600);
    const link = leo.getByLabel('Link 1', { exact: true });
    expect((await link.inputValue()) === 'https://instagram.com/p/winepairing', 'the sheet starts from the previous delivery');
    await link.fill('https://instagram.com/p/winepairing-v2');
    // Whoever gets something for it says it is an ad (user decision 2026-12-25).
    const again = leo.getByRole('dialog').getByRole('button', { name: 'Resubmit delivery' });
    if (await again.isDisabled()) await leo.getByRole('switch', { name: 'It’s marked as an ad' }).click();
    await shot(leo, 'c-5-resubmit-sheet');
    await leo.getByRole('dialog').getByRole('button', { name: 'Resubmit delivery' }).click();
    await leo.waitForURL(/\/inbox\/C[A-Z]{4}$/);
    await leo.goto(leo.url().replace('/inbox/', '/bookings/'));
    await leo.getByText('Delivered', { exact: true }).first().waitFor();
    await leo.getByText('round 2').waitFor();
    await shot(leo, 'c-6-resubmitted');

    step('the brand approves the new version');
    // php -S cannot serve SPA deep links: navigate inside the app.
    await brand.goto('/');
    await nav(brand, 'Bookings').click();
    await brand.getByRole('radio', { name: /^Now/ }).click();
    await brand.getByRole('button', { name: /Wine pairing/ }).first().click();
    await brand.getByText('https://instagram.com/p/winepairing-v2').waitFor();
    await brand.getByRole('button', { name: 'Approve and complete' }).click();
    await brand.waitForURL(/\/inbox\/C[A-Z]{4}$/);
    await brand.goto(brand.url().replace('/inbox/', '/requests/'));
    await brand.getByText('Completed', { exact: true }).first().waitFor();
    expect((await brand.getByText('Request sent').count()) === 0, 'no timeline (user decision 2026-12-26)');
    await shot(brand, 'c-7-approved');
}
