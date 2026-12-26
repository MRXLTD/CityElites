import { t, type MessageKey } from '@collabhub/i18n';
import { Button, Card, Icon, useToast } from '@collabhub/ui';
import { errorMessage } from '../errors';
import { isPlatform, platformName } from '../format';
import { useProveSocial } from './queries';

export interface ProvableSocial {
  platform: string;
  username: string;
  proven: boolean;
  /** The last check: checking, missing, not_found, unavailable or null. */
  proof: string | null;
}

/**
 * Showing that an account is one's own (user decision 2026-12-25): the
 * member's code goes into its bio, we read the public page, a tick follows.
 * The check runs after the answer; `useAccount` asks again until it is done.
 */
export function ProofCard({ code, socials, more }: { code: string; socials: ProvableSocial[]; /** After the setup: for the accounts still without a tick. */ more?: boolean }) {
  const prove = useProveSocial();
  const toast = useToast();
  if (socials.length === 0) return null;

  const copy = () => void navigator.clipboard?.writeText(code).then(() => toast.show(t('proof.copied')), () => undefined);

  return (
    <Card tone="list" padding="none">
      <div className="flex flex-col gap-3 px-4 py-4">
        <span className="ch-caps text-2xs text-fg-muted">{t('proof.code')}</span>
        <div className="flex items-center justify-between gap-4">
          <span className="font-display text-3xl leading-none tracking-widest text-fg select-all">{code}</span>
          <Button size="sm" variant="secondary" onClick={copy}>
            <Icon name="copy" size="sm" />
            {t('proof.copy')}
          </Button>
        </div>
        <p className="text-sm text-fg-muted">{t(more ? 'proof.bodyMore' : 'proof.body')}</p>
      </div>
      {socials.map((s) => {
        const checking = s.proof === 'checking' || (prove.isPending && prove.variables === s.platform);
        const problem = !checking && !s.proven && s.proof ? t(`proof.${s.proof}` as MessageKey, { platform: platformName(s.platform) }) : null;
        return (
          <div key={s.platform} className="flex min-h-14 items-center gap-3 px-4 py-3">
            {isPlatform(s.platform) ? <Icon name={s.platform} size="sm" className="shrink-0 text-fg-muted" /> : null}
            <span className="min-w-0 flex-1">
              <span className="block truncate font-display text-base">@{s.username}</span>
              <span aria-live="polite" className="block text-sm text-fg-muted">
                {checking ? t('proof.checking') : problem ? <span className="text-negative">{problem}</span> : null}
              </span>
            </span>
            {s.proven ? (
              <span className="flex items-center gap-1.5 text-sm text-accent">
                <Icon name="check" size="sm" />
                {t('proof.yours')}
              </span>
            ) : (
              <Button
                size="sm"
                disabled={checking || prove.isPending}
                aria-label={t('proof.checkOne', { platform: platformName(s.platform) })}
                onClick={() => prove.mutate(s.platform, { onError: (e) => toast.show(errorMessage(e), 'error') })}
              >
                {t('proof.check')}
              </Button>
            )}
          </div>
        );
      })}
    </Card>
  );
}
