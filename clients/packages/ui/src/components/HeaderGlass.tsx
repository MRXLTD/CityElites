import { cx } from '../cx';

/**
 * What a header stands on: the page passes behind it, blurred, and is never
 * cut off at its edge, which fades out below it (user decision 2026-12-24, as
 * on the iPhone). Put it in a header with a z-index of its own. `shown`: off
 * while nothing has passed under the header yet.
 */
export function HeaderGlass({ shown = true }: { shown?: boolean }) {
  return <div aria-hidden="true" className={cx('ch-header-glass glass glass-bar transition-opacity transition-base', !shown && 'opacity-0')} />;
}
