import type { ReactNode } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';
import type { IconName } from './icons';

export interface NavItem {
  href: string;
  label: string;
  icon: IconName;
  /** A small dot for something new. */
  badge?: boolean;
}

export interface AppShellProps {
  items: readonly NavItem[];
  /** The href of the active item. */
  current: string;
  /** Called instead of a full page load, so a router can take over. */
  onNavigate: (href: string) => void;
  /** Shown at the top of the desktop sidebar. */
  brand: string;
  /** Accessible name for the navigation landmark. */
  navLabel: string;
  children: ReactNode;
}

/**
 * One shell, two layouts: a floating bottom dock on phones and a persistent
 * sidebar from the lg breakpoint up. Pure presentation: routing is injected.
 */
export function AppShell({ items, current, onNavigate, brand, navLabel, children }: AppShellProps) {
  const link = (it: NavItem, layout: 'dock' | 'side') => {
    const active = it.href === current;
    return (
      <a
        key={it.href}
        href={it.href}
        aria-current={active ? 'page' : undefined}
        aria-label={layout === 'dock' ? it.label : undefined}
        onClick={(e) => {
          if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
          e.preventDefault();
          onNavigate(it.href);
        }}
        className={cx(
          'relative flex items-center rounded-pill text-sm font-semibold outline-focus transition-colors transition-base focus-visible:outline-2',
          layout === 'dock' ? 'h-12 flex-1 justify-center' : 'gap-3 px-4 py-3',
          active ? 'bg-fg text-bg' : 'text-fg-muted',
        )}
      >
        <Icon name={it.icon} />
        {layout === 'side' ? <span>{it.label}</span> : null}
        {it.badge ? <span aria-hidden="true" className="absolute right-3 top-2 size-2 rounded-pill bg-accent" /> : null}
      </a>
    );
  };

  return (
    <div className="bg-backdrop min-h-dvh lg:flex">
      <aside className="glass hidden w-64 shrink-0 flex-col gap-6 border-r border-border p-4 lg:sticky lg:top-0 lg:flex lg:h-dvh">
        <p className="px-4 pt-2 font-display text-xl font-extrabold">{brand}</p>
        <nav aria-label={navLabel} className="flex flex-col gap-1">
          {items.map((it) => link(it, 'side'))}
        </nav>
      </aside>
      <div className="min-w-0 flex-1 pb-28 lg:pb-0">{children}</div>
      <nav
        aria-label={navLabel}
        className="glass fixed inset-x-3 bottom-3 z-30 flex gap-1 rounded-pill p-2 shadow-md ring-1 ring-border-strong lg:hidden"
      >
        {items.map((it) => link(it, 'dock'))}
      </nav>
    </div>
  );
}
