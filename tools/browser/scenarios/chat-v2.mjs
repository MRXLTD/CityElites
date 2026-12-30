// The v2 inbox and live chat: creator writes, the brand sees the unread badge,
// opens the thread and replies, and the reply appears for the creator without a reload.
export default async function ({ as, shot, step, expect, args }) {
    const mia = await as('guest');
    await mia.goto('/login');
    await mia.getByLabel('Email').fill('influencer@sandbox.test');
    await mia.getByRole('button', { name: 'Continue' }).click();
    await mia.getByRole('button', { name: 'Log in with password' }).click();
    await mia.getByLabel('Password').fill('password'); // a whole password at once, as a saved one: signs in by itself
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();

    step('creator opens the inbox and the confirmed brunch thread');
    await mia.getByRole('link', { name: 'Inbox' }).filter({ visible: true }).first().click();
    await mia.getByRole('heading', { name: 'Inbox', level: 1 }).waitFor();
    await shot(mia, 'chat-1-inbox');
    await mia.getByText('Sunday Brunch Club').first().click();
    await mia.getByLabel('Write a message').waitFor();

    step('creator sends a message');
    await mia.getByLabel('Write a message').fill('Hi! Is a table by the window possible?');
    // A computer sends with Enter; Shift+Enter begins a line. A phone's Return is always a line.
    if (args.width === 'desktop') {
        await mia.getByLabel('Write a message').press('Shift+Enter');
        await mia.keyboard.type('Thanks!');
        await mia.keyboard.press('Control+Enter');
        await mia.keyboard.type('Mia');
        expect((await mia.getByLabel('Write a message').inputValue()).endsWith('possible?\nThanks!\nMia'), 'both begin a new line');
        await mia.keyboard.press('Enter');
    } else await mia.getByRole('button', { name: 'Send', exact: true }).click();
    await mia.getByText('Is a table by the window possible?').waitFor();
    await shot(mia, 'chat-2-sent');

    step('brand sees the unread badge and the message');
    const brand = await as('brand');
    await brand.goto('/');
    await brand.getByRole('link', { name: 'Inbox' }).filter({ visible: true }).first().click();
    await brand.getByRole('img', { name: /\d unread/ }).or(brand.getByText(/\d unread/)).first().waitFor();
    await shot(brand, 'chat-3-brand-inbox');
    await brand.getByText('Sunday Brunch Club').first().click();
    await brand.getByText('Is a table by the window possible?').waitFor();

    step('brand replies and it arrives live for the creator, with its sound');
    let chimes = 0;
    mia.on('request', (r) => { if (r.url().includes('chime-conversation')) chimes++; });
    await brand.getByLabel('Write a message').fill('Of course, we will reserve it.');
    await brand.getByRole('button', { name: 'Send', exact: true }).click();
    await mia.getByText('we will reserve it').waitFor({ timeout: 25000 });
    await mia.waitForTimeout(500);
    expect(chimes === 1, `one sound while the conversation is open (${chimes})`);
    await shot(mia, 'chat-4-live-reply');
    await shot(brand, 'chat-5-brand-thread');

    step('creator can unsend within the window');
    await mia.getByRole('button', { name: 'Unsend' }).last().click();
    await brand.getByText('Is a table by the window possible?').waitFor({ state: 'detached', timeout: 25000 });
    expect(true, 'unsent message disappeared for the brand');
}
