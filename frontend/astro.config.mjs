// @ts-check
import { defineConfig } from 'astro/config';
import sitemap from '@astrojs/sitemap';

// Load a local .env file when present. Real environment variables always win.
try {
  process.loadEnvFile();
} catch {
  /* no .env file */
}

const apiBase = (process.env.API_BASE_URL ?? 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '');
const apiUrl = new URL(apiBase);

// In production Nginx serves the site and forwards /api and /storage to Laravel on the same origin.
// The dev and preview servers imitate that, so images, downloads and the contact form behave the same.
const proxy = { '/api': apiUrl.origin, '/storage': apiUrl.origin };

export default defineConfig({
  site: process.env.SITE_URL ?? 'http://localhost:4321',
  output: 'static',
  trailingSlash: 'ignore',
  // External stylesheets only, so the public CSP can stay strict (docs/SECURITY.md).
  build: { inlineStylesheets: 'never' },
  integrations: [sitemap()],
  // Astro downloads and optimises originals from the API at build time (ADR-0003).
  image: {
    remotePatterns: [
      {
        protocol: apiUrl.protocol.replace(':', ''),
        hostname: apiUrl.hostname,
        ...(apiUrl.port ? { port: apiUrl.port } : {}),
      },
    ],
  },
  vite: {
    server: { proxy },
    preview: { proxy },
    // Never inline scripts into the HTML: the public Content Security Policy allows external scripts only.
    build: { assetsInlineLimit: 0 },
  },
});
