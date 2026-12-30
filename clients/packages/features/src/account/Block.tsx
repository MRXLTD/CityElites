import { t } from '@collabhub/i18n';
import { Banner, Button, Card } from '@collabhub/ui';
import type { ReactNode } from 'react';
import { errorMessage } from '../errors';
import { blockId } from './useBlink';

type State = { dirty: boolean; state: 'idle' | 'saving' | 'saved'; error: unknown; submit: () => void };

/** Save: there only once something has changed; saved, it goes grey and says so (user decision 2026-12-30). */
export function SaveButton({ block, ready = true }: { block: State; ready?: boolean }) {
  if (block.dirty) return <Button type="submit" size="sm" className="self-start" disabled={!ready || block.state === 'saving'}>{t('account.save')}</Button>;
  return block.state === 'saved' ? <Button size="sm" variant="secondary" className="self-start text-fg-muted" disabled>{t('account.saved')}</Button> : null;
}

/** A block of Your profile: its fields on a raised surface, and its own Save. */
export function Block({ title, name, hint, block, ready, shown, children }: { title: string; /** What Home's notices call it (`?show=`). */ name?: string; hint?: string; block?: State; /** Everything it needs is there. */ ready?: boolean; /** What went wrong stands at a field already. */ shown?: boolean; children: ReactNode }) {
  const inside = (
    <Card className="flex flex-col gap-4">
      {children}
      {block?.error && !shown ? <Banner>{errorMessage(block.error)}</Banner> : null}
      {block ? <SaveButton block={block} ready={ready} /> : null}
    </Card>
  );
  return (
    <section id={name ? blockId(name) : undefined} className="flex flex-col gap-2">
      <h2 className="ch-caps px-4 text-2xs text-fg-muted">{title}</h2>
      {block ? <form onSubmit={(e) => { e.preventDefault(); if (ready !== false) block.submit(); }}>{inside}</form> : inside}
      {hint ? <p className="px-4 text-xs text-fg-muted">{hint}</p> : null}
    </section>
  );
}
