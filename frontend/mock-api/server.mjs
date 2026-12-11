// Mock of the public read API (docs/API_SPECIFICATION.md), built from the legacy seed data.
// Lets the frontend be developed and tested without the Laravel backend running.
// Usage: npm run mock-api   (listens on http://127.0.0.1:8787)
// Everything except projects with a publishing hold is treated as published, like a reviewed site.
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const legacy = path.resolve(here, '../../backend/database/data/legacy');
const PORT = Number(process.env.MOCK_API_PORT ?? 8787);

const projectsData = JSON.parse(fs.readFileSync(path.join(legacy, 'projects.json'), 'utf8'));
const contentData = JSON.parse(fs.readFileSync(path.join(legacy, 'content.json'), 'utf8'));

let sharp = null;
try { sharp = (await import('sharp')).default; } catch { /* dimensions fall back to defaults */ }

const slugify = (s) => s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const types = { ...contentData.technology_types };
for (const t of projectsData.technologies) types[t.name] = t.type;
const featured = new Set(contentData.featured_technologies);
const tech = (name) => ({ slug: slugify(name), name, type: types[name] ?? 'tool', is_featured: featured.has(name) });

async function dims(file) {
  if (file.endsWith('.svg')) return [960, 600];
  try { const m = await sharp(file).metadata(); return [m.width ?? null, m.height ?? null]; } catch { return [1280, 800]; }
}
const mime = (f) => ({ '.svg': 'image/svg+xml', '.webp': 'image/webp', '.png': 'image/png', '.jpg': 'image/jpeg', '.pdf': 'application/pdf' }[path.extname(f)] ?? 'application/octet-stream');

async function image(img) {
  const file = path.join(legacy, 'images', img.file);
  const [width, height] = await dims(file);
  return { original_url: `/storage/images/${img.file}`, width, height, mime: mime(img.file), alt: img.alt, is_placeholder: img.is_placeholder, caption: null };
}

const categories = Object.fromEntries(projectsData.categories.map((c) => [c.slug, { slug: c.slug, name: c.name }]));
const projectDetails = [];
for (const p of projectsData.projects.filter((x) => !x.publish_block_reason)) {
  const images = [];
  for (const i of p.images) images.push(await image(i));
  projectDetails.push({
    slug: p.slug, title: p.title, summary: p.summary, category: categories[p.category],
    status_label: p.status_label, is_featured: p.is_featured,
    technologies: p.technologies.map(tech), cover: images[0] ?? null, published_at: '2026-11-01T09:00:00Z',
    problem: p.problem, objectives: null, role: null, approach: null, challenges: null, outcomes: null, lessons: null,
    description_markdown: null, public_note: p.public_note, link_note: p.link_note,
    features: p.features, links: p.links.map((l) => ({ label: l.label, url: l.url, type: l.type })), images,
    downloads: p.downloads.map((d) => ({ label: d.file, url: `/storage/downloads/${d.file}`, mime: 'application/pdf', size: 1000 })),
    seo: { title: null, description: null },
    sort_order: p.sort_order,
  });
}
projectDetails.sort((a, b) => a.sort_order - b.sort_order);
const summary = ({ problem, objectives, role, approach, challenges, outcomes, lessons, description_markdown, public_note, link_note, features, links, images, downloads, seo, sort_order, ...rest }) => rest;

const profile = {
  name: contentData.settings.owner_name, headline: contentData.settings.headline, intro: contentData.settings.intro_text,
  bio_markdown: contentData.settings.bio_markdown, privacy_markdown: contentData.settings.privacy_markdown ?? null, location: contentData.settings.location,
  contact: { email: 'hello@example.com', phone: null, whatsapp_number: null },
  tiktok: { handle: contentData.settings.tiktok_handle, followers_label: contentData.settings.tiktok_followers_label },
  social_links: contentData.social_links.map(({ platform, label, url }) => ({ platform, label, url })),
  overcend: null,
  seo: { title: contentData.settings.default_seo_title, description: contentData.settings.default_seo_description },
  portrait: { original_url: '/storage/mock/portrait.svg', width: 320, height: 320, mime: 'image/svg+xml', alt: contentData.settings.owner_name, is_placeholder: true, caption: null },
  cv: null, default_og_image: null, content_showcase: [],
};
const portraitSvg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 320"><rect width="320" height="320" fill="#16223D"/><circle cx="160" cy="124" r="56" fill="#2DD4BF" opacity=".55"/><path d="M50 320c8-78 52-112 110-112s102 34 110 112z" fill="#5B8CFF" opacity=".5"/></svg>`;

const services = contentData.services.map((s) => ({ slug: s.slug, title: s.title, summary: s.summary, icon_key: s.icon_key, items: s.items, technologies: s.technologies.map(tech) }));
const skills = contentData.skill_categories.map((c) => ({ slug: c.slug, name: c.name, skills: c.skills.map((name) => ({ name, description: null })) }));
const experiences = contentData.experiences.map((e) => ({ organisation: e.organisation, role_title: e.role_title, location: e.location, start_date: e.start_date, end_date: e.end_date, is_current: e.is_current, summary: null, highlights: e.highlights, technologies: [] }));
const education = contentData.education.map((e) => ({ institution: e.institution, qualification: e.qualification, start_year: e.start_year, end_year: e.end_year, description: null }));
const certifications = contentData.certifications.map((c) => ({ title: c.title, issuer: c.issuer, issued_on: c.issued_on, credential_url: null, note: c.note }));
const technologies = Object.keys(types).sort().map(tech);
// Test switch: POST /__mock/services?count=0 hides all services, ?count=7 shows 7 (simulates publishing in the admin).
let visibleServices = services.length;

function paginate(items, page, perPage, base) {
  const total = items.length, last = Math.max(1, Math.ceil(total / perPage));
  const link = (p) => (p >= 1 && p <= last ? `${base}?page=${p}` : null);
  return { data: items.slice((page - 1) * perPage, page * perPage),
    links: { first: link(1), last: link(last), prev: link(page - 1), next: link(page + 1) },
    meta: { current_page: page, last_page: last, per_page: perPage, total } };
}
const send = (res, status, body, type = 'application/json') => {
  res.writeHead(status, { 'Content-Type': type, 'Cache-Control': 'no-store' });
  res.end(typeof body === 'string' || Buffer.isBuffer(body) ? body : JSON.stringify(body));
};

const server = http.createServer((req, res) => {
  const url = new URL(req.url, `http://${req.headers.host}`);
  const p = url.pathname.replace(/\/$/, '');
  const q = url.searchParams;
  if (process.env.MOCK_API_LOG) console.log(req.method, req.url);

  if (p === '/storage/mock/portrait.svg') return send(res, 200, portraitSvg, 'image/svg+xml');
  const media = p.match(/^\/storage\/(images|downloads)\/([\w.-]+)$/);
  if (media) {
    const file = path.join(legacy, media[1], media[2]);
    return fs.existsSync(file) ? send(res, 200, fs.readFileSync(file), mime(file)) : send(res, 404, { message: 'Not found.' });
  }
  if (req.method === 'POST' && p === '/__mock/services') { visibleServices = Number(q.get('count') ?? services.length); return send(res, 200, { visible: visibleServices }); }
  if (!p.startsWith('/api/v1')) return send(res, 404, { message: 'Not found.' });
  const route = p.slice('/api/v1'.length);

  if (route === '/profile') return send(res, 200, { data: profile });
  if (route === '/services') return send(res, 200, { data: services.slice(0, visibleServices) });
  if (route === '/skills') return send(res, 200, { data: skills });
  if (route === '/experiences') return send(res, 200, { data: experiences });
  if (route === '/education') return send(res, 200, { data: education });
  if (route === '/certifications') return send(res, 200, { data: certifications });
  if (route === '/technologies') return send(res, 200, { data: technologies });
  if (route === '/articles') return send(res, 200, { data: [], links: {}, meta: { current_page: 1, last_page: 1, per_page: 12, total: 0 } });
  if (route === '/projects') {
    const perPage = Number(q.get('per_page') ?? 12), page = Number(q.get('page') ?? 1);
    if (!(perPage >= 1 && perPage <= 50)) return send(res, 422, { message: 'Invalid per_page.', errors: { per_page: ['Invalid.'] } });
    let list = projectDetails;
    if (q.get('category')) list = list.filter((x) => x.category.slug === q.get('category'));
    if (q.get('technology')) list = list.filter((x) => x.technologies.some((t) => t.slug === q.get('technology')));
    if (q.has('featured')) list = list.filter((x) => x.is_featured === ['true', '1'].includes(q.get('featured')));
    return send(res, 200, paginate(list.map(summary), page, perPage, `${url.origin}/api/v1/projects`));
  }
  const one = route.match(/^\/projects\/([\w-]+)$/);
  if (one) {
    const found = projectDetails.find((x) => x.slug === one[1]);
    return found ? send(res, 200, { data: found }) : send(res, 404, { message: 'Not found.' });
  }
  if (req.method === 'POST' && route === '/contact') {
    let raw = '';
    req.on('data', (chunk) => { raw += chunk; });
    req.on('end', () => {
      let body = {};
      try { body = JSON.parse(raw || '{}'); } catch { /* treated as empty */ }
      const errors = {};
      const need = { name: 'name', email: 'email', enquiry_type: 'enquiry type', subject: 'subject', message: 'message' };
      for (const [key, label] of Object.entries(need)) if (!String(body[key] ?? '').trim()) errors[key] = [`The ${label} field is required.`];
      if (!errors.email && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(body.email)) errors.email = ['The email field must be a valid email address.'];
      if (!errors.message && String(body.message).length < 10) errors.message = ['The message field must be at least 10 characters.'];
      if (body.privacy_accepted !== true) errors.privacy_accepted = ['Please confirm that you have read the privacy notice.'];
      if (Object.keys(errors).length) return send(res, 422, { message: 'The given data was invalid.', errors });
      if (String(body.subject).toLowerCase().includes('ratelimit')) return send(res, 429, { message: 'Too many requests.' });
      if (String(body.subject).toLowerCase().includes('servererror')) return send(res, 500, { message: 'Server Error' });
      return send(res, 201, { message: 'Thanks, your message was received.', data: { reference: '01MOCKREFERENCE0000000000' } });
    });
    return;
  }
  return send(res, 404, { message: 'Not found.' });
});
server.listen(PORT, '127.0.0.1', () => console.log(`Mock API on http://127.0.0.1:${PORT}/api/v1 (${projectDetails.length} published projects)`));
