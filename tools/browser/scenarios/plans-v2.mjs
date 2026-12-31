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
    await guest.getByRole('heading', { name: 'Plans for brands' }).scrollIntoViewIfNeeded();
    for (const words of ['€0', '€69', '€99', '3 months free', 'VAT not applicable', '€57.02 without VAT', 'Included in every plan']) await guest.getByText(words, { exact: true }).waitFor();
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
    await main(brand).getByText(/^Until .* Then Plus for €69 a month, VAT included\.$/).waitFor();
    await main(brand).getByText('Paid with Visa •••• 4242').waitFor();
    await settled(brand);
    await shot(brand, 'plans-3-subscribed', { full: true });

    step('it changes to Pro, ends it and keeps it after all');
    await main(brand).getByRole('button', { name: 'Change to Pro' }).click();
    await sheet(brand).getByText(/^Pro starts now\./).waitFor();
    await settled(brand);
    await shot(brand, 'plans-4-change');
    await sheet(brand).getByRole('button', { name: 'Change to Pro' }).click();
    await main(brand).getByText(/^Nothing to pay until .* Then €99 a month, VAT included\.$/).waitFor();
    await main(brand).getByRole('button', { name: 'Change to Free' }).click();
    await sheet(brand).getByRole('button', { name: 'End it' }).click();
    await main(brand).getByText('Ends soon').waitFor();
    await settled(brand);
    await shot(brand, 'plans-5-ends', { full: true });
    await main(brand).getByRole('button', { name: 'Keep Pro' }).first().click();
    await main(brand).getByText(/^Nothing to pay until /).waitFor();

    step('a brand that pays sees its invoices');
    const rooftop = await as('rooftop');
    rooftop.setDefaultTimeout(8_000);
    await go(rooftop, '/settings/plan');
    await main(rooftop).getByText('CE-0012').waitFor();
    await main(rooftop).getByText(/^€69 a month, VAT included\. The next payment is on /).waitFor();
    await settled(rooftop);
    await shot(rooftop, 'plans-6-invoices', { full: true });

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
    // Said on the first of the four steps; that nothing more goes out is in PlansTest.
    await main(brand).getByRole('button', { name: 'See plans' }).waitFor();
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
    await admin.getByRole('tab', { name: 'Plan', exact: true }).click();
    await admin.getByLabel('Free months').scrollIntoViewIfNeeded();
    await settled(admin);
    await shot(admin, 'plans-12-admin-brand', { full: true });
    await admin.getByLabel('Note for the team').fill('For the photos');
    await admin.getByRole('button', { name: 'Give' }).click();
    await admin.getByText('For the photos').waitFor();

    step('a discount for new brands shows on the price list and on Home');
    await go(admin, '/admin/plans/discounts');
    await admin.getByRole('button', { name: 'New discount' }).click();
    await admin.getByLabel('Name', { exact: true }).first().waitFor();
    await admin.locator('#d-name').fill('Opening offer');
    await admin.getByText('€69 → €55.20').waitFor();
    await admin.getByRole('button', { name: 'Start discount' }).click();
    await admin.getByText('Opening offer runs now.').waitFor();
    for (const path of ['/download', '/']) {
        await go(guest, path);
        await guest.getByRole('heading', { name: 'Plans for brands' }).scrollIntoViewIfNeeded();
        for (const words of ['€55.20', '€79.20']) await guest.getByText(words, { exact: true }).waitFor();
        await guest.getByText('20% off').first().waitFor();
    }
    await settled(guest);
    await shot(guest, 'plans-13-discount', { full: true });
    admin.once('dialog', (d) => d.accept());
    await admin.getByRole('button', { name: 'End', exact: true }).click();
    await admin.getByText('Opening offer is over.').waitFor();

    step('a brand that pays: money back, another plan, and the end with the paid time');
    await go(admin, '/admin/payments');
    await admin.getByRole('row', { name: /CE-0012/ }).getByRole('button', { name: 'Refund' }).click();
    await admin.getByRole('dialog').getByLabel('Amount').fill('20');
    await settled(admin);
    await shot(admin, 'plans-15-refund');
    await admin.getByRole('dialog').getByRole('button', { name: 'Give it back' }).click();
    await admin.getByText(/€20 of CE-0012 is on its way back/).waitFor();
    await go(admin, '/admin/subscriptions?state=paying');
    await admin.getByRole('link', { name: 'Rooftop 22' }).click();
    await admin.getByLabel('Plan', { exact: true }).selectOption({ label: 'Pro, €99 a month' });
    await admin.getByLabel(/^Now, and they go on paying/).check();
    admin.once('dialog', (d) => d.accept());
    await admin.getByRole('button', { name: 'Change plan' }).click();
    await admin.getByText(/Rooftop 22 has Pro now/).waitFor();
    admin.once('dialog', (d) => d.accept());
    await admin.getByRole('button', { name: 'End after the paid time' }).click();
    await admin.getByText(/Nothing more is charged\. The plan stays until/).waitFor();
    await shot(admin, 'plans-16-subscription', { full: true });
    await admin.getByRole('button', { name: 'Let it go on' }).click();
    await admin.getByText('The subscription goes on.', { exact: true }).waitFor();

    step('with prices in pounds, visitors and the brand can choose the currency');
    await go(admin, '/admin/plans');
    for (const [plan, price] of [['Plus', '59'], ['Pro', '85']]) await admin.getByLabel(`${plan}: price a month in pounds`).fill(price);
    await admin.getByRole('button', { name: 'Save plans' }).click();
    await admin.getByText('Plans saved.').waitFor();
    await go(guest, '/download');
    await guest.getByRole('radio', { name: 'British Pound' }).click();
    for (const words of ['£59', '£85']) await guest.getByText(words, { exact: true }).waitFor();
    await settled(guest);
    await shot(guest, 'plans-14-pounds', { full: true });

    step('its link says who invites');
    await go(guest, link.replace(/^[^/]+/, ''));
    await guest.getByText('Harbour Kitchen invites you').waitFor();
    await settled(guest);
    await shot(guest, 'plans-11-link');
}
