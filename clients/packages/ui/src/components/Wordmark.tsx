export interface WordmarkProps {
  /** The plain part of the name. */
  lead: string;
  /** The highlighted part of the name. */
  accent: string;
  size?: 'md' | 'lg';
  /** Initials only, for the tablet rail. */
  compact?: boolean;
}

/** The crown mark: accent crown over a bar in the text colour (`.ch-mark`, sized by font size). */
export function LogoMark({ className }: { className?: string }) {
  return (
    <span aria-hidden="true" className={`ch-mark ${className ?? ''}`}>
      <span className="ch-mark-crown" />
      <span className="ch-mark-bar" />
    </span>
  );
}

/** The text logo: the crown mark, then one name, the second half in the accent colour. */
export function Wordmark({ lead, accent, size = 'md', compact }: WordmarkProps) {
  if (compact) {
    return (
      <span role="img" aria-label={lead + accent} className="flex size-12 items-center justify-center rounded-round bg-surface text-xl ring-1 ring-border">
        <LogoMark />
      </span>
    );
  }
  return (
    // Crown at cap height, then the name with its space kept ("CITY ELITES", user decision 2026-12-19).
    <span aria-label={lead + accent} className={`inline-flex items-baseline gap-1.5 font-display font-bold uppercase leading-none tracking-tighter text-fg ${size === 'lg' ? 'text-3xl' : 'text-xl lg:text-2xl'}`}>
      <LogoMark className="ch-mark-cap" />
      <span aria-hidden="true">
        {lead.trimEnd()}{' '}
        <span className="text-accent">{accent}</span>
      </span>
    </span>
  );
}
