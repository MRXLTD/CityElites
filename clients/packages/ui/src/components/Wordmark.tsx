export interface WordmarkProps {
  /** The plain part of the name. */
  lead: string;
  /** The highlighted part of the name. */
  accent: string;
  size?: 'md' | 'lg';
  /** Initials only, for the tablet rail. */
  compact?: boolean;
}

/** The text logo: one name, the second half in the accent colour. */
export function Wordmark({ lead, accent, size = 'md', compact }: WordmarkProps) {
  if (compact) {
    return (
      <span aria-label={lead + accent} className="flex size-12 items-center justify-center rounded-round bg-surface font-display text-lg font-bold uppercase tracking-tighter text-fg ring-1 ring-border">
        {lead.charAt(0)}
        <span className="text-accent">{accent.charAt(0)}</span>
      </span>
    );
  }
  return (
    <span className={`font-display font-bold uppercase leading-none tracking-tighter text-fg ${size === 'lg' ? 'text-3xl' : 'text-xl lg:text-2xl'}`}>
      {lead}
      <span className="text-accent">{accent}</span>
    </span>
  );
}
