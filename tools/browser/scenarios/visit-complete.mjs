// Two-party on-site completion, end to end, through the real UI:
// influencer generates a code on /offers → brand opens the visit from the
// chat event card and types the PIN → both see the visit completed.
// Fixture: the "Sunday Brunch Club" visit scheduled for today (BrowserSeed).
// Mutates the sandbox — run `bin/browse seed` to reset afterwards.
export default async function ({ as, go, shot, step, expect }) {
    const influencer = await as('influencer');
    const brand = await as('brand');

    step('influencer opens Upcoming Visits → Complete Offer');
    await go(influencer, '/offers');
    await influencer.locator('.upcoming-visit-row').first().click();
    const pinEl = influencer.locator('#visit-complete-pin-display');
    await pinEl.waitFor({ state: 'visible' });
    await influencer.waitForFunction(() => /^\d{4}$/.test(document.querySelector('#visit-complete-pin-display')?.textContent.trim()));
    const pin = (await pinEl.textContent()).trim();
    expect(await influencer.locator('#visit-complete-qr-img').isVisible(), 'QR code is rendered');
    await shot(influencer, 'visit-complete-code');

    step(`brand opens the visit card in chat and enters PIN ${pin}`);
    await go(brand, '/chats/4');
    await brand.locator('.chat-event-card-clickable[data-visit-id]').last().click();
    await brand.locator('#visit-complete-pin-input').waitFor({ state: 'visible' });
    await shot(brand, 'visit-complete-scan');
    await brand.fill('#visit-complete-pin-input', pin);
    await brand.click('#visit-complete-pin-submit');
    await brand.waitForTimeout(1500);
    await shot(brand, 'visit-complete-done');

    step('both sides now see the visit completed');
    const status = await brand.evaluate(async () => {
        const id = document.querySelector('.chat-event-card-clickable[data-visit-id]').dataset.visitId;
        return (await (await fetch('/visits/' + id, { headers: { Accept: 'application/json' } })).json()).status;
    });
    expect(status === 'completed', `visit status is completed (got ${status})`);
}
