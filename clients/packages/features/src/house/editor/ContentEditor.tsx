import { t } from '@collabhub/i18n';
import { Checkbox, Icon, SegmentedControl, Stepper, cx, type IconName } from '@collabhub/ui';
import { useState } from 'react';
import { isPlatform } from '../../format';
import type { useHouseOptions } from '../queries';

export type Piece = { platform: string | null; format: string; count: number };
export type Kind = NonNullable<ReturnType<typeof useHouseOptions>['data']>['content'][number];

const ICONS: Record<string, IconName> = { videos: 'reel', posts: 'image', live: 'live' };
const at = (p: Piece, platform: string | null, format: string) => p.platform === platform && p.format === format;
const inKind = (kind: Kind, p: Piece) => kind.choices.some((c) => c.platform === p.platform && c.formats.some((f) => f.format === p.format));

/**
 * What the creators make (user decision 2026-12-30, picture 3C): a kind opens where it is
 * tapped, then whose choice the platform is, then exactly what and how many.
 */
export function ContentEditor({ kinds, value, onChange }: { kinds: Kind[]; value: Piece[]; onChange: (next: Piece[]) => void }) {
  return (
    <div className="flex flex-col gap-3">
      {kinds.map((k) => <KindCard key={k.kind} kind={k} value={value} onChange={onChange} />)}
    </div>
  );
}

function KindCard({ kind, value, onChange }: { kind: Kind; value: Piece[]; onChange: (next: Piece[]) => void }) {
  const mine = value.filter((p) => inKind(kind, p));
  const others = value.filter((p) => !inKind(kind, p));
  const [open, setOpen] = useState(mine.length > 0);
  const [mode, setMode] = useState<'any' | 'choose'>(mine.some((p) => p.platform !== null) ? 'choose' : 'any');
  const any = kind.choices.find((c) => c.platform === null);
  const platforms = kind.choices.filter((c) => c.platform !== null);
  const first = (c: Kind['choices'][number] | undefined): Piece[] => (c?.formats[0] ? [{ platform: c.platform, format: c.formats[0].format, count: 1 }] : []);
  const set = (platform: string | null, format: string, count: number) => {
    const rest = value.filter((p) => !at(p, platform, format));
    onChange(count > 0 ? [...rest, { platform, format, count }] : rest);
  };
  const flip = () => {
    setOpen(!open);
    onChange(open ? others : [...others, ...first(any)]);
    if (!open) setMode('any');
  };
  const steps = (c: Kind['choices'][number], indent = false) =>
    c.formats.map((f) => (
      <div key={f.format} className={cx('flex min-h-11 items-center justify-between gap-3', indent && 'pl-9')}>
        <span>{f.label}</span>
        <Stepper label={f.label} value={mine.find((p) => at(p, c.platform, f.format))?.count ?? 0} onChange={(n) => set(c.platform, f.format, n)} more={t('editor.moreOf', { what: f.label })} less={t('editor.lessOf', { what: f.label })} />
      </div>
    ));

  return (
    <div className={cx('overflow-hidden rounded-lg bg-surface', open ? 'ring-2 ring-action' : 'ring-1 ring-border')}>
      <button type="button" aria-expanded={open} onClick={flip} className="tap flex w-full items-center gap-4 p-4 text-left outline-focus -outline-offset-2 focus-visible:outline-2">
        <Icon name={ICONS[kind.kind] ?? 'camera'} className="shrink-0 text-accent" />
        <span className="min-w-0 flex-1">
          <span className="block font-display text-lg">{kind.label}</span>
          {open ? null : <span className="block text-sm text-fg-muted">{kind.hint}</span>}
        </span>
        <Icon name={open ? 'minus' : 'plus'} size="sm" className={open ? 'text-fg' : 'text-accent'} />
      </button>
      {open ? (
        <div className="flex flex-col gap-3 px-4 pb-4">
          <SegmentedControl
            block
            label={t('editor.whoChooses', { what: kind.label })}
            value={mode}
            onValueChange={(next) => {
              setMode(next);
              onChange([...others, ...(next === 'any' ? first(any) : [])]);
            }}
            options={[{ value: 'any', label: t('editor.creatorsChoice') }, { value: 'choose', label: t('editor.choosePlatforms') }]}
          />
          {mode === 'any' && any ? <div className="flex flex-col">{steps(any)}</div> : null}
          {mode === 'choose' ? (
            <div className="flex flex-col divide-y divide-border">
              {platforms.map((c) => {
                const on = mine.some((p) => p.platform === c.platform);
                return (
                  <div key={c.platform} className="py-1">
                    <div className="flex items-center gap-3">
                      {c.platform && isPlatform(c.platform) ? <Icon name={c.platform} className="shrink-0" /> : null}
                      <span className="min-w-0 flex-1 font-display">{c.label}</span>
                      <Checkbox label={c.label} checked={on} onCheckedChange={(v) => onChange([...value.filter((p) => !(p.platform === c.platform && inKind(kind, p))), ...(v ? first(c) : [])])} />
                    </div>
                    {on ? steps(c, true) : null}
                  </div>
                );
              })}
            </div>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}
