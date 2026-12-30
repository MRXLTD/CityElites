import { cx } from '../cx';
import { Icon } from './Icon';

/** A brand's rating, "4.9/5", with the verified badge after it: never a star before it (user decision 2026-12-30). */
export function Rating({ value, size = 'sm', className }: { value: string; size?: 'xs' | 'sm' | 'md'; className?: string }) {
  return (
    <span className={cx('inline-flex items-center gap-1 whitespace-nowrap', className)}>
      {value}
      <Icon name="verified" size={size} className="text-action" />
    </span>
  );
}
