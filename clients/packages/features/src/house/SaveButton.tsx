import { t } from '@collabhub/i18n';
import { Icon, cx, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { useSave } from './queries';

/**
 * The heart (never a bookmark, user decision 2026-12-26), red once saved whatever the accent (2026-12-30). On a creator: the
 * brand's own list, seen by its team alone. On a `brand`: the creator's own.
 */
export function SaveButton({ username, name, saved, brand = false, size = 'md' }: { username: string; name: string; saved: boolean; brand?: boolean; size?: 'md' | 'lg' | 'photo' }) {
  const save = useSave(brand);
  const toast = useToast();
  // At once under the finger; back again if the server says no.
  const [on, setOn] = useState(saved);
  useEffect(() => setOn(saved), [saved]);
  const flip = () => {
    const next = !on;
    setOn(next);
    save
      .mutateAsync({ username, saved: next })
      .then(() => toast.show(t(next ? 'club.saved' : 'club.unsaved'), next ? undefined : 'info'))
      .catch((e: unknown) => {
        setOn(!next);
        toast.show(errorMessage(e), 'error');
      });
  };
  return (
    <button
      type="button"
      aria-pressed={on}
      aria-label={t(on ? (brand ? 'club.unsaveBrand' : 'club.unsave') : 'club.save', { name })}
      disabled={save.isPending}
      onClick={flip}
      className={cx(
        'tap flex items-center justify-center rounded-round outline-focus active:scale-95 focus-visible:outline-2',
        size === 'lg' ? 'size-12 bg-surface ring-1 ring-border' : 'size-11',
        on ? 'text-badge' : size === 'md' ? 'text-fg-muted' : 'text-fg',
      )}
    >
      {size === 'photo' ? (
        <span className="glass flex size-9 items-center justify-center rounded-round ring-1 ring-border">
          <Icon name={on ? 'heartFull' : 'heart'} size="md" />
        </span>
      ) : (
        <Icon name={on ? 'heartFull' : 'heart'} size={size === 'lg' ? 'lg' : 'md'} />
      )}
    </button>
  );
}
