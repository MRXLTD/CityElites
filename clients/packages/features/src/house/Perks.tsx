import { t } from '@collabhub/i18n';
import { TextArea } from '@collabhub/ui';
import { Chips } from './Chips';
import { useHouseOptions, type ExtraBody, type HouseInvitation, type MinStatus } from './queries';

/** Offer::GUESTS_MAX, Offer::EXTRA_DETAILS_MAX. */
const MORE_GUESTS = [0, 1, 2, 3, 4, 5];
const DETAILS_MAX = 300;

/** "Insider and up", "Club and up", "City Elite", or everyone (null). */
export function StatusChips({ value, onChange, everyone }: { value: string | null; onChange: (status: string | null) => void; everyone: string }) {
  const statuses = useHouseOptions().data?.statuses ?? [];
  return <Chips items={[{ value: '', label: everyone }, ...statuses.map((s) => ({ value: s.status, label: s.label }))]} selected={[value ?? '']} onToggle={(v) => onChange(v || null)} />;
}

export type ExtraDraft = { status: string | null; guests: number; details: string };

export const noExtra: ExtraDraft = { status: null, guests: 0, details: '' };
export const extraDraft = (e: HouseInvitation['extra'] | undefined): ExtraDraft => (e ? { status: e.status, guests: e.guests, details: e.details ?? '' } : noExtra);
/** Nothing filled in is nothing on top. */
export const extraBody = (e: ExtraDraft): ExtraBody =>
  e.status && (e.guests > 0 || e.details.trim()) ? { status: e.status as NonNullable<MinStatus>, guests: e.guests, details: e.details.trim() || null } : null;

/** What the brand adds from a status up (user decision 2026-12-25). */
export function ExtraEditor({ value, onChange }: { value: ExtraDraft; onChange: (v: ExtraDraft) => void }) {
  return (
    <div className="flex flex-col gap-4">
      <StatusChips value={value.status} everyone={t('builder.extraNone')} onChange={(status) => onChange({ ...value, status })} />
      {value.status ? (
        <>
          <div className="flex flex-col gap-2">
            <span className="px-1 text-sm text-fg-muted">{t('builder.extraGuests')}</span>
            <Chips items={MORE_GUESTS.map((n) => ({ value: n, label: String(n) }))} selected={[value.guests]} onToggle={(guests) => onChange({ ...value, guests })} />
          </div>
          <TextArea label={t('builder.extraDetails')} placeholder={t('builder.extraPlaceholder')} rows={2} maxLength={DETAILS_MAX} value={value.details} onChange={(e) => onChange({ ...value, details: e.target.value })} />
        </>
      ) : null}
      <p className="text-sm text-fg-muted">{t('builder.extraHint')}</p>
    </div>
  );
}
