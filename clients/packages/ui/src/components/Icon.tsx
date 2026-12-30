import type { SVGProps } from 'react';
import { iconPaths, solidIcons, type IconName } from './icons';
import { MarkIcon } from './LogoMark';

export interface IconProps extends Omit<SVGProps<SVGSVGElement>, 'name'> {
  /** `logo` is the crown of the logo itself, never a drawn crown (user decision 2026-12-23). */
  name: IconName | 'logo';
  /** Accessible name. Leave empty for decorative icons. */
  label?: string;
  /** `tile`: large, behind a number on Home. */
  size?: 'xs' | 'sm' | 'md' | 'lg' | 'tile';
}

const sizes = { xs: 'size-3', sm: 'size-4', md: 'size-5', lg: 'size-6', tile: 'size-24' } as const;

export function Icon({ name, label, size = 'md', className, ...rest }: IconProps) {
  if (name === 'logo') {
    return <MarkIcon label={label} className={`${sizes[size]} shrink-0 ${className ?? ''}`} {...rest} />;
  }
  const solid = solidIcons.has(name);
  return (
    <svg
      viewBox="0 0 24 24"
      fill={solid ? 'currentColor' : 'none'}
      stroke={solid ? 'none' : 'currentColor'}
      fillRule={name === 'verified' ? 'evenodd' : undefined}
      strokeWidth={1.7}
      strokeLinecap="round"
      strokeLinejoin="round"
      className={`${sizes[size]} shrink-0 ${className ?? ''}`}
      role={label ? 'img' : undefined}
      aria-label={label}
      aria-hidden={label ? undefined : true}
      {...rest}
    >
      <path d={iconPaths[name]} />
    </svg>
  );
}
