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

// A header's glass is four sheets, each blurrier and higher than the last. They
// blur the page only while the box around them has no opacity, mask or filter.
test('a page blurs more and more behind its header', async ({ page }) => {
  await page.route('**/api/**', (route) => route.fulfill({ json: { user: null } }));
  await page.goto('/how-it-works');
  const glass = page.locator('.ch-header-glass').first();
  await expect(glass).toBeAttached();
  const box = await glass.evaluate((el) => {
    const s = getComputedStyle(el);
    return [s.opacity, s.maskImage, s.filter, s.backdropFilter];
  });
  expect(box).toEqual(['1', 'none', 'none', 'none']);
  const sheets = await glass.locator('> i').evaluateAll((all) => all.map((el) => ({ blur: parseFloat(getComputedStyle(el).backdropFilter.replace('blur(', '')), mask: getComputedStyle(el).maskImage })));
  expect(sheets.map((s) => s.blur)).toEqual([1, 2, 4, 8]);
  expect(sheets.every((s) => s.mask.includes('gradient'))).toBe(true);
});
