// A brand's team and several brands with one login (user decisions 2026-12-25).
// Ines works for Harbour Kitchen and has a brand of her own, Rooftop 22: she
// changes between them, and a link changes over by itself. The brand invites
// somebody, João joins with the emailed link and writes a message under his own
// name; Ines leaves. Reseed after.
//   bin/browse run team-v2 --width mobile|desktop
export default async function ({ as, go, shot, step, expect, allow }) {
    // The link of an invitation that was used; a page of another of their brands.
    allow(/404 GET .*\/team\/invitation|status of 404|409 (GET|POST) .*\/api\/v1\/|status of 409/);
    const settled = (page) => page.waitForTimeout(500);
    const main = (page) => page.getByRole('main');
    const desk = (page, name) => main(page).getByRole('heading', { name, level: 1 }).waitFor();
    const brands = async (page) => {
        await go(page, '/settings');
        await main(page).getByRole('button', { name: /Change brand/ }).click();
        await page.getByRole('heading', { name: 'Your brands' }).waitFor();
    };
    const inSheet = (page) => page.getByRole('dialog');

    step('somebody of the team logs in and works for the brand');
    const ines = await as('team');
    ines.setDefaultTimeout(8_000);
    await go(ines, '/');
    await desk(ines, 'Harbour Kitchen');
    await go(ines, '/settings');
    await main(ines).getByText('team@sandbox.test').waitFor();
    await settled(ines);
    await shot(ines, 'team-1-settings');

    step('she changes to her own brand');
    await brands(ines);
    await settled(ines);
    await shot(ines, 'team-2-brands');
    await inSheet(ines).getByRole('button', { name: /Rooftop 22/ }).click();
    await desk(ines, 'Rooftop 22');
    expect(new URL(ines.url()).pathname === '/', 'on its first page');
    await ines.reload();
    await desk(ines, 'Rooftop 22');

    step('a link to a booking of the other brand changes over by itself');
    const brand = await as('brand');
    brand.setDefaultTimeout(8_000);
    await go(brand, '/requests?scope=upcoming');
    await main(brand).getByRole('button', { name: /Sunday Brunch Club/ }).first().click();
    await brand.waitForURL(/\/requests\/C[A-Z]{4}$/);
    const booking = new URL(brand.url()).pathname;
    await go(ines, booking);
    await ines.getByText('You’re now in Harbour Kitchen').waitFor();
    await main(ines).getByRole('heading', { name: 'Sunday Brunch Club' }).first().waitFor();
    expect(new URL(ines.url()).pathname === booking, 'the page the link leads to');
    await settled(ines);
    await shot(ines, 'team-3-changed-over');

    step('the brand sees its team and invites somebody');
    await go(brand, '/settings');
    await main(brand).getByRole('button', { name: 'Manage team' }).click();
    await main(brand).getByRole('heading', { name: 'Team', level: 1 }).waitFor();
    await main(brand).getByRole('button', { name: /Ines Duarte/ }).waitFor();
    await main(brand).getByRole('button', { name: /joao@sandbox\.test/ }).waitFor();
    await settled(brand);
    await shot(brand, 'team-4-team', { full: true });
    await main(brand).getByRole('button', { name: 'Invite', exact: true }).click();
    await inSheet(brand).getByLabel('Email').fill('rita@sandbox.test');
    await inSheet(brand).getByRole('button', { name: /Cascais/ }).click();
    await settled(brand);
    await shot(brand, 'team-5-invite');
    await inSheet(brand).getByRole('button', { name: 'Send invitation' }).click();
    await brand.getByText('Invitation sent to rita@sandbox.test').waitFor();
    await main(brand).getByRole('button', { name: /rita@sandbox\.test/ }).click();
    await inSheet(brand).getByRole('button', { name: 'Withdraw' }).click();
    await brand.getByText('Invitation withdrawn').waitFor();
    await main(brand).getByRole('button', { name: /rita@sandbox\.test/ }).waitFor({ state: 'detached' });

    step('and says where she works');
    await main(brand).getByRole('button', { name: /Ines Duarte/ }).click();
    await settled(brand);
    await shot(brand, 'team-6-member');
    await inSheet(brand).getByRole('button', { name: 'All locations' }).click();
    await inSheet(brand).getByRole('button', { name: 'Save', exact: true }).click();
    await inSheet(brand).waitFor({ state: 'detached' });
    await main(brand).getByRole('button', { name: /Ines Duarte.*All locations/ }).waitFor();

    step('somebody new joins with the emailed link');
    const joao = await as('guest');
    joao.setDefaultTimeout(8_000);
    await go(joao, '/team/sandbox-invite');
    await joao.getByRole('heading', { name: 'Join Harbour Kitchen' }).waitFor();
    expect(await joao.getByRole('button', { name: 'Join the team' }).isDisabled(), 'the name first');
    await joao.getByLabel('Your name').fill('João Pinto');
    await settled(joao);
    await shot(joao, 'team-7-join', { full: true });
    await joao.getByRole('button', { name: 'Join the team' }).click();
    await desk(joao, 'Harbour Kitchen');
    await go(await as('guest'), '/team/sandbox-invite');

    step('what he writes stands under his name for the team, and under the brand’s for the creator');
    const words = 'Our terrace is open, see you soon.';
    await go(joao, booking.replace('/requests/', '/inbox/'));
    await joao.getByRole('textbox', { name: /message/i }).fill(words);
    await joao.getByRole('button', { name: 'Send', exact: true }).click();
    await main(joao).getByText(words).waitFor();
    expect((await main(joao).getByText('João Pinto').count()) === 0, 'no name on what he wrote himself');
    await go(brand, booking.replace('/requests/', '/inbox/'));
    await main(brand).getByText(words).waitFor();
    await main(brand).getByText('João Pinto').waitFor();
    await settled(brand);
    await shot(brand, 'team-8-chat');
    const mia = await as('influencer');
    mia.setDefaultTimeout(8_000);
    await go(mia, booking.replace('/requests/', '/inbox/'));
    await main(mia).getByText(words).waitFor();
    expect((await main(mia).getByText('João Pinto').count()) === 0, 'a creator talks to the brand');
    // An open conversation keeps a worker of the test server busy.
    await Promise.all([brand.goto('about:blank'), mia.goto('about:blank')]);

    step('his own name and email, and no pausing of a brand that isn’t his');
    await go(joao, '/me/account');
    await main(joao).getByLabel('Your name').waitFor();
    expect((await main(joao).getByLabel('Your name').inputValue()) === 'João Pinto', 'his name');
    await settled(joao);
    await shot(joao, 'team-9-account', { full: true });
    await main(joao).getByRole('button', { name: 'Leave the team' }).click();
    await main(joao).getByText(/your login is deleted too/).waitFor();

    step('she leaves, and goes on with her own brand');
    await go(ines, '/house/team');
    await main(ines).getByRole('button', { name: /Ines Duarte/ }).click();
    await inSheet(ines).getByRole('button', { name: 'Leave the team' }).click();
    await main(ines).getByRole('heading', { name: 'Leave the team' }).waitFor();
    expect((await main(ines).getByText(/your login is deleted too/).count()) === 0, 'she has another brand');
    await settled(ines);
    await shot(ines, 'team-10-leave');
    await main(ines).getByRole('button', { name: 'Leave the team' }).click();
    await ines.getByText('You left the team of Harbour Kitchen').waitFor();
    await desk(ines, 'Rooftop 22');

    step('one more brand sets itself up, and the other stays a tap away');
    await brands(ines);
    await inSheet(ines).getByRole('button', { name: 'Add another brand' }).click();
    await inSheet(ines).getByLabel('Business name').fill('Casa do Mar');
    await settled(ines);
    await shot(ines, 'team-11-add');
    await inSheet(ines).getByRole('button', { name: 'Continue' }).click();
    await ines.getByRole('heading', { name: 'Your picture' }).waitFor();
    await settled(ines);
    await shot(ines, 'team-12-setup');
    await ines.getByRole('button', { name: 'Change brand' }).click();
    await inSheet(ines).getByRole('button', { name: /Rooftop 22/ }).click();
    await desk(ines, 'Rooftop 22');
    // From a desktop on, the foot of the side menu does it too.
    if (ines.viewportSize().width >= 1024) {
        await ines.getByRole('button', { name: 'Change brand' }).first().click();
        await inSheet(ines).getByText('Being reviewed').waitFor();
        await settled(ines);
        await shot(ines, 'team-13-sidebar');
    }
}
