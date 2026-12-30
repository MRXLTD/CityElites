// A creator keeps brands with the heart on their profile and finds them again in
// Discover under Saved, with what they offer (user decision 2026-12-26). Changes data: reseed after.
export default async function ({ as, go, shot, step, expect }) {
    const mia = await as('influencer');

    step('nobody saved yet: Saved says how');
    await go(mia, '/discover');
    await mia.getByRole('button', { name: 'Saved', exact: true }).click();
    await mia.getByText('No brand saved yet').waitFor();

    step('the heart on a brand');
    await go(mia, '/harbour-kitchen');
    await mia.getByRole('button', { name: 'Save Harbour Kitchen' }).click();
    await mia.getByRole('button', { name: 'Remove Harbour Kitchen from your saved brands' }).waitFor();
    await shot(mia, 'saved-1-profile');

    step('Discover, Saved: the brand and only its invitations');
    await go(mia, '/discover');
    await mia.getByRole('button', { name: 'Saved', exact: true }).click();
    const kept = mia.getByRole('region', { name: 'Saved brands' });
    await kept.getByText('Harbour Kitchen').first().waitFor();
    await mia.getByText('Tasting menu for two').first().waitFor();
    await mia.waitForTimeout(500);
    expect((await mia.evaluate(() => document.documentElement.scrollWidth - innerWidth)) <= 0, 'nothing runs off the side');
    await mia.getByRole('heading', { name: 'Saved brands' }).evaluate((e) => e.scrollIntoView({ block: 'center' }));
    await shot(mia, 'saved-2-discover');

    step('taken off there: it is gone at once');
    await kept.getByRole('button', { name: 'Remove Harbour Kitchen from your saved brands' }).click();
    await mia.getByText('No brand saved yet').waitFor();
}
