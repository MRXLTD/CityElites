import { t } from '@collabhub/i18n';
import { Icon, cx } from '@collabhub/ui';
import { pageNumbers } from './pageNumbers';

/** Pages of a long list, nine at a time (user decision 2026-12-25). */
export function Pages({ label, page, pages, onPage }: { label: string; page: number; pages: number; onPage: (page: number) => void }) {
  const round = 'tap flex size-11 items-center justify-center rounded-round font-display text-sm outline-focus active:scale-95 focus-visible:outline-2 disabled:opacity-40';
  return (
    <nav aria-label={t('common.pagesOf', { list: label })} className="flex items-center justify-center gap-1 pt-2">
      <button type="button" className={cx(round, 'text-fg')} disabled={page <= 1} onClick={() => onPage(page - 1)} aria-label={t('common.previousPage')}>
        <Icon name="chevron" size="sm" className="rotate-180" />
      </button>
      {pageNumbers(page, pages).map((n, i) =>
        n === 0 ? (
          <span key={`gap${i}`} aria-hidden="true" className="px-1 text-fg-muted">…</span>
        ) : (
          <button
            key={n}
            type="button"
            aria-label={t('common.page', { n })}
            aria-current={n === page ? 'page' : undefined}
            onClick={() => onPage(n)}
            className={cx(round, n === page ? 'bg-action-gradient text-action-fg' : 'text-fg-muted hover:text-fg')}
          >
            {n}
          </button>
        ),
      )}
      <button type="button" className={cx(round, 'text-fg')} disabled={page >= pages} onClick={() => onPage(page + 1)} aria-label={t('common.nextPage')}>
        <Icon name="chevron" size="sm" />
      </button>
    </nav>
  );
}
