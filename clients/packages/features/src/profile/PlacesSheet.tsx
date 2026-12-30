import { t } from '@collabhub/i18n';
import { Card, Icon, Sheet } from '@collabhub/ui';

/** Where a brand is: its locations as a list, opened from "3 locations" (user decision 2026-12-30). */
export function PlacesSheet({ open, onOpenChange, name, places }: { open: boolean; onOpenChange: (open: boolean) => void; name: string; places: { label: string; address: string }[] }) {
  return (
    <Sheet open={open} onOpenChange={onOpenChange} title={t('profile.placesOf', { name })} closeLabel={t('common.close')}>
      <Card tone="list" padding="none">
        {places.map((p) => (
          <div key={`${p.label}-${p.address}`} className="flex items-start gap-3 px-4 py-3.5">
            <Icon name="pin" className="mt-0.5 text-accent" />
            <span className="min-w-0">
              <span className="block font-display text-base">{p.label}</span>
              {p.address !== p.label ? <span className="mt-0.5 block text-sm text-fg-muted">{p.address}</span> : null}
            </span>
          </div>
        ))}
      </Card>
    </Sheet>
  );
}
