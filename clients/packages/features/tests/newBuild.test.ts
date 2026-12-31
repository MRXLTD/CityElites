import { describe, expect, it } from 'vitest';
import { setWords } from '@collabhub/i18n';
import { ownBuild, shouldRenew } from '../src/newBuild';

describe('ownBuild', () => {
  it('names the language and its texts too, as the server does (TellWebBuild)', () => {
    expect(ownBuild(null)).toBe(null);
    expect(ownBuild('index-a.js')).toBe('index-a.js~en.1');
    setWords({ language: 'lv', version: 4 });
    expect(ownBuild('index-a.js')).toBe('index-a.js~lv.4');
    setWords({});
  });
});

describe('shouldRenew (a page opened before a new version was published)', () => {
  const s = { ours: 'index-a.js', published: 'index-b.js', triedFor: null, from: '/', to: '/inbox', action: 'PUSH', lastSaved: 0, now: 100_000 };
  it('loads the next page anew', () => expect(shouldRenew(s)).toBe(true));
  it('does nothing while it is the published one', () => expect(shouldRenew({ ...s, published: 'index-a.js' })).toBe(false));
  it('does nothing before the server has said anything, or while developing', () => {
    expect(shouldRenew({ ...s, published: null })).toBe(false);
    expect(shouldRenew({ ...s, ours: null })).toBe(false);
  });
  it('tries once for each version', () => {
    expect(shouldRenew({ ...s, triedFor: 'index-b.js' })).toBe(false);
    expect(shouldRenew({ ...s, triedFor: 'index-a.js' })).toBe(true);
  });
  it('leaves Back its place and a drawer its list', () => {
    expect(shouldRenew({ ...s, action: 'POP' })).toBe(false);
    expect(shouldRenew({ ...s, from: '/discover', to: '/discover/ABCDE' })).toBe(false);
  });
  it('waits while something was only just saved', () => expect(shouldRenew({ ...s, lastSaved: 98_000 })).toBe(false));
});
