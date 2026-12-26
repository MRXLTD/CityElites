import type { IconName } from '@collabhub/ui';

/** What each fact on an About page looks like (server: Domain\Identity\About, which has the words). */
const icons: Record<string, IconName> = {
  languages: 'globe',
  formats: 'camera',
  equipment: 'sliders',
  days: 'calendar',
  travel: 'pin',
  ready: 'time',
  company: 'users',
  hours: 'time',
  filming: 'camera',
  dress: 'gem',
  way: 'pin',
  parking: 'compass',
  good_for: 'users',
  prices: 'card',
  family: 'heart',
  links: 'link',
};

export const aboutIcon = (key: string): IconName => icons[key] ?? 'star';
