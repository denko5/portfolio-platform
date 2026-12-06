# Frontend

The public website: a static site built with Astro 7. It reads published content from the Laravel API at build time and produces plain HTML, CSS and a little JavaScript.

## Commands (run inside `frontend`)

```powershell
npm install            # first time only, then commit package-lock.json
npm run mock-api       # offline stand-in for the API, built from the seed data
npm run dev            # development server on http://localhost:4321
npm run build          # production build into dist/
npm run preview        # serve dist/ locally
npm test               # unit tests
```

## Choosing where content comes from

Copy `.env.example` to `.env`. Set `API_BASE_URL` to the real backend (`http://127.0.0.1:8000/api/v1`, with `php artisan serve` running) or to the mock (`http://127.0.0.1:8787/api/v1`, with `npm run mock-api` running).

The dev and preview servers forward `/api` and `/storage` to the API origin, imitating the single-origin Nginx setup used in production.

## Rules

- Only published content from the API is shown. Nothing is invented: empty case-study sections are hidden.
- No inline scripts or inline styles, so the public Content Security Policy can stay strict.
- Images are downloaded and optimised at build time. SVG placeholders are served as they are.
- See `docs/DESIGN.md` and `docs/ARCHITECTURE.md`.
