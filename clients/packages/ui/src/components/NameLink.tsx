import { Icon } from './Icon';

/**
 * Whose a page is, above its title: the name opens their profile. Only on the
 * opened page, never on a card, where it would be hit by mistake (user decision
 * 2026-12-30).
 */
export function NameLink({ name, onOpen }: { name: string; onOpen?: () => void }) {
  if (!onOpen) return <>{name}</>;
  return (
    <button
      type="button"
      onClick={onOpen}
      className="tap ch-name-link inline-flex items-center gap-2 outline-focus focus-visible:outline-2"
    >
      {name}
      <Icon name="chevron" size="sm" />
    </button>
  );
}
