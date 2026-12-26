import { t } from '@collabhub/i18n';
import { Banner } from '@collabhub/ui';
import { errorMessage, isPlanLimit } from './errors';
import { useGo } from './links';

/** What went wrong, where it happened. When the brand's plan is the reason, the plans are one tap away. */
export function Problem({ error, className }: { error: unknown; className?: string }) {
  return (
    <Banner className={className}>
      {errorMessage(error)}
      {isPlanLimit(error) ? <SeePlans /> : null}
    </Banner>
  );
}

/** A link inside a sentence. */
export function SeePlans() {
  const go = useGo();
  return (
    <>
      {' '}
      <button type="button" onClick={() => go('/settings/plan')} className="text-fg underline underline-offset-4 outline-focus focus-visible:outline-2">
        {t('plan.see')}
      </button>
    </>
  );
}
