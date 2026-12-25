import { useEffect, useState, type RefObject } from 'react';

type OrientationCtor = typeof DeviceOrientationEvent & { requestPermission?: () => Promise<'granted' | 'denied'> };

/** Call from a tap: iPhone asks before sharing motion. Resolves true when the light may follow the device. */
export async function requestTiltPermission(): Promise<boolean> {
  const ctor = window.DeviceOrientationEvent as OrientationCtor | undefined;
  if (!ctor?.requestPermission) return true;
  try {
    return (await ctor.requestPermission()) === 'granted';
  } catch {
    return false;
  }
}

/** Two numbers across and down: a direction, or a place on the card. */
export interface Point {
  x: number;
  y: number;
}

/** How the device is held, as the browser says it (degrees). */
export interface Pose {
  alpha: number;
  beta: number;
  gamma: number;
}

const rad = (deg: number) => (deg * Math.PI) / 180;

/** The device's axes in the room (the Device Orientation spec's Z-X'-Y'' angles). */
function axes({ alpha, beta, gamma }: Pose): number[] {
  const [ca, sa] = [Math.cos(rad(alpha)), Math.sin(rad(alpha))];
  const [cb, sb] = [Math.cos(rad(beta)), Math.sin(rad(beta))];
  const [cg, sg] = [Math.cos(rad(gamma)), Math.sin(rad(gamma))];
  return [ca * cg - sa * sb * sg, -sa * cb, ca * sg + sa * sb * cg, sa * cg + ca * sb * sg, ca * cb, sa * sg - ca * sb * cg, -cb * sg, sb, cb * cg];
}

/**
 * How far the screen turned between two readings, in degrees: x to the right
 * edge going back, y to the top edge coming forward. Worked out from the whole
 * rotation, not from the angles themselves, so it stays right at every way of
 * holding a phone (the angles jump when it stands upright). `screen` is the
 * screen's own angle: 0 upright, 90 or 270 turned.
 */
export function turnBetween(from: Pose, to: Pose, screen = 0): Point {
  const a = axes(from);
  const b = axes(to);
  const cell = (row: number, col: number) => a[row]! * b[col]! + a[row + 3]! * b[col + 3]! + a[row + 6]! * b[col + 6]!;
  const aboutX = ((cell(2, 1) - cell(1, 2)) / 2) * (180 / Math.PI);
  const aboutY = ((cell(0, 2) - cell(2, 0)) / 2) * (180 / Math.PI);
  const [sin, cos] = [Math.sin(rad(screen)), Math.cos(rad(screen))];
  return { x: aboutX * sin + aboutY * cos, y: aboutX * cos - aboutY * sin };
}

/** Degrees of tilt that move the light once through its whole pattern. */
const TURN = 45;
/** Turns a second the light moves by itself: when nothing leads it, and while a hand does. */
const ALONE = 1 / 15;
const HELD = 1 / 80;
/** Where it begins, and rests for someone who wants no motion: a band across the card. */
const START = 0.36;

/**
 * The light on a member card. It counts in turns: after each whole turn every
 * effect is back where it was, so the light has no end to stop or jump at.
 * It drifts by itself, and follows the phone or the pointer smoothly.
 */
export class CardLight {
  private drift = START;
  private time = 0;
  private speed = ALONE;
  private held = false;
  private tilt: Point = { x: 0, y: 0 };
  private tiltShown: Point = { x: 0, y: 0 };
  private pointer: Point = { x: 0, y: 0 };
  private pointerShown: Point = { x: 0, y: 0 };
  private listeners = new Set<(at: Point) => void>();

  get at(): Point {
    return {
      x: this.drift + this.tiltShown.x + this.pointerShown.x,
      y: 0.12 * Math.sin(this.time / 3) + this.tiltShown.y + this.pointerShown.y,
    };
  }

  /** Draws now and with every move; returns how to stop. */
  on(draw: (at: Point) => void): () => void {
    this.listeners.add(draw);
    draw(this.at);
    return () => void this.listeners.delete(draw);
  }

  /** The device turned by this many degrees. As on a real card the light stays where it is in the room. */
  turn({ x, y }: Point) {
    // A sensor waking up or losing its bearings is not a movement.
    if (Math.hypot(x, y) > 35) return;
    this.held = true;
    this.tilt = { x: this.tilt.x - x / TURN, y: this.tilt.y - y / TURN };
  }

  /** The pointer over the card, −0.5…0.5 from its middle; null when it leaves. */
  point(at: Point | null) {
    this.pointer = at ?? { x: 0, y: 0 };
  }

  /** Moves on by some seconds and draws. */
  step(seconds: number) {
    const towards = (settle: number) => 1 - Math.exp(-seconds / settle);
    const follow = (shown: Point, to: Point, by: number): Point => ({ x: shown.x + (to.x - shown.x) * by, y: shown.y + (to.y - shown.y) * by });
    this.time += seconds;
    this.speed += ((this.held ? HELD : ALONE) - this.speed) * towards(0.8);
    this.drift += this.speed * seconds;
    this.tiltShown = follow(this.tiltShown, this.tilt, towards(0.07));
    this.pointerShown = follow(this.pointerShown, this.pointer, towards(0.25));
    const { at } = this;
    for (const draw of this.listeners) draw(at);
  }
}

/**
 * The light for one card: it runs while the card is on screen, and stands still
 * for reduced motion. `data-light` on the element says what leads it: drifts,
 * follows (the phone) or still.
 */
export function useCardLight(ref: RefObject<HTMLElement | null>, enabled = true): CardLight {
  const [light] = useState(() => new CardLight());
  useEffect(() => {
    const el = ref.current;
    if (!el || !enabled) return;
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
      el.dataset.light = 'still';
      return;
    }
    el.dataset.light = 'drifts';

    let frame = 0;
    let last = 0;
    const tick = (now: number) => {
      // After a pause (another tab, scrolled away) it goes on from where it was.
      light.step(last ? Math.min(0.05, (now - last) / 1000) : 0);
      last = now;
      frame = requestAnimationFrame(tick);
    };
    const start = () => {
      if (!frame) frame = requestAnimationFrame(tick);
    };
    const stop = () => {
      cancelAnimationFrame(frame);
      frame = 0;
      last = 0;
    };
    const seen = 'IntersectionObserver' in window ? new IntersectionObserver((entries) => (entries[entries.length - 1]?.isIntersecting ? start() : stop())) : null;
    if (seen) seen.observe(el);
    else start();

    let pose: Pose | null = null;
    const onTilt = (e: DeviceOrientationEvent) => {
      if (e.beta === null || e.gamma === null) return;
      const next = { alpha: e.alpha ?? 0, beta: e.beta, gamma: e.gamma };
      if (pose) {
        light.turn(turnBetween(pose, next, window.screen.orientation?.angle ?? 0));
        el.dataset.light = 'follows';
      }
      pose = next;
    };
    window.addEventListener('deviceorientation', onTilt);
    return () => {
      window.removeEventListener('deviceorientation', onTilt);
      seen?.disconnect();
      stop();
      delete el.dataset.light;
    };
  }, [ref, enabled, light]);
  return light;
}
