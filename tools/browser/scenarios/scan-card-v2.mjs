// Card check-in: the brand scans Mia's Member card (a stubbed QR detector on
// the fake camera "sees" the card's link), compares the photo on the confirm
// screen, and checks today's brunch in. Data-changing: reseed after.
export default async function ({ as, go, shot, step, expect }) {
    step('find Mia’s member code and today’s booking');
    const mia = await as('influencer');
    await go(mia, '/');
    const card = await mia.evaluate(async () => (await fetch('/api/v1/me/card', { credentials: 'include', headers: { Accept: 'application/json' } })).json());
    const member = card.url.match(/(M[A-Z]{4})$/)[1];

    step('the brand scans the card: the confirm screen shows Mia and the booking, nothing is checked in yet');
    const brand = await as('brand');
    // The camera "sees" the card's QR: its upper-cased profile link, as on the card.
    await brand.addInitScript((value) => {
        window.BarcodeDetector = class {
            async detect() { return [{ rawValue: value }]; }
        };
    }, card.url.toUpperCase());
    await brand.goto('/');
    await brand.getByRole('heading', { name: 'Harbour Kitchen' }).waitFor();
    await brand.getByRole('button', { name: 'Scan' }).filter({ visible: true }).first().click();
    await brand.getByRole('heading', { name: 'Scan a card' }).waitFor();
    await brand.getByRole('button', { name: 'Start camera' }).click();
    await brand.getByRole('heading', { name: 'Check in' }).waitFor();
    await brand.getByText('Mia Travels').first().waitFor();
    await brand.getByText('Check that this is the person in front of you.').waitFor();
    await brand.getByText('Sunday Brunch Club').first().waitFor();
    await shot(brand, 'scan-1-confirm');
    const before = await brand.evaluate(async () => (await fetch('/api/v1/collaborations?scope=today', { credentials: 'include', headers: { Accept: 'application/json' } })).json());
    expect(before.data.some((c) => c.status === 'confirmed'), 'still confirmed before the brand confirms');

    step('the brand confirms: Mia is checked in');
    await brand.getByRole('button', { name: 'Check in' }).first().click();
    await brand.getByText('Mia Travels is checked in').waitFor();
    await shot(brand, 'scan-2-checked-in');

    step('scanning the card again finds no booking left to check in today');
    await brand.getByRole('button', { name: 'Scan another' }).click();
    await brand.getByRole('button', { name: 'Start camera' }).click();
    // Another day's booking or an invitation without one can still be used (user decision 2026-12-30).
    await brand.getByText(/^Mia (isn’t booked for today|has no booking with you today)/).waitFor();
    expect((await brand.getByText('Today with you').count()) === 0, 'nothing left for today');
    await shot(brand, 'scan-3-none-left');
    expect(member.length === 5, `member code read from the card (${member})`);
}
