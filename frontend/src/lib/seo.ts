import { SITE_URL } from './config';
import type { Profile } from './types';

/** Absolute canonical address for a site path. */
export const canonical = (path: string): string => `${SITE_URL}${path}`;

/** Structured data describing the site owner. Email and phone are deliberately left out. */
export function personJsonLd(profile: Profile) {
  return {
    '@context': 'https://schema.org',
    '@type': 'Person',
    name: profile.name,
    jobTitle: profile.headline,
    url: SITE_URL + '/',
    sameAs: profile.social_links.map((link) => link.url),
    ...(profile.location ? { address: { '@type': 'PostalAddress', addressLocality: profile.location } } : {}),
  };
}
