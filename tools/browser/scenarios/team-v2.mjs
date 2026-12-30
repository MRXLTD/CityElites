// A brand's team (user decision 2026-12-25). Ines works for Harbour Kitchen, with
// one login for one brand (user decision 2026-12-26). The brand invites somebody,
// João joins with the emailed link and writes a message under his own name; Ines
// leaves, and her login goes with it. Reseed after.
//   bin/browse run team-v2 --width mobile|desktop
export default async function ({ as, go, shot, step, expect, allow }) {
    // The link of an invitation that was used; a login that is gone.
    allow(/404 GET .*\/team\/invitation|status of 404|401 GET .*\/api\/v1\/|status of 401/);
    const settled = (page) => page.waitForTimeout(500);
    const main = (page) => page.getByRole('main');
    const desk = (page, name) => main(page).getByRole('heading', { name, level: 1 }).waitFor();
    const inSheet = (page) => page.getByRole('dialog');

    step('somebody of the team logs in and works for the brand');
    const ines = await as('team');
    ines.setDefaultTimeout(8_000);
    await go(ines, '/');
    await desk(ines, 'Harbour Kitchen');
    await go(ines, '/settings');
    await main(ines).getByRole('button', { name: 'Support', exact: true }).waitFor();
    const order = ['Your profile', 'Manage team', 'Manage locations', 'App settings', 'Your plan', 'Privacy & security', 'Support'];
    const rows = (await main(ines).getByRole('button').allInnerTexts()).map((w) => w.trim()).filter((w) => order.includes(w));
    expect(rows.join() === order.join(), `the settings in their order, not ${rows.join(', ')}`);
    expect((await ines.getByRole('button', { name: /Change brand/ }).count()) === 0, 'one login, one brand');
    await settled(ines);
    await shot(ines, 'team-1-settings');

    step('a link to a booking opens for her as for the brand');
    const brand = await as('brand');
    brand.setDefaultTimeout(8_000);
    await go(brand, '/requests?scope=upcoming');
    await main(brand).getByRole('button', { name: /Sunday Brunch Club/ }).first().click();
    await brand.waitForURL(/\/requests\/C[A-Z]{4}$/);
    const booking = new URL(brand.url()).pathname;
    await go(ines, booking);
    await main(ines).getByRole('heading', { name: 'Sunday Brunch Club' }).first().waitFor();
    expect(new URL(ines.url()).pathname === booking, 'the page the link leads to');
    await settled(ines);
    await shot(ines, 'team-3-booking');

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

    step('what he writes stands under his first name for the team and for the creator (user decision 2026-12-30)');
    const words = 'Our terrace is open, see you soon.';
    await go(joao, booking.replace('/requests/', '/inbox/'));
    await joao.getByRole('textbox', { name: /message/i }).fill(words);
    await joao.getByRole('button', { name: 'Send', exact: true }).click();
    await main(joao).getByText(words).waitFor();
    expect((await main(joao).getByText('João', { exact: true }).count()) === 0, 'no name on what he wrote himself');
    await go(brand, booking.replace('/requests/', '/inbox/'));
    await main(brand).getByText(words).waitFor();
    await main(brand).getByText('João', { exact: true }).waitFor();
    await settled(brand);
    await shot(brand, 'team-8-chat');
    const mia = await as('influencer');
    mia.setDefaultTimeout(8_000);
    await go(mia, booking.replace('/requests/', '/inbox/'));
    await main(mia).getByText(words).waitFor();
    await main(mia).getByText('João', { exact: true }).waitFor();
    expect((await main(mia).getByText('João Pinto').count()) === 0, 'his first name alone');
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

    step('she leaves, and her login goes with it');
    await go(ines, '/house/team');
    await main(ines).getByRole('button', { name: /Ines Duarte/ }).click();
    await inSheet(ines).getByRole('button', { name: 'Leave the team' }).click();
    await main(ines).getByRole('heading', { name: 'Leave the team' }).waitFor();
    await main(ines).getByText(/your login is deleted too/).waitFor();
    await settled(ines);
    await shot(ines, 'team-10-leave');
    await main(ines).getByRole('button', { name: 'Leave the team' }).click();
    await ines.getByText('You left the team of Harbour Kitchen').waitFor();
    await ines.waitForURL((u) => !u.pathname.startsWith('/me'));
}
