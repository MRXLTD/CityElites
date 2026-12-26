/** The site's lime artwork, behind the card "Your seat is waiting" and the highlighted plan. */
export const ARTWORK = "url('/gfx/images/landing/Banner-img-1.jpg')";

/**
 * The same artwork in the member's accent: its light and dark without its
 * colour, laid over the accent. Middle grey leaves the accent as it is.
 */
export const folds = {
  className: 'bg-action bg-cover bg-center text-action-fg bg-blend-hard-light',
  style: { backgroundImage: "url('/gfx/images/landing/banner-folds.webp')" },
} as const;

/** ... and as it is, for the site: guests always see lime. */
export const artwork = {
  className: 'bg-action bg-cover bg-center text-action-fg',
  style: { backgroundImage: ARTWORK },
} as const;
