import { t } from '@collabhub/i18n';
import { Icon, TextArea, cx, type IconName } from '@collabhub/ui';

/** What a creator receives. Cash is not offered (compliance); the order is fixed. */
const REWARD_TYPES = ['experience', 'product', 'gift_card', 'custom'] as const;
export type RewardType = (typeof REWARD_TYPES)[number];
export type Reward = { type: string; details: string };

const KEY: Record<RewardType, 'experience' | 'product' | 'giftCard' | 'custom'> = { experience: 'experience', product: 'product', gift_card: 'giftCard', custom: 'custom' };
const ICON: Record<RewardType, IconName> = { experience: 'star', product: 'gem', gift_card: 'card', custom: 'pencil' };
const isType = (x: string): x is RewardType => (REWARD_TYPES as readonly string[]).includes(x);

function rewardName(type: string): string {
  return isType(type) ? t(`rewards.${KEY[type]}`) : type;
}

/** The short line on cards and headers: "Experience + Gift card". */
export function rewardsLine(rewards: readonly { type: string }[] | undefined | null): string {
  return (rewards ?? []).map((r) => rewardName(r.type)).join(' + ');
}

/**
 * The brand's picker (Builder and the edit drawer): tick one or more rewards,
 * each opens its own text. The custom note says money is between the parties.
 */
export function RewardsEditor({ value, onChange, errors }: { value: Partial<Record<RewardType, string>>; onChange: (v: Partial<Record<RewardType, string>>) => void; errors?: (type: RewardType) => string | undefined }) {
  const on = (type: RewardType) => value[type] !== undefined;
  const flip = (type: RewardType) => {
    const next = { ...value };
    if (on(type)) delete next[type];
    else next[type] = '';
    onChange(next);
  };
  return (
    <div className="flex flex-col gap-4">
      <div className="grid grid-cols-2 gap-2 md:grid-cols-4">
        {REWARD_TYPES.map((type) => (
          <button
            key={type}
            type="button"
            aria-pressed={on(type)}
            onClick={() => flip(type)}
            className="ch-caps flex items-center gap-2 rounded-control bg-transparent px-4 py-3 text-xs text-fg ring-1 ring-border-strong outline-focus transition-colors transition-base focus-visible:outline-2 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
          >
            <Icon name={ICON[type]} size="sm" />
            {rewardName(type)}
          </button>
        ))}
      </div>
      {REWARD_TYPES.filter(on).map((type) => (
        <div key={type} className="flex flex-col gap-2">
          <TextArea
            label={rewardName(type)}
            hint={t(`rewards.${KEY[type]}Hint`)}
            rows={type === 'custom' ? 5 : 3}
            maxLength={1000}
            value={value[type] ?? ''}
            onChange={(e) => onChange({ ...value, [type]: e.target.value })}
            error={errors?.(type)}
          />
          {type === 'custom' || type === 'gift_card' ? <p className="px-1 text-xs text-fg-muted">{t(type === 'custom' ? 'rewards.customNote' : 'rewards.giftCardNote')}</p> : null}
        </div>
      ))}
    </div>
  );
}

/** Editor state ↔ API list, in the fixed order. */
export function rewardsToState(rewards: readonly Reward[] | undefined | null): Partial<Record<RewardType, string>> {
  const s: Partial<Record<RewardType, string>> = {};
  for (const r of rewards ?? []) if (isType(r.type)) s[r.type] = r.details;
  return s;
}
export function rewardsFromState(s: Partial<Record<RewardType, string>>): { type: RewardType; details: string }[] {
  return REWARD_TYPES.filter((type) => s[type] !== undefined).map((type) => ({ type, details: s[type] ?? '' }));
}

/** Each reward with the brand's words; `title` when the reader is the brand itself. */
export function RewardsList({ rewards, brand, title }: { rewards: readonly Reward[]; brand: string; title?: string }) {
  if (!rewards.length) return null;
  return (
    <section className="flex flex-col gap-3">
      <h3 className="ch-caps text-xs text-fg-muted">{title ?? t('rewards.whatYouReceive')}</h3>
      <ul className="flex flex-col gap-3">
        {rewards.map((r) => (
          <li key={r.type} className="flex gap-4 rounded-lg bg-surface p-4 ring-1 ring-border">
            <span className="flex size-10 shrink-0 items-center justify-center rounded-round bg-surface-raised text-accent">
              <Icon name={isType(r.type) ? ICON[r.type] : 'star'} size="sm" />
            </span>
            <div className="flex min-w-0 flex-col gap-1">
              <span className="font-display text-lg">{rewardName(r.type)}</span>
              <p className="whitespace-pre-line text-sm leading-relaxed text-fg-muted">{r.details}</p>
              {r.type === 'custom' ? <p className="text-xs text-fg-subtle">{t('rewards.termsNote', { brand })}</p> : null}
              {r.type === 'gift_card' ? <p className="text-xs text-fg-subtle">{t('rewards.giftCardFrom', { brand })}</p> : null}
            </div>
          </li>
        ))}
      </ul>
    </section>
  );
}

/** What the brand adds from a status up: more guests, something of its own, or both. */
export type Extra = { status: string; label: string; guests: number; details: string | null; yours?: boolean };

export const extraGuests = (n: number): string => (n === 1 ? t('invitation.extraGuestsOne') : t('invitation.extraGuests', { count: n }));

/** On top of the rewards, for a status and above. Everyone reads it: it shows what a status is worth (user decision 2026-12-25). */
export function ExtraCard({ extra }: { extra: Extra }) {
  return (
    <div className={cx('flex gap-4 rounded-lg bg-surface p-4 ring-1', extra.yours === false ? 'ring-border' : 'ring-accent')}>
      <span className="flex size-10 shrink-0 items-center justify-center rounded-round bg-surface-raised text-accent">
        <Icon name="plus" size="sm" />
      </span>
      <div className="flex min-w-0 flex-col gap-1">
        <span className="font-display text-lg">{t('invitation.extraTitle', { status: extra.label })}</span>
        {extra.guests > 0 ? <p className="text-sm text-fg-muted">{extraGuests(extra.guests)}</p> : null}
        {extra.details ? <p className="text-sm leading-relaxed whitespace-pre-line text-fg-muted">{extra.details}</p> : null}
        {extra.yours ? <p className="text-sm text-accent">{t('invitation.extraYours')}</p> : null}
      </div>
    </div>
  );
}
