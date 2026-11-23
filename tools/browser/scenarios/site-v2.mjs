// The public pages: the top menu (phone: the full-screen index), How it works
// with its side switch, About, and sending the Contact form. Run at mobile and
// desktop. Changes data (one contact message): reseed after.
export default async function ({ as, go, shot, step, expect }) {
    const page = await as('guest');
    const phone = (page.viewportSize()?.width ?? 1280) < 1024;
    const menu = (name) => (phone ? page.getByRole('dialog', { name: 'Menu' }) : page.getByRole('navigation', { name: 'Main' }).first()).getByRole('link', { name: new RegExp(name) });
    const open = async (name) => {
        if (phone) {
            await page.getByRole('button', { name: 'Menu', exact: true }).click();
            await page.getByRole('dialog', { name: 'Menu' }).waitFor();
        }
        await menu(name).click();
    };

    step('landing with the top menu');
    await go(page, '/');
    await shot(page, 'site-1-home');

    if (phone) {
        step('the phone menu');
        await page.getByRole('button', { name: 'Menu', exact: true }).click();
        await page.getByRole('dialog', { name: 'Menu' }).waitFor();
        await page.waitForTimeout(300);
        await shot(page, 'site-2-menu');
        await page.keyboard.press('Escape');
        await page.getByRole('dialog', { name: 'Menu' }).waitFor({ state: 'detached' });
    }

    step('how it works');
    await open('How it works');
    await page.getByRole('heading', { name: 'From invitation to the door.', level: 1 }).waitFor();
    expect(new URL(page.url()).pathname === '/how-it-works', 'the menu goes to /how-it-works');
    await page.getByRole('radio', { name: 'Brands' }).or(page.getByRole('tab', { name: 'Brands' })).or(page.getByRole('button', { name: 'Brands', exact: true })).first().click();
    await page.getByText('Publish an invitation').waitFor();
    await page.getByText('Who can join?').click();
    await page.getByText('Every request is reviewed by a person').waitFor();
    await shot(page, 'site-3-how', { full: true });

    step('about');
    await open('About us');
    await page.getByRole('heading', { name: 'A club, not a coupon book.', level: 1 }).waitFor();
    await shot(page, 'site-4-about', { full: true });

    step('contact: send a message');
    await open('Contact');
    await page.getByRole('heading', { name: 'Talk to us.', level: 1 }).waitFor();
    await page.getByRole('radio', { name: 'A brand' }).or(page.getByRole('tab', { name: 'A brand' })).or(page.getByRole('button', { name: 'A brand', exact: true })).first().click();
    await page.getByLabel('Your name').fill('Ana Silva');
    await page.getByLabel('Email').fill('ana@example.com');
    await page.getByLabel(/Business or publication/).fill('Casa Ana');
    await page.getByLabel(/Message/).fill('We run a rooftop bar in Lisbon and would love to host creators.');
    await shot(page, 'site-5-contact', { full: true });
    await page.getByRole('button', { name: 'Send message' }).click();
    await page.getByRole('heading', { name: 'Message sent' }).waitFor();
    await shot(page, 'site-6-sent');

    step('the admin sees it');
    const admin = await as('admin');
    await go(admin, '/admin/messages');
    await admin.getByText('Ana Silva').first().waitFor();
    await shot(admin, 'site-7-admin');
}
