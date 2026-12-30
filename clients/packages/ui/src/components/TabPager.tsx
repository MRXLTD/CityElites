import { useState, type ReactNode } from 'react';
import { Strip } from './Strip';

export interface TabPagerProps<T extends string> {
  /** The tabs in their order, the same as in the slider above. */
  tabs: readonly T[];
  value: T;
  onValueChange: (value: T) => void;
  children: (tab: T) => ReactNode;
}

/**
 * What a slider of tabs opens, side by side: a tap slides to it, a finger swipes
 * between them (user decision 2026-12-30). Only the pages in sight exist.
 */
export function TabPager<T extends string>({ tabs, value, onValueChange, children }: TabPagerProps<T>) {
  const index = Math.max(0, tabs.indexOf(value));
  const [near, setNear] = useState<readonly number[]>([index]);
  const move = (at: number) => {
    const next = [Math.floor(at + 0.02), Math.ceil(at - 0.02)];
    setNear((was) => (was.length === next.length && was.every((n, i) => n === next[i]) ? was : next));
  };
  return (
    <Strip fit index={index} onMove={move} onIndex={(i) => onValueChange(tabs[i] ?? value)}>
      {tabs.map((tab, i) => (
        <div key={tab}>{i === index || near.includes(i) ? children(tab) : null}</div>
      ))}
    </Strip>
  );
}
