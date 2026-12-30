// Rewards instead of cash: the builder offers Experience, Product, Gift card
// and Custom terms (one or more, each with its own words; no cash anywhere),
// and the creator reads each with the not-part-of-any-payment note on custom
// terms. Changes data: reseed after.
import { newInvitation } from '../editor.mjs';

export default async function ({ as, go, shot, step, expect }) {
    const brand = await as('brand');

    step('builder: four rewards, no cash');
    await go(brand, '/invitations/new');
    await newInvitation(brand, {
        name: 'Rooftop launch night',
        rewards: {
            Experience: 'Dinner and drinks for two on the rooftop.',
            'Gift card': 'A gift card for the bar to come back with a friend.',
            'Custom terms': 'For a dedicated reel we propose a fee, to be agreed with you directly.',
        },
        brief: 'The rooftop at sunset and the summer cocktail list.',
        day: new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10),
        at: async (name) => {
            if (name !== 'receive') return;
            await brand.getByRole('button', { name: 'Product', exact: true }).waitFor();
            expect(await brand.getByRole('button', { name: /cash|comp\b/i }).count() === 0, 'no cash or comped option in the builder');
            await brand.getByText(/does not handle, hold or guarantee any payment\./).waitFor();
            await shot(brand, 'terms-1-builder', { full: true });
        },
    });
    await brand.getByRole('button', { name: 'Publish invitation' }).click();
    await brand.getByRole('heading', { name: 'Rooftop launch night' }).first().waitFor();
    // The name stands in the preview too: the page itself has a code.
    await brand.waitForURL(/\/invitations\/E[A-Z]{4}/);
    const code = new URL(brand.url()).pathname.split('/').pop();
    await shot(brand, 'terms-2-brand-invitation');

    step('the creator reads the rewards');
    const creator = await as('influencer');
    await go(creator, '/discover/' + code);
    await creator.getByText('What you receive').waitFor();
    await creator.getByText('Dinner and drinks for two on the rooftop.').waitFor();
    await creator.getByText(/Issued and honoured by Harbour Kitchen/).waitFor();
    await creator.getByText(/is not part of any payment/).waitFor();
    expect(await creator.getByText(/€|complimentary|comped/i).count() === 0, 'no euro figure or comped wording');
    await shot(creator, 'terms-3-creator', { full: true });
}
