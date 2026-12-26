// Your profile saves by itself (user decision 2026-12-25): each field when it
// is left, with a short "Saved" beside it; niches and cities at every tap;
// only a new email address asks for a code. Changes data: reseed after.
//   bin/browse run account-v2 --width mobile|desktop
export default async function ({ as, shot, step, expect, allow }) {
    allow(/422/);
    const mia = await as('influencer');
    const saved = () => mia.waitForResponse((r) => r.url().includes('/api/v1/account') && r.request().method() !== 'GET');

    step('a field is saved when it is left, and says so');
    await mia.goto('/me/account');
    const known = mia.getByLabel('Known as');
    await known.waitFor();
    await mia.waitForTimeout(700); // the page has come in
    expect((await mia.getByRole('button', { name: 'Save', exact: true }).count()) === 0, 'no Save button is left');
    const box = () => mia.getByLabel('Name', { exact: true }).evaluate((e) => Math.round(e.getBoundingClientRect().top + scrollY));
    const at = await box();
    await known.fill('Mia of Lisbon');
    let answer = saved();
    await known.press('Enter');
    expect((await answer).status() === 200, 'left with Enter: saved');
    await mia.locator('[data-field=known_as]').getByText('Saved').waitFor();
    expect((await box()) === at, `"Saved" moves nothing (${at} to ${await box()})`);
    await shot(mia, 'account-0-saved');
    await mia.locator('[data-field=known_as]').getByText('Saved').waitFor({ state: 'detached' });

    step('typing in the next field is not lost when the answer of the last one comes');
    await mia.route('**/api/v1/account', async (route) => {
        if (route.request().method() === 'PATCH') await new Promise((r) => setTimeout(r, 1200));
        await route.continue();
    });
    await known.fill('Mia');
    answer = saved();
    await mia.getByLabel('Name', { exact: true }).fill('Mia Tra');
    await answer;
    await mia.waitForTimeout(300);
    expect((await mia.getByLabel('Name', { exact: true }).inputValue()) === 'Mia Tra', 'what is being typed stays');
    await mia.getByLabel('Name', { exact: true }).fill('Mia Travels');
    await mia.unrouteAll({ behavior: 'wait' });

    step('a needed field left empty gets its old value back');
    const name = mia.getByLabel('Name', { exact: true });
    await name.press('Enter');
    await mia.waitForTimeout(400);
    await name.fill('');
    await name.press('Enter');
    await mia.waitForTimeout(300);
    expect((await name.inputValue()) !== '', `the name stands (${await name.inputValue()})`);

    step('a wrong number says why, right there');
    const phone = mia.getByRole('group', { name: 'Phone number' }).getByRole('textbox');
    await phone.fill('12');
    await phone.press('Tab');
    await mia.getByText('Start with + and the country code.').waitFor();
    await shot(mia, 'account-1-wrong');
    await phone.fill('912 345 678');
    answer = saved();
    await name.focus();
    expect((await answer).status() === 200, 'the right one is saved');

    step('niches at every tap');
    const niches = mia.locator('section').filter({ has: mia.getByRole('heading', { name: 'Niches', exact: true }) });
    await niches.scrollIntoViewIfNeeded();
    answer = saved();
    await niches.getByRole('button', { name: /^Remove / }).last().click();
    expect((await answer).status() === 200, 'one less, saved');
    await niches.getByText('Saved').waitFor();
    await shot(mia, 'account-2-niches');

    step('a page left in the middle of a word saves it too');
    await mia.goto('/settings');
    await mia.getByRole('button', { name: 'Your profile' }).click();
    await mia.getByLabel('Known as').fill('Mia T');
    answer = saved();
    await mia.goBack();
    expect((await answer).status() === 200, 'saved on the way out');

    step('a new email address needs its six digits');
    await mia.goto('/me/account');
    await mia.getByRole('button', { name: 'Change email' }).click();
    await mia.getByLabel('New email address').fill('mia.new@sandbox.test');
    await mia.getByRole('button', { name: 'Send code' }).click();
    const code = mia.getByLabel('6-digit code');
    await code.fill('12345');
    expect(await mia.getByRole('button', { name: 'Confirm' }).isDisabled(), 'five digits are not enough');
    await code.fill('123456');
    await mia.getByRole('button', { name: 'Confirm' }).click();
    await mia.getByText('The confirmation code is incorrect.').waitFor();
    await shot(mia, 'account-3-code');
}
