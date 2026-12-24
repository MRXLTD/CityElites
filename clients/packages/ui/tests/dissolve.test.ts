import { afterEach, describe, expect, it, vi } from 'vitest';
import { dissolve } from '../src/dissolve';

function browser({ transitions = true, calm = false } = {}) {
  let finish: (() => Promise<void>) | undefined;
  const start = vi.fn((draw: () => Promise<void>) => {
    finish = draw;
    // What a browser answers when another change cuts this one short.
    return { ready: Promise.reject(new Error('skipped')) };
  });
  vi.stubGlobal('document', { images: [], startViewTransition: transitions ? start : undefined });
  vi.stubGlobal('window', { matchMedia: () => ({ matches: calm }) });
  return { start, draw: () => finish!() };
}

describe('dissolve', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('changes the page at once in a browser that cannot fade pages', () => {
    browser({ transitions: false });
    const change = vi.fn();
    dissolve(change);
    expect(change).toHaveBeenCalledOnce();
  });

  it('changes the page at once for people who asked for less motion', () => {
    const { start } = browser({ calm: true });
    const change = vi.fn();
    dissolve(change);
    expect(change).toHaveBeenCalledOnce();
    expect(start).not.toHaveBeenCalled();
  });

  it('keeps the old picture until the browser asks for the new page', async () => {
    const { draw } = browser();
    const change = vi.fn();
    dissolve(change);
    expect(change).not.toHaveBeenCalled();
    await draw();
    expect(change).toHaveBeenCalledOnce();
  });

  it('waits for the photos the new page opens on, but not for ever', async () => {
    const { draw } = browser();
    const slow = { complete: false, loading: 'eager', addEventListener: vi.fn() };
    const further = { complete: false, loading: 'lazy', addEventListener: vi.fn() };
    vi.stubGlobal('document', { ...document, images: [slow, further] });
    dissolve(() => undefined);
    const began = Date.now();
    await draw();
    expect(Date.now() - began).toBeGreaterThanOrEqual(190);
    expect(Date.now() - began).toBeLessThan(600);
    expect(slow.addEventListener).toHaveBeenCalled();
    expect(further.addEventListener).not.toHaveBeenCalled();
  });
});
