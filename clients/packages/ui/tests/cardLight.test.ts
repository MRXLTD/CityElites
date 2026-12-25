import { describe, expect, it } from 'vitest';
import { CardLight, turnBetween } from '../src/components/cardLight';

describe('how far the phone turned', () => {
  it('is the tilt itself for small turns', () => {
    const right = turnBetween({ alpha: 0, beta: 0, gamma: 0 }, { alpha: 0, beta: 0, gamma: 4 });
    expect(right.x).toBeCloseTo(4, 1);
    expect(right.y).toBeCloseTo(0, 5);
    const up = turnBetween({ alpha: 0, beta: 40, gamma: 0 }, { alpha: 0, beta: 43, gamma: 0 });
    expect(up.x).toBeCloseTo(0, 5);
    expect(up.y).toBeCloseTo(3, 1);
  });

  it('stays small when a phone passes upright, where the browser’s angles jump', () => {
    const passed = turnBetween({ alpha: 0, beta: 89, gamma: 0 }, { alpha: 180, beta: 89, gamma: 180 });
    expect(passed.x).toBeCloseTo(0, 5);
    expect(passed.y).toBeCloseTo(2, 1);
  });

  it('goes with the screen on a phone held sideways', () => {
    const [from, to] = [{ alpha: 0, beta: 0, gamma: 0 }, { alpha: 0, beta: 5, gamma: 0 }];
    expect(turnBetween(from, to, 90).x).toBeCloseTo(5, 1);
    expect(turnBetween(from, to, 270).x).toBeCloseTo(-5, 1);
  });
});

describe('the light on a card', () => {
  const walk = (light: CardLight, seconds: number) => {
    const way = [light.at];
    for (let t = 0; t < seconds; t += 1 / 60) {
      light.step(1 / 60);
      way.push(light.at);
    }
    return way;
  };

  it('drifts by itself in small steps, always onwards', () => {
    const way = walk(new CardLight(), 40).map((at) => at.x);
    const steps = way.slice(1).map((x, i) => x - way[i]!);
    expect(Math.min(...steps)).toBeGreaterThan(0);
    expect(Math.max(...steps)).toBeLessThan(0.002);
  });

  it('follows the phone the other way, as light in a room does, and settles', () => {
    const light = new CardLight();
    const before = light.at.x;
    light.turn({ x: 9, y: 0 });
    expect(light.at.x).toBe(before);
    const way = walk(light, 1).map((at) => at.x);
    expect(way.at(-1)! - before).toBeLessThan(-0.12);
    expect(way.at(-1)! - before).toBeGreaterThan(-0.21);
  });

  it('takes no notice of a sensor that loses its bearings', () => {
    const [calm, startled] = [new CardLight(), new CardLight()];
    startled.turn({ x: 170, y: 0 });
    walk(calm, 1);
    walk(startled, 1);
    expect(startled.at).toEqual(calm.at);
  });

  it('comes back when the pointer leaves', () => {
    const [plain, led] = [new CardLight(), new CardLight()];
    led.point({ x: 0.2, y: 0.1 });
    walk(led, 2);
    walk(plain, 2);
    expect(led.at.x - plain.at.x).toBeCloseTo(0.2, 2);
    led.point(null);
    walk(led, 3);
    walk(plain, 3);
    expect(led.at.x).toBeCloseTo(plain.at.x, 3);
  });
});
