/**
 * English catalogue. All user-facing copy lives in files like this one, never
 * in components. Adding a language means adding a sibling file with the same shape.
 */
export const en = {
  nav: { home: 'Home', discover: 'Discover', bookings: 'Bookings', inbox: 'Inbox', me: 'Me' },
  common: { close: 'Close', continue: 'Continue', cancel: 'Cancel' },
  tier: { member: 'Member', insider: 'Insider', icon: 'Icon' },
  home: {
    greeting: 'Hello, {name}.',
    memberLabel: 'Member',
    scoreLabel: 'Collab score',
    scoreDetail: '{visits} visits',
    nextVisit: 'Next visit',
    showPass: 'Show pass',
    invitations: 'Invitations',
    emptyTitle: 'No invitations yet',
    emptyBody: 'New invitations that match your profile appear here.',
  },
} as const;

export type Catalogue = typeof en;
