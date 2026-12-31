// A date and a time are typed, and their calendar and clock stand open meanwhile (user decision 2026-12-31).
export default async function ({ as, go, step, shot, expect }) {
    const page = await as('brand');
    const panel = page.locator('[data-picker]');
    const soon = (days) => { const d = new Date(Date.now() + days * 864e5); return [String(d.getUTCDate()).padStart(2, '0'), String(d.getUTCMonth() + 1).padStart(2, '0'), String(d.getUTCFullYear())]; };

    step('typing a date with its calendar open');
    await go(page, '/invitations');
    await page.locator('button').filter({ hasText: 'Sunday Brunch Club' }).first().click();
    await page.getByRole('button', { name: 'Edit', exact: true }).first().click();
    await page.getByRole('button', { name: /^Dates and places/ }).click();
    await page.getByRole('dialog').first().getByRole('button', { name: 'Add a date' }).click();
    const sheet = page.getByRole('dialog').last();
    const date = sheet.getByLabel('Date', { exact: true });
    expect(await panel.count() === 0, 'nothing is open before the field is tapped');
    await date.click();
    await panel.waitFor();
    await page.waitForTimeout(300);
    await shot(page, 'dt-1-calendar');
    const [d, m, y] = soon(40);
    await page.keyboard.type(`${d}${m}${y}`, { delay: 30 });
    expect(await date.inputValue() === `${d}.${m}.${y}`, 'the dots come by themselves');
    expect(await panel.isVisible(), 'the calendar stays open');
    expect((await panel.innerText()).includes(`${m}.${y}`), 'the calendar turns to the typed month');
    expect((await panel.locator('[aria-pressed=true]').innerText()) === String(Number(d)), 'and marks its day');
    await shot(page, 'dt-2-typed');

    step('picking another day');
    await panel.getByText('15', { exact: true }).click();
    expect(await date.inputValue() === `15.${m}.${y}`, 'a tap takes the day');
    expect(await panel.count() === 0, 'and closes the calendar');

    step('Escape closes the clock, not the drawer');
    await sheet.getByRole('radio', { name: 'At a set time' }).click();
    const time = sheet.getByLabel('Time', { exact: true }).last();
    await time.click();
    await panel.waitFor();
    await page.keyboard.type('1945', { delay: 30 });
    expect(await time.inputValue() === '19:45' && await panel.isVisible(), 'a time is typed with the clock open');
    await page.waitForTimeout(200);
    await shot(page, 'dt-3-clock');
    await page.keyboard.press('Escape');
    expect(await panel.count() === 0 && await time.isVisible(), 'Escape closes the clock alone');
    await time.click();
    await panel.getByText('08', { exact: true }).first().click();
    expect(await time.inputValue() === '08:45' && await panel.isVisible(), 'an hour leaves the clock open for the minutes');
    await panel.getByText(':30', { exact: true }).click();
    expect(await time.inputValue() === '08:30' && await panel.count() === 0, 'the minutes close it');
    await time.fill('');
    await time.click();
    await page.keyboard.type('7');
    await page.keyboard.press('Tab');
    expect(await time.inputValue() === '07:00', 'an hour alone is that hour');
    await page.mouse.click(5, 5);
    if (page.viewportSize().width > 1000) {
        step('the admin has the same fields');
        const admin = await as('admin');
        await go(admin, '/admin/plans/discounts');
        await admin.getByRole('button', { name: 'New discount' }).first().click();
        const until = admin.locator('#d-until');
        await until.scrollIntoViewIfNeeded();
        await until.click();
        const box = admin.locator('.picker:visible');
        await box.waitFor();
        await admin.keyboard.type(`${d}.${m}.${y}`, { delay: 30 });
        expect(await admin.locator('input[name=until]').inputValue() === `${y}-${m}-${d}` && await box.isVisible(), 'typed with the calendar open');
        await shot(admin, 'dt-4-admin');
        await box.getByText('15', { exact: true }).click();
        expect(await until.inputValue() === `15.${m}.${y}` && await box.count() === 0, 'and picked');
    }
}
