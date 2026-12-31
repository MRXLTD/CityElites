// The first login (user decision 2026-12-25): what a membership needs, one step
// at a time and none to skip, then the app. A brand then looks around while our team looks
// at it: publishing waits for the approval. Reseed after.
//   bin/browse run setup-v2 --width mobile|desktop
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const LOG = new URL('../../../storage/logs/laravel.log', import.meta.url);
const picture = fileURLToPath(new URL('../../../public/gfx/images/site/face-4.webp', import.meta.url));
const logo = fileURLToPath(new URL('../../../public/icon-512.png', import.meta.url));

export default async function ({ as, go, shot, step, expect, allow }) {
    // A step that is not right yet is refused on purpose.
    allow(/422 (POST|PATCH) .*\/api\/v1\/|status of 422/);
    const logIn = async (page, email) => {
        await go(page, '/login');
        await page.getByLabel('Email').fill(email);
        await page.getByRole('button', { name: 'Continue' }).click();
        // Nobody new has a password: the code comes at once (user decision 2026-12-31).
        await page.getByRole('heading', { name: 'Check your email' }).waitFor();
        await page.waitForTimeout(500);
        const codes = [...readFileSync(LOG, 'utf8').matchAll(/Subject: (\d{6}) is your /g)];
        await page.getByLabel('Login code').pressSequentially(codes.at(-1)[1]);
    };
    const at = (page, name) => page.getByRole('heading', { name, exact: true }).waitFor();
    const next = (page, name = 'Continue') => page.getByRole('button', { name, exact: true }).click();
    const phone = (page, label) => page.getByRole('group', { name: label }).getByRole('textbox');
    const settled = (page) => page.waitForTimeout(500);

    const choose = async (page, name, steps) => {
        await at(page, 'Create a password');
        await page.getByText(`Step 1 of ${steps}`).waitFor();
        await page.getByLabel('Password', { exact: true }).fill('long-lunches-7');
        await page.getByLabel('Repeat password').fill('long-lunches-8');
        await page.getByText(/match/).waitFor();
        expect(await page.getByRole('button', { name: 'Continue', exact: true }).isDisabled(), 'both have to be the same');
        await page.getByLabel('Repeat password').fill('long-lunches-7');
        await settled(page);
        await shot(page, name);
        await next(page);
    };

    step('a creator: a password, then the photo');
    const nora = await as('guest');
    nora.setDefaultTimeout(8_000);
    await logIn(nora, 'new@sandbox.test');
    await choose(nora, 'setup-0-password', 6);
    await at(nora, 'Your photos');
    // Back a step and on again (user decision 2026-12-31): the password stays as it is.
    const back = nora.getByRole('button', { name: 'Back to the step before' });
    await back.click();
    await at(nora, 'Create a password');
    await nora.getByText('Step 1 of 6').waitFor();
    expect((await back.count()) === 0, 'the first step has no way back');
    await settled(nora);
    await shot(nora, 'setup-0b-back');
    await next(nora);
    await at(nora, 'Your photos');
    await nora.getByText('Step 2 of 6').waitFor();
    expect(await nora.getByRole('button', { name: 'Continue', exact: true }).isDisabled(), 'no photo, no way on');
    expect((await nora.getByRole('navigation').count()) === 0, 'no menu yet');
    await settled(nora);
    await shot(nora, 'setup-1-photo');
    for (const path of ['/discover', '/settings', '/harbour-kitchen', '/']) {
        await go(nora, path);
        await at(nora, 'Your photos');
    }
    await nora.locator('input[type=file]').setInputFiles(picture);
    await nora.getByRole('button', { name: 'Use this photo' }).click();
    await nora.getByRole('button', { name: 'Reframe' }).waitFor();
    await settled(nora);
    await shot(nora, 'setup-2-photo-first');
    for (let n = 2; n <= 5; n++) {
        await nora.getByRole('button', { name: 'Add a photo' }).click();
        await nora.locator('input[type=file]').setInputFiles(n % 2 ? picture : logo);
        await nora.getByRole('button', { name: 'Use this photo' }).click();
        await nora.getByRole('button', { name: `Photo ${n}`, exact: true }).waitFor();
        await settled(nora);
    }
    expect((await nora.getByRole('button', { name: 'Add a photo' }).count()) === 0, 'five are the most');
    await nora.getByRole('button', { name: 'Remove photo' }).click();
    await nora.getByRole('dialog').getByRole('button', { name: 'Remove photo' }).click();
    await nora.getByRole('button', { name: 'Photo 5', exact: true }).waitFor({ state: 'detached' });
    await at(nora, 'Your photos');
    await settled(nora);
    await shot(nora, 'setup-2-photo-chosen');
    await next(nora);

    step('name and city, as they applied');
    await at(nora, 'Your name');
    expect((await nora.getByLabel('Name', { exact: true }).inputValue()) === 'Nora Lind', 'their name is there');
    expect((await nora.getByLabel('City').inputValue()).startsWith('Lisbon'), 'and their city');
    // Chosen once: the one we made is there, a taken one is refused at once.
    const username = nora.getByLabel('Username');
    expect((await username.inputValue()) === 'noralind', 'the username we made is there');
    await nora.getByText(/\/noralind\. You can’t change it later/).waitFor();
    await username.fill('Mia Travels');
    await nora.getByText('This username is taken.').waitFor();
    expect(await nora.getByRole('button', { name: 'Continue', exact: true }).isDisabled(), 'a taken one goes no further');
    await shot(nora, 'setup-3-name-taken');
    await username.fill('Nora.Lind');
    expect((await username.inputValue()) === 'nora-lind', 'written as it will be');
    await nora.getByText(/\/nora-lind is free/).waitFor();
    await settled(nora);
    await shot(nora, 'setup-3-name');
    await next(nora);

    step('an account of their own');
    await at(nora, 'Your social media profiles');
    expect((await nora.getByLabel('Instagram handle').inputValue()) === 'noralind', 'the handle they applied with');
    expect(await nora.getByText('Your code').count() === 0, 'nothing to show: the handle is enough');
    await nora.getByLabel('Instagram handle').fill('');
    expect(await nora.getByRole('button', { name: 'Continue', exact: true }).isDisabled(), 'one account is needed');
    await nora.getByLabel('Instagram handle').fill('noralind');
    await settled(nora);
    await shot(nora, 'setup-4-accounts', { full: true });
    await next(nora);

    step('birthday');
    await at(nora, 'Your birthday');
    const day = nora.getByLabel('Date of birth');
    expect((await day.inputValue()) === '12.04.1996', 'the birthday they applied with, as dd.mm.yyyy');
    await day.fill('31/02/1996');
    await day.blur();
    await nora.getByText('Please enter a date as dd.mm.yyyy.').waitFor();
    await day.fill('');
    await day.pressSequentially('12042012');
    expect((await day.inputValue()) === '12.04.2012', 'the dots come by themselves');
    await next(nora);
    await nora.getByText(/You have to be 18 or older/).waitFor();
    await shot(nora, 'setup-7-birthday');
    await day.fill('1996-04-12');
    await next(nora);

    step('the last step: phone, and the terms');
    await at(nora, 'Your number');
    await nora.getByText('Last step').waitFor();
    await phone(nora, 'Phone number').fill('912345678');
    expect((await nora.getByRole('link', { name: 'terms of service' }).getAttribute('href')) === '/terms', 'the terms are linked');
    await settled(nora);
    await shot(nora, 'setup-8-phone');
    await next(nora, 'Finish');
    await nora.getByRole('heading', { name: /Hello/ }).waitFor();
    await settled(nora);
    await shot(nora, 'setup-9-home');

    step('Your profile keeps the number; the profile shows the account');
    await go(nora, '/me/account');
    await phone(nora, 'Phone number').waitFor();
    await shot(nora, 'setup-10-account', { full: true });
    await go(nora, '/nora-lind');
    await nora.getByRole('list', { name: 'Social media profiles' }).getByRole('link', { name: /noralind/ }).waitFor();
    await shot(nora, 'setup-11-profile');

    step('a brand: picture, first location, contact');
    const rui = await as('guest');
    rui.setDefaultTimeout(8_000);
    await logIn(rui, 'newbrand@sandbox.test');
    await choose(rui, 'setup-0-password-brand', 4);
    await at(rui, 'Your brand');
    await rui.getByText('Step 2 of 4').waitFor();
    await rui.locator('input[type=file]').setInputFiles(logo);
    await rui.getByRole('button', { name: 'Use this photo' }).click();
    await rui.getByRole('button', { name: 'Reframe' }).waitFor();
    await rui.getByLabel('Username').fill('casa-verde-lisbon');
    await rui.getByText(/\/casa-verde-lisbon is free/).waitFor();
    await settled(rui);
    await shot(rui, 'setup-12-brand');
    await next(rui);
    await at(rui, 'First location');
    await rui.getByRole('searchbox').fill('Rua');
    await settled(rui);
    await rui.locator('form').getByRole('button').filter({ hasText: /\w/ }).first().waitFor();
    await settled(rui);
    await shot(rui, 'setup-12-location');
    await rui.locator('form').getByRole('button').filter({ hasNotText: 'Continue' }).first().click();
    await rui.getByText('Rua Augusta 100, Lisbon').waitFor();
    await settled(rui);
    await shot(rui, 'setup-13-location-added');
    await next(rui);
    await at(rui, 'How we reach you');
    expect((await rui.getByLabel('Your name').count()) === 0, 'who registered is not asked again');
    await phone(rui, 'Phone number').fill('912345679');
    await shot(rui, 'setup-14-contact');
    await next(rui, 'Finish');

    step('they look around while we look at them');
    await rui.getByRole('heading', { name: 'Casa Verde' }).waitFor();
    await rui.getByText('We’re looking at your brand').waitFor();
    await settled(rui);
    await shot(rui, 'setup-15-desk');
    await go(rui, '/invitations/new');
    await rui.getByText(/As soon as your brand is approved/).waitFor();
    await shot(rui, 'setup-16-waiting');

    step('an admin approves the brand');
    const admin = await as('admin');
    admin.setDefaultTimeout(8_000);
    await go(admin, '/admin/membership');
    await shot(admin, 'setup-17-queue', { full: true });
    await admin.getByRole('row', { name: /Casa Verde/ }).getByRole('link', { name: /Review/ }).click();
    await shot(admin, 'setup-18-review', { full: true });
    await admin.getByRole('button', { name: /Approve/ }).click();
    await admin.locator('.alert.success').waitFor();
    await rui.reload();
    await rui.getByText(/As soon as your brand is approved/).waitFor({ state: 'detached' });
    await go(rui, '/');
    await rui.getByRole('heading', { name: /^Welcome, / }).waitFor();
    await shot(rui, 'setup-19-welcome');
    await rui.getByRole('button', { name: 'Let’s begin' }).click();
    await rui.getByRole('heading', { name: 'Casa Verde' }).waitFor();
    expect((await rui.getByText('We’re looking at your brand').count()) === 0, 'the note is gone');
}
