import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { themes } from '@collabhub/tokens';

for (const theme of themes) {
  test.describe(`theme ${theme.name}`, () => {
    test('has no serious accessibility violations', async ({ page }) => {
      await page.goto(`/gallery?theme=${theme.name}`);
      await expect(page.locator('html')).toHaveAttribute('data-theme', theme.name);
      // No pinch zoom on phones: a user decision (2026-12-26).
      const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).disableRules(['meta-viewport']).analyze();
      const serious = results.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical');
      expect(serious.map((v) => `${v.id}: ${v.nodes.length} node(s)`)).toEqual([]);
    });

    test('matches the screenshot', async ({ page }) => {
      // studio uses the computer's own fonts (Georgia, system-ui), which differ
      // between this server and GitHub's runners; the other themes bundle theirs.
      test.skip(!!process.env.CI && theme.name === 'studio', 'system fonts differ on CI');
      await page.goto(`/gallery?theme=${theme.name}`);
      await expect(page.getByRole('heading', { name: 'Component gallery' })).toBeVisible();
      await page.evaluate(() => document.fonts.ready);
      await expect(page).toHaveScreenshot(`gallery-${theme.name}.png`, { fullPage: true });
    });
  });
}

test('switching theme restyles the whole page from tokens alone', async ({ page }) => {
  await page.goto('/gallery?theme=club-black');
  const bg = () => page.evaluate(() => getComputedStyle(document.body).backgroundColor);
  const before = await bg();
  await page.getByRole('radio', { name: 'Club Light' }).click();
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'club-light');
  expect(await bg()).not.toBe(before);
});
