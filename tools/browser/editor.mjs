// The four steps of New invitation, for whichever scenario needs one (user decision
// 2026-12-30). `at`: called at each step, for pictures. Everything but the photo has
// a usual answer; the dates are any time that day unless there is a time.
const open = (page) => page.getByRole('dialog');

export async function addDate(page, day, { time, any } = {}) {
    await page.getByRole('button', { name: 'Add a date' }).first().click();
    await open(page).getByLabel('Date', { exact: true }).fill(day);
    if (time) {
        await open(page).getByRole('radio', { name: 'At a set time' }).click();
        await open(page).getByLabel('Time', { exact: true }).and(page.locator('input')).fill(time);
    }
    if (any) await any(open(page));
    await open(page).getByRole('button', { name: 'Add a date' }).click();
    await open(page).waitFor({ state: 'detached' });
}

export async function addCover(page, file = 'public/gfx/images/pictures/10.jpg') {
    const chooser = page.waitForEvent('filechooser');
    await page.getByRole('button', { name: /Add a cover photo/ }).click();
    await (await chooser).setFiles(file);
    await page.getByRole('button', { name: 'Use this photo' }).click();
    await page.getByRole('img', { name: 'Photo 1' }).waitFor();
}

export async function newInvitation(page, { type, name, description, rewards, content = ['Videos'], brief, day, time, at = async () => {} }) {
    if (type) await page.getByRole('radio', { name: new RegExp(`^${type}`) }).click();
    await page.getByLabel('Name', { exact: true }).fill(name);
    if (description) await page.getByLabel('Description').fill(description);
    await addCover(page);
    await at('offer');
    await page.getByRole('button', { name: 'Next: what they receive' }).click();
    for (const [i, [reward, words]] of Object.entries(rewards).entries()) {
        const field = page.getByLabel(reward, { exact: true }).and(page.locator('textarea, input'));
        if (i > 0) await page.getByRole('button', { name: reward, exact: true }).click();
        await field.fill(words);
    }
    for (const kind of content) await page.getByRole('button', { name: new RegExp(`^${kind}`) }).click();
    if (brief) await page.getByLabel('What to show').fill(brief);
    await at('receive');
    await page.getByRole('button', { name: 'Next: who, when and where' }).click();
    await addDate(page, day, { time });
    await at('who');
    await page.getByRole('button', { name: 'Next: look at it' }).click();
    await page.getByRole('button', { name: 'Publish invitation' }).waitFor();
    await at('look');
}
