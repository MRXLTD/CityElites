import type { MouseEvent, ReactNode } from 'react';
import { cx } from '../cx';
import { Icon, type IconProps } from './Icon';

export interface NavItem {
  href: string;
  label: string;
  /** A shorter label for the phone tab bar, where six tabs share the width. */
  shortLabel?: string;
  icon: IconProps['name'];
  /** A number: how many wait there, in a red bubble. `true`: a small dot for something new. */
  badge?: boolean | number;
}

export interface ShellAction {
  label: string;
  icon: IconProps['name'];
  onClick: () => void;
}

export interface AppShellProps {
  /** The tab bar / rail / sidebar destinations. */
  items: readonly NavItem[];
  /** The same destinations in the order of the phone's tab bar, where it differs. */
  tabs?: readonly NavItem[];
  /** Extra destinations for the tablet rail and desktop sidebar (on phones they live in Me). */
  secondaryItems?: readonly NavItem[];
  /** The href of the active item. */
  current: string;
  /** The phone tab bar's active item, when it differs: a secondary item's pages live in Me there. */
  currentTab?: string;
  /** Called instead of a full page load, so a router can take over. */
  onNavigate: (href: string) => void;
  /** Full logo for the desktop sidebar. */
  brand: ReactNode;
  /** Short logo for the tablet rail. */
  brandMark: ReactNode;
  /** Accessible name for the navigation landmark. */
  navLabel: string;
  /** A persistent primary action, for example Scan. */
  action?: ShellAction;
  /** false: only in the rail and the sidebar; on phones the pages carry it themselves. */
  floating?: boolean;
  /** The signed-in account, shown at the foot of the desktop sidebar. */
  account?: { name: string; detail?: string; avatar: ReactNode; href: string; /** Another account of the same login; `badge` = something new there. */ change?: { label: string; onClick: () => void; badge?: boolean }; logout?: { label: string; onClick: () => void; pending?: boolean } };
  /** Changes on every route, so each page slides in like a native push. */
  routeKey?: string;
  /** A strip fixed flush to the bottom edge, full width (beside the rail or sidebar); the phone tab bar and action sit above it. */
  footer?: ReactNode;
  children: ReactNode;
}

/**
 * Three layouts, one shell:
 *  - phones (< md): a floating glass tab bar, the action as a floating button;
 *  - tablets (md – lg): an icon rail on the left;
 *  - desktop (lg +): a sidebar with labels, secondary items and the account.
 * Pure presentation: routing is injected.
 */
export function AppShell({ items, tabs = items, secondaryItems = [], current, currentTab = current, onNavigate, brand, brandMark, navLabel, action, floating = true, account, routeKey, footer, children }: AppShellProps) {
  const go = (href: string) => (e: MouseEvent) => {
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
    e.preventDefault();
    onNavigate(href);
  };
  const dot = <span aria-hidden="true" className="absolute -right-0.5 -top-0.5 size-2.5 rounded-round bg-accent ring-2 ring-bg" />;
  /** How many wait there, in red (user decision 2026-12-26); a dot where it is no number. */
  const mark = (badge: NavItem['badge']) =>
    typeof badge !== 'number' ? (badge ? dot : null) : badge > 0 ? (
      <span aria-hidden="true" data-badge className="absolute left-1/2 top-0 ml-1 flex h-4 min-w-4 -translate-y-1/4 items-center justify-center rounded-round bg-badge px-1 font-sans text-3xs font-semibold tracking-normal tabular-nums text-on-photo">
        {badge > 99 ? '99+' : badge}
      </span>
    ) : null;

  const side = (it: NavItem) => {
    const active = it.href === current;
    return (
      <a
        key={it.href}
        href={it.href}
        onClick={go(it.href)}
        aria-current={active ? 'page' : undefined}
        aria-description={typeof it.badge === 'number' && it.badge > 0 ? String(it.badge) : undefined}
        className={cx(
          'relative flex items-center gap-3 rounded-pill px-4 py-2.5 font-display text-base outline-focus transition-colors transition-base focus-visible:outline-2',
          active ? 'bg-action-gradient text-action-fg' : 'text-fg-muted hover:bg-surface-raised hover:text-fg',
        )}
      >
        <span className="relative">
          <Icon name={it.icon} />
          {mark(it.badge)}
        </span>
        {it.label}
        {active ? <Icon name="arrowUpRight" size="sm" className="ml-auto" /> : null}
      </a>
    );
  };

  return (
    <div className="bg-backdrop min-h-dvh">
      {/* Tablet rail */}
      <aside className="glass glass-bar tap fixed inset-y-0 left-0 z-30 hidden w-24 flex-col items-center gap-2 border-r border-border pt-safe md:flex lg:hidden">
        <a href="/" onClick={go('/')} className="mb-4 mt-5 outline-focus focus-visible:outline-2">
          {brandMark}
        </a>
        {action ? (
          <button
            type="button"
            onClick={action.onClick}
            aria-label={action.label}
            className="mb-2 flex size-12 items-center justify-center rounded-round bg-action-gradient text-action-fg shadow-glow outline-focus active:scale-95 focus-visible:outline-2"
          >
            <Icon name={action.icon} />
          </button>
        ) : null}
        <nav aria-label={navLabel} className="flex flex-col items-center gap-1">
          {[...items, ...secondaryItems].map((it) => {
            const active = it.href === current;
            return (
              <a
                key={it.href}
                href={it.href}
                onClick={go(it.href)}
                aria-current={active ? 'page' : undefined}
                aria-description={typeof it.badge === 'number' && it.badge > 0 ? String(it.badge) : undefined}
                aria-label={it.shortLabel ? it.label : undefined}
                // The whole item carries the active highlight, icon and label together.
                className={cx(
                  'ch-caps flex w-20 flex-col items-center gap-1 rounded-lg py-2 text-2xs outline-focus transition-colors transition-base focus-visible:outline-2',
                  active ? 'bg-action-gradient text-action-fg' : 'text-fg-muted hover:bg-surface-raised',
                )}
              >
                <span className="relative flex h-8 w-14 items-center justify-center">
                  <Icon name={it.icon} />
                  {mark(it.badge)}
                </span>
                <span>{it.shortLabel ?? it.label}</span>
              </a>
            );
          })}
        </nav>
      </aside>

      {/* Desktop sidebar */}
      <aside className="glass glass-bar tap fixed inset-y-0 left-0 z-30 hidden w-64 flex-col border-r border-border px-4 pb-4 pt-safe lg:flex">
        <a href="/" onClick={go('/')} className="mx-3 mb-6 mt-7 outline-focus focus-visible:outline-2">
          {brand}
        </a>
        {action ? (
          <button
            type="button"
            onClick={action.onClick}
            className="ch-caps mb-5 flex h-11 items-center justify-center gap-2 rounded-pill bg-action-gradient text-xs text-action-fg shadow-glow outline-focus active:scale-95 focus-visible:outline-2"
          >
            <Icon name={action.icon} size="sm" />
            {action.label}
          </button>
        ) : null}
        <nav aria-label={navLabel} className="flex flex-1 flex-col gap-1">
          {items.map(side)}
          {secondaryItems.length ? <div className="my-3 h-px bg-border" /> : null}
          {secondaryItems.map(side)}
        </nav>
        {account ? (
          <div className="flex items-center gap-1">
            <a
              href={account.href}
              onClick={go(account.href)}
              className="flex min-w-0 flex-1 items-center gap-3 rounded-md p-2 outline-focus transition-colors transition-base hover:bg-surface-raised focus-visible:outline-2"
            >
              {account.avatar}
              <span className="min-w-0">
                <span className="block truncate font-display text-sm text-fg">{account.name}</span>
                {account.detail ? <span className="block truncate text-xs text-fg-muted">{account.detail}</span> : null}
              </span>
            </a>
            {account.change ? (
              <button
                type="button"
                onClick={account.change.onClick}
                aria-label={account.change.label}
                className="relative flex size-9 shrink-0 items-center justify-center rounded-round text-fg-muted outline-focus transition-colors transition-base hover:bg-surface-raised hover:text-fg focus-visible:outline-2"
              >
                <Icon name="switch" size="sm" />
                {account.change.badge ? dot : null}
              </button>
            ) : null}
          </div>
        ) : null}
        {/* Log out under the account: a plain link, never a pill (user decision 2026-12-23). */}
        {account?.logout ? (
          <button
            type="button"
            onClick={account.logout.onClick}
            disabled={account.logout.pending}
            className="mt-2 self-start px-2 py-1 text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2"
          >
            {account.logout.label}
          </button>
        ) : null}
      </aside>

      <main key={routeKey} className={cx('ch-page-in @container min-w-0 md:pb-10 md:pl-24 lg:pl-64', action && floating ? 'pb-tabbar-action' : 'pb-tabbar')}>
        {children}
      </main>

      {/* Phone action */}
      {action && floating ? (
        <button
          type="button"
          onClick={action.onClick}
          aria-label={action.label}
          className={cx(footer ? 'bottom-tabbar-strip' : 'bottom-tabbar', 'fixed right-4 z-30 mb-3 flex size-14 items-center justify-center rounded-round bg-action-gradient text-action-fg shadow-glow outline-focus active:scale-95 focus-visible:outline-2 md:hidden')}
        >
          <Icon name={action.icon} size="lg" />
        </button>
      ) : null}

      {/* Phone tab bar */}
      {footer ? <div className="fixed inset-x-0 bottom-0 z-20 pb-safe md:left-24 lg:left-64">{footer}</div> : null}
      <nav aria-label={navLabel} className={cx('tap fixed inset-x-3 z-30 md:hidden', footer ? 'bottom-safe-strip' : 'bottom-safe')}>
        {/* Always a rounded glass pill, whatever the theme's corners (user decision 2026-11-20). */}
        <div className="glass glass-bar mx-auto flex max-w-lg rounded-round p-1.5 shadow-lg ring-1 ring-border">
          {tabs.map((it) => {
            const active = it.href === currentTab;
            return (
              <a
                key={it.href}
                href={it.href}
                onClick={go(it.href)}
                aria-current={active ? 'page' : undefined}
                aria-description={typeof it.badge === 'number' && it.badge > 0 ? String(it.badge) : undefined}
                aria-label={it.shortLabel ? it.label : undefined}
                className={cx(
                  // Small, untracked labels: a long one ("Requests") stays inside the round highlight.
                  'ch-caps flex h-14 min-w-0 flex-col items-center justify-center gap-0.5 rounded-round text-3xs tracking-normal outline-focus transition-colors transition-base active:scale-95 focus-visible:outline-2',
                  // The whole tab carries the active highlight, icon and label together.
                  active ? 'bg-action-gradient text-action-fg' : 'text-fg-muted',
                  // Six tabs, or a long label among them: it gets a wider tab instead of being cut.
                  items.length > 5 || items.some((i) => (i.shortLabel ?? i.label).length > 10) ? 'flex-auto' : 'flex-1',
                )}
              >
                <span className="relative flex size-7 items-center justify-center">
                  <Icon name={it.icon} />
                  {mark(it.badge)}
                </span>
                <span className="max-w-full truncate px-0.5">{it.shortLabel ?? it.label}</span>
              </a>
            );
          })}
        </div>
      </nav>
    </div>
  );
}
