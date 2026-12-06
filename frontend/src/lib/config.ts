const raw = import.meta.env.API_BASE_URL ?? process.env.API_BASE_URL ?? 'http://127.0.0.1:8000/api/v1';

/** Base address of the public API, without a trailing slash. */
export const API_BASE: string = String(raw).replace(/\/$/, '');

/** Origin (scheme, host, port) of the API, used to download media during the build. */
export const API_ORIGIN: string = new URL(API_BASE).origin;

/** Public address of the finished site. */
export const SITE_URL: string = String(import.meta.env.SITE_URL ?? process.env.SITE_URL ?? 'http://localhost:4321').replace(/\/$/, '');

/** Absolute address of a media file for the build to download. */
export const mediaUrl = (path: string): string => (/^https?:\/\//.test(path) ? path : `${API_ORIGIN}${path}`);
