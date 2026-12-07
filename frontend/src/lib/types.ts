// Shapes returned by the public API (docs/API_SPECIFICATION.md).

export interface ApiImage {
  original_url: string;
  width: number | null;
  height: number | null;
  mime: string | null;
  alt: string | null;
  is_placeholder: boolean;
  caption: string | null;
}

export interface ApiDownload {
  label: string;
  url: string;
  mime: string | null;
  size: number | null;
}

export interface Technology {
  slug: string;
  name: string;
  type: 'language' | 'tool' | 'platform' | 'concept';
  is_featured: boolean;
}

export interface ProjectSummary {
  slug: string;
  title: string;
  summary: string;
  category: { slug: string; name: string };
  status_label: string | null;
  is_featured: boolean;
  technologies: Technology[];
  cover: ApiImage | null;
  published_at: string | null;
}

export interface ProjectDetail extends ProjectSummary {
  problem: string | null;
  objectives: string | null;
  role: string | null;
  approach: string | null;
  challenges: string | null;
  outcomes: string | null;
  lessons: string | null;
  description_markdown: string | null;
  public_note: string | null;
  link_note: string | null;
  features: string[];
  links: { label: string; url: string; type: string }[];
  images: ApiImage[];
  downloads: ApiDownload[];
  seo: { title: string | null; description: string | null };
}

export interface Profile {
  name: string;
  headline: string;
  intro: string;
  bio_markdown: string | null;
  privacy_markdown: string | null;
  location: string | null;
  contact: { email: string | null; phone: string | null; whatsapp_number: string | null };
  tiktok: { handle: string | null; followers_label: string | null };
  social_links: { platform: string; label: string; url: string }[];
  overcend: { heading: string | null; body: string | null } | null;
  seo: { title: string | null; description: string | null };
  portrait: ApiImage | null;
  cv: ApiDownload | null;
  default_og_image: ApiImage | null;
  content_showcase: ApiImage[];
}

export interface Service {
  slug: string;
  title: string;
  summary: string;
  icon_key: string;
  items: string[];
  technologies: Technology[];
}

export interface SkillCategory {
  slug: string;
  name: string;
  skills: { name: string; description: string | null }[];
}

export interface Experience {
  organisation: string;
  role_title: string;
  location: string | null;
  start_date: string;
  end_date: string | null;
  is_current: boolean;
  summary: string | null;
  highlights: string[];
  technologies: Technology[];
}

export interface Education {
  institution: string;
  qualification: string;
  start_year: number;
  end_year: number | null;
  description: string | null;
}

export interface Certification {
  title: string;
  issuer: string;
  issued_on: string;
  credential_url: string | null;
  note: string | null;
}

export interface Paginated<T> {
  data: T[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}
