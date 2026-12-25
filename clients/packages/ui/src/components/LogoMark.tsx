import type { SVGProps } from 'react';
import { mark } from './mark';

/** The logo's mark: the crown in the accent over its bar in the text colour (`.ch-mark`, sized by the font size). */
export function LogoMark({ className = '' }: { className?: string }) {
  return (
    <svg viewBox={mark.viewBox} aria-hidden="true" className={`ch-mark ${className}`}>
      <path className="ch-mark-crown" d={mark.crown} />
      <path className="ch-mark-bar" d={mark.bar} />
    </svg>
  );
}

export interface MarkIconProps extends SVGProps<SVGSVGElement> {
  /** Accessible name. Leave empty when it only decorates. */
  label?: string;
}

/** The same mark in one colour, that of the text around it, as large as its class says: the icon `logo` and the City Elite bubble. */
export function MarkIcon({ label, ...rest }: MarkIconProps) {
  return (
    <svg viewBox={mark.viewBox} fill="currentColor" role={label ? 'img' : undefined} aria-label={label} aria-hidden={label ? undefined : true} {...rest}>
      <path d={mark.crown} />
      <path d={mark.bar} />
    </svg>
  );
}
