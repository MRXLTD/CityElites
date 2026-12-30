// Your profile: a block shows Save once something in it has changed; saved, it
// goes grey and says so (user decision 2026-12-30). Photos change places by hand,
// a new email address asks for a code. Changes data: reseed after.
//   bin/browse run account-v2 --width mobile|desktop
export default async function ({ as, shot, step, expect, allow }) {
    allow(/422/);
    const mia = await as('influencer');
    mia.setDefaultTimeout(8_000);
    const block = (title) => mia.locator('section').filter({ has: mia.getByRole('heading', { name: title, exact: true }) });
    const save = (title) => block(title).getByRole('button', { name: 'Save', exact: true });
    const done = (title) => block(title).getByRole('button', { name: 'Saved', exact: true });

    step('no Save until something has changed, and none when it is as before again');
    await mia.goto('/me/account');
    const known = mia.getByLabel('Known as');
    await known.waitFor();
    await mia.waitForTimeout(700); // the page has come in
    const saves = () => mia.getByRole('button', { name: 'Save', exact: true }).count();
    expect((await saves()) === 0, 'nothing has changed yet');
    const was = await known.inputValue();
    await known.fill('Mia of Lisbon');
    await save('Details').waitFor();
    expect((await saves()) === 1, 'only the block that has changed');
    await shot(mia, 'account-0-changed');
    await known.fill(was);
    expect((await saves()) === 0, 'as before: nothing to save');

    step('Save, then a grey Saved until the next change');
    await known.fill('Mia of Lisbon');
    await save('Details').click();
    await done('Details').waitFor();
    expect(await done('Details').isDisabled(), 'it rests');
    await shot(mia, 'account-0-saved');
    await known.fill('Mia Travels');
    await save('Details').waitFor();
    await known.press('Enter');
    await done('Details').waitFor();

    step('a needed field left empty cannot be saved');
    const name = mia.getByLabel('Name', { exact: true });
    expect((await name.getAttribute('placeholder')) === 'Name Surname' && (await known.getAttribute('placeholder')) === 'Nickname', 'what stands in an empty field is not its name again');
    const own = await name.inputValue();
    await name.fill('');
    expect(await save('Details').isDisabled(), 'a name is needed');
    await name.fill(own);

    step('a wrong number says why, right there');
    const phone = mia.getByRole('group', { name: 'Phone number' }).getByRole('textbox');
    await phone.fill('12');
    await save('Details').click();
    await mia.getByText('Start with + and the country code.').waitFor();
    await shot(mia, 'account-1-wrong');
    await phone.fill('912 345 678');
    await save('Details').click();
    await done('Details').waitFor();

    step('niches and languages, one Save each');
    await block('Niches').scrollIntoViewIfNeeded();
    await block('Niches').getByRole('button', { name: /^Remove / }).last().click();
    await save('Niches').click();
    await done('Niches').waitFor();
    await shot(mia, 'account-2-niches');
    await block('Languages').getByLabel('Add a language').selectOption({ label: 'French' });
    await save('Languages').click();
    await done('Languages').waitFor();
    await shot(mia, 'account-2-languages');

    step('a small photo held and dragged to the front is the main one');
    const photos = mia.getByRole('button', { name: /^Photo \d$/ });
    const count = await photos.count();
    if (count > 1) {
        await photos.first().scrollIntoViewIfNeeded();
        const pictures = () => photos.evaluateAll((all) => all.map((b) => b.querySelector('img')?.getAttribute('src')));
        const before = await pictures();
        const [from, to] = [await photos.nth(1).boundingBox(), await photos.first().boundingBox()];
        const saved = mia.waitForResponse((r) => r.url().includes('/account/photos/order'));
        await mia.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
        await mia.mouse.down();
        await mia.waitForTimeout(500);
        await mia.mouse.move(to.x + 4, to.y + to.height / 2, { steps: 10 });
        await shot(mia, 'account-3-drag');
        await mia.mouse.up();
        expect((await saved).status() === 200, 'the order is saved');
        await mia.waitForTimeout(600);
        const after = await pictures();
        expect(after[0] === before[1] && after[1] === before[0], `the two changed places (${before.join()} to ${after.join()})`);
    }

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
    await shot(mia, 'account-4-code');
}
