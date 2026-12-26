// Plans (user decision 2026-12-25): the price list on the Download page, a
// brand's own plan (free months, paying at the sandbox's made-up Stripe,
// changing, ending and keeping it), what a limit set in the admin does, and the
// link that brings in another business. Reseed after.
//   bin/browse run plans-v2 --width mobile|desktop
export default async function ({ as, go, shot, step, expect, allow }) {
    // What the plan leaves out is refused.
    allow(/403 (GET|POST) .*\/api\/v1\/house\/|status of 403/);
    const settled = (page) => page.waitForTimeout(700);
    const main = (page) => page.getByRole('main');
    const sheet = (page) => page.getByRole('dialog');

    step('the Download page shows the plans');
    const guest = await as('guest');
    guest.setDefaultTimeout(8_000);
    await go(guest, '/download');
    await guest.getByRole('heading', { name: 'Plans', exact: true }).scrollIntoViewIfNeeded();
    for (const words of ['€0', '€69', '€99', '3 months free', 'Included in every plan']) await guest.getByText(words, { exact: true }).waitFor();
    await settled(guest);
    await shot(guest, 'plans-1-download', { full: true });

    step('a brand sees its free months');
    const brand = await as('brand');
    brand.setDefaultTimeout(8_000);
    await go(brand, '/settings');
    await main(brand).getByRole('button', { name: 'Your plan' }).click();
    await main(brand).getByRole('heading', { name: 'Your plan', level: 1 }).waitFor();
    await main(brand).getByText(/^Free until .* unless you choose a plan\.$/).waitFor();
    const link = await main(brand).getByText(/\/join\/brand\?from=B[A-Z]{4}$/).innerText();
    await settled(brand);
    await shot(brand, 'plans-2-free-months', { full: true });

    step('it chooses Plus, pays there and comes back');
    await main(brand).getByRole('button', { name: 'Choose Plus' }).click();
    await brand.getByText('You’re on Plus now').waitFor();
    await brand.waitForURL((u) => u.pathname === '/settings/plan' && u.search === '');
    await main(brand).getByText(/^Until .* Then Plus for €69 a month, without VAT\.$/).waitFor();
    await main(brand).getByText('Paid with Visa •••• 4242').waitFor();
    await settled(brand);
    await shot(brand, 'plans-3-subscribed', { full: true });

    step('it changes to Pro, ends it and keeps it after all');
    await main(brand).getByRole('button', { name: 'Change to Pro' }).click();
    await sheet(brand).getByText(/^Pro starts now\./).waitFor();
    await settled(brand);
    await shot(brand, 'plans-4-change');
    await sheet(brand).getByRole('button', { name: 'Change to Pro' }).click();
    await main(brand).getByText(/^Nothing to pay until .* Then €99 a month, without VAT\.$/).waitFor();
    await main(brand).getByRole('button', { name: 'Change to Free' }).click();
    await sheet(brand).getByRole('button', { name: 'End it' }).click();
    await main(brand).getByText('Ends soon').waitFor();
    await settled(brand);
    await shot(brand, 'plans-5-ends', { full: true });
    await main(brand).getByRole('button', { name: 'Keep Pro' }).first().click();
    await main(brand).getByText(/^Nothing to pay until /).waitFor();

    step('a brand that pays sees its invoices');
    const ines = await as('team');
    ines.setDefaultTimeout(8_000);
    await go(ines, '/settings');
    await main(ines).getByRole('button', { name: /Change brand/ }).click();
    await sheet(ines).getByRole('button', { name: /Rooftop 22/ }).click();
    await main(ines).getByRole('heading', { name: 'Rooftop 22', level: 1 }).waitFor();
    await go(ines, '/settings/plan');
    await main(ines).getByText('CE-0012').waitFor();
    await main(ines).getByText(/^€69 a month, without VAT\. The next payment is on /).waitFor();
    await settled(ines);
    await shot(ines, 'plans-6-invoices', { full: true });

    step('the admin limits Pro, and it shows where it counts');
    const admin = await as('admin');
    admin.setDefaultTimeout(8_000);
    await go(admin, '/admin/plans');
    await shot(admin, 'plans-7-admin', { full: true });
    await admin.getByLabel('Pro: Live invitations, at most').fill('1');
    await admin.getByLabel('Pro: The Club').uncheck();
    await admin.getByRole('button', { name: 'Save plans' }).click();
    await admin.getByText('Plans saved.').waitFor();
    await go(brand, '/invitations/new');
    await main(brand).getByText(/^Pro includes 1 live invitation at a time\./).waitFor();
    expect(await main(brand).getByRole('button', { name: 'Publish' }).isDisabled(), 'nothing more can be published');
    await settled(brand);
    await shot(brand, 'plans-8-full');
    await go(brand, '/club');
    await main(brand).getByText('Pro doesn’t include the Club.').waitFor();
    await settled(brand);
    await shot(brand, 'plans-9-club');
    await main(brand).getByRole('button', { name: 'See plans' }).click();
    await main(brand).getByRole('heading', { name: 'Your plan', level: 1 }).waitFor();
    // The features differ now, so every plan lists its own.
    await main(brand).getByText('1 live invitation', { exact: true }).waitFor();
    await settled(brand);
    await shot(brand, 'plans-10-limits', { full: true });
    await admin.getByLabel('Pro: Live invitations, at most').fill('');
    await admin.getByLabel('Pro: The Club').check();
    await admin.getByRole('button', { name: 'Save plans' }).click();
    await admin.getByText('Plans saved.').waitFor();

    step('the admin gives a brand a free month');
    await go(admin, '/admin/users?q=Harbour');
    await admin.locator('tr', { hasText: 'brand@sandbox.test' }).locator('a[href$="/edit"]').first().click(); // not somebody who works there
    await admin.getByLabel('Free months').scrollIntoViewIfNeeded();
    await settled(admin);
    await shot(admin, 'plans-12-admin-brand', { full: true });
    await admin.getByLabel('Note for the team').fill('For the photos');
    await admin.getByRole('button', { name: 'Give' }).click();
    await admin.getByText('For the photos').waitFor();

    step('its link says who invites');
    await go(guest, link.replace(/^[^/]+/, ''));
    await guest.getByText('Harbour Kitchen invites you').waitFor();
    await settled(guest);
    await shot(guest, 'plans-11-link');
}
