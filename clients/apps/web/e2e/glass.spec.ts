import { expect, test } from '@playwright/test';

// The production build (vite preview) once kept only -webkit-backdrop-filter,
// which Chromium ignores: every glass surface lost its blur. Check the real
// computed style on a glass element.
test('glass surfaces blur what is behind them', async ({ page }) => {
  await page.goto('/gallery?theme=rawtracks');
  const glass = page.locator('.glass').first();
  await expect(glass).toBeVisible();
  const filter = await glass.evaluate((el) => getComputedStyle(el).backdropFilter);
  expect(filter).toContain('blur(');
});
