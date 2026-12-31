// What came of an invitation and everything creators delivered, and how both look
// once the plan leaves them out, with the numbers on Home, advertisements and
// invitations for a status (user decision 2026-12-31). Reseed after.
//   bin/browse run results-v2 --width mobile|desktop
export default async function ({ as, go, shot, step, expect, allow }) {
    allow(/403 (GET|POST) .*\/api\/v1\/house\/|status of 403/);
    const settled = (page) => page.waitForTimeout(700);
    const main = (page) => page.getByRole('main');

    step('Home leads to everything creators delivered');
    const brand = await as('brand');
    brand.setDefaultTimeout(8_000);
    await go(brand, '/');
    await main(brand).getByRole('heading', { name: 'How it’s going' }).waitFor();
    await settled(brand);
    await shot(brand, 'results-1-home', { full: true });
    await main(brand).getByRole('button', { name: /^Your content/ }).click();
    await brand.waitForURL((u) => u.pathname === '/house/content');
    await main(brand).getByRole('link', { name: 'https://instagram.com/p/winepairing' }).waitFor();
    await settled(brand);
    await shot(brand, 'results-2-content', { full: true });

    step('all of it comes as one file');
    const [file] = await Promise.all([brand.waitForEvent('download'), brand.getByRole('button', { name: 'Download all' }).filter({ visible: true }).first().click()]);
    expect(file.suggestedFilename().endsWith('.zip'), 'One ZIP');

    step('an invitation says what came of it');
    await go(brand, '/invitations');
    await main(brand).getByRole('button', { name: /Wine pairing night/ }).first().click();
    await main(brand).getByRole('heading', { name: 'Results' }).waitFor();
    await main(brand).getByText('Audience reached').waitFor();
    await settled(brand);
    await shot(brand, 'results-3-invitation', { full: true });
    const page = new URL(brand.url()).pathname;
    await main(brand).getByRole('button', { name: 'See the content' }).click();
    await main(brand).getByRole('link', { name: 'https://instagram.com/p/winepairing' }).waitFor();
    expect(/[?&]invitation=E[A-Z]{4}/.test(brand.url()), 'Of this invitation alone');

    step('the admin leaves them to a new, larger plan');
    const admin = await as('admin');
    admin.setDefaultTimeout(8_000);
    await go(admin, '/admin/plans');
    await admin.locator('#new-name').fill('Max');
    await admin.locator('#new-price').fill('149');
    await admin.locator('#new-price-gbp').fill('129');
    await admin.getByRole('button', { name: 'Add plan' }).click();
    await admin.getByLabel('Max: The Club', { exact: true }).waitFor();
    for (const name of ['How it’s going', 'Advertisements', 'Results of an invitation', 'Invitations by status', 'All content in one place']) {
        for (const plan of ['Free', 'Plus', 'Pro']) await admin.getByLabel(`${plan}: ${name}`, { exact: true }).uncheck();
    }
    await shot(admin, 'results-4-admin', { full: true });
    await admin.getByRole('button', { name: 'Save plans' }).click();
    await admin.getByText('Plans saved.').waitFor();

    step('a brand on a smaller one sees them, dimmed, with the plan that has them');
    const included = main(brand).getByText(/Included in Max/).first();
    await go(brand, '/');
    await main(brand).getByRole('heading', { name: 'How it’s going' }).waitFor();
    await settled(brand);
    await shot(brand, 'results-5-home-without', { full: true });
    await go(brand, '/house/content');
    await settled(brand);
    await shot(brand, 'results-6-content-without');
    await go(brand, '/invitations/new');
    await included.waitFor();
    await settled(brand);
    await shot(brand, 'results-7-builder', { full: true });
    await go(brand, page);
    await main(brand).getByRole('heading', { name: 'Results' }).waitFor();
    await settled(brand);
    await shot(brand, 'results-8-invitation-without', { full: true });
    await go(brand, `${page}/edit`);
    await settled(brand);
    await shot(brand, 'results-9-edit', { full: true });
}
