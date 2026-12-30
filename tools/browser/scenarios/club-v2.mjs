// The Club: a brand meets the members (creators), searches and filters,
// opens a member's profile and reaches Invite.
export default async function ({ as, shot, step, expect }) {
    step('the brand opens the Club: from the menu, on phones from its card on Home');
    const brand = await as('brand');
    await brand.goto('/');
    await brand.getByRole('heading', { name: 'Harbour Kitchen' }).waitFor();
    await shot(brand, 'club-0-desk-tabs');
    const small = brand.viewportSize().width < 768;
    const inMenu = brand.getByRole('link', { name: 'Club', exact: true }).filter({ visible: true });
    expect((await inMenu.count()) === (small ? 0 : 1), 'the Club is in the menu from tablets up only');
    expect((await brand.getByRole('link', { name: 'Invitations', exact: true }).filter({ visible: true }).count()) >= 1, 'the menu says Invitations');
    if (small) await brand.getByRole('button', { name: /The Club/ }).click();
    else await inMenu.click();
    await brand.getByRole('heading', { name: 'The Club' }).first().waitFor();
    if (small) {
        await brand.getByRole('button', { name: 'Back', exact: true }).click();
        await brand.getByRole('heading', { name: 'Harbour Kitchen' }).waitFor();
        await brand.getByRole('button', { name: /The Club/ }).click();
    }
    await brand.getByRole('heading', { name: 'The Club' }).first().waitFor();
    const mia = brand.getByRole('button').filter({ hasText: 'Mia Travels' });
    const leo = brand.getByRole('button').filter({ hasText: 'Leo Eats' });
    await mia.waitFor();
    await leo.waitFor();
    expect(await mia.getByText('An audience of 168K').count() === 1 && await leo.getByText('An audience of 9K').count() === 1, 'audiences in words, rounded (168K, 9K)');
    // City Elites stand in a row of their own, above everybody else (user decision 2026-12-26).
    const [top, rest] = [await brand.getByRole('region', { name: 'City Elites' }).boundingBox(), await brand.getByRole('region', { name: 'Members' }).boundingBox()];
    expect(top && rest && top.y + top.height <= rest.y, 'City Elites come first, in their own row');
    expect(await brand.getByRole('region', { name: 'City Elites' }).getByRole('button').filter({ hasText: 'Leo Eats' }).count() === 1 && await brand.getByRole('region', { name: 'Members' }).getByText('Leo Eats').count() === 0, 'nobody stands in both');
    await brand.waitForTimeout(300);
    await shot(brand, 'club-1-members');

    step('search and filters narrow the members');
    await brand.getByRole('searchbox', { name: 'Name or handle' }).fill('leo');
    await mia.waitFor({ state: 'detached' });
    await leo.waitFor();
    await brand.getByRole('searchbox', { name: 'Name or handle' }).fill('');
    await mia.waitFor();
    // Phones keep the filters behind a button (the people come first); wider screens show them.
    const filters = brand.getByRole('button', { name: 'Filters', exact: true });
    const phone = await filters.isVisible();
    if (phone) await filters.click();
    await brand.getByRole('radio', { name: '50K+' }).click();
    if (phone) {
        await shot(brand, 'club-2-filters');
        await brand.getByRole('button', { name: 'Done' }).click();
    }
    await leo.waitFor({ state: 'detached' });
    await shot(brand, 'club-3-filtered');
    if (phone) {
        await filters.click();
        await brand.getByRole('button', { name: 'Clear' }).click();
        await brand.getByRole('button', { name: 'Done' }).click();
    } else {
        await brand.getByRole('radio', { name: 'Any' }).click();
    }
    await leo.waitFor();

    if (!phone) {
        step('platforms and niches wait behind More filters, which counts what is chosen there');
        const more = brand.getByRole('button', { name: 'More filters' });
        const pills = brand.getByRole('group', { name: 'Platform' });
        expect(!(await pills.isVisible()) && await more.getAttribute('aria-expanded') === 'false', 'closed at first');
        const heights = await brand.evaluate(() => [...document.querySelectorAll('[aria-label=Show], [aria-label=Audience], [aria-label=Order], [aria-controls=club-more]')].filter((e) => e.offsetWidth).map((e) => Math.round(e.getBoundingClientRect().height)));
        expect(heights.length === 4 && new Set(heights).size === 1, `all as high as each other (${heights})`);
        await more.click();
        await shot(brand, 'club-5-more');
        await pills.getByRole('button', { name: 'TikTok' }).click();
        await leo.waitFor({ state: 'detached' });
        await more.click();
        expect(!(await pills.isVisible()) && /1/.test(await more.textContent()), 'closed again, it says that one is on');
        await shot(brand, 'club-6-one-on');
        await more.click();
        await pills.getByRole('button', { name: 'All platforms' }).click();
        await leo.waitFor();
    }

    step('a member opens to their profile with Invite');
    await leo.click();
    await brand.getByRole('heading', { name: 'Leo Eats' }).waitFor();
    await brand.getByRole('button', { name: 'Invite' }).waitFor();
    await shot(brand, 'club-4-profile');
}
