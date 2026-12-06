import { API_BASE } from './config';
import type {
  Certification, Education, Experience, Paginated, Profile, ProjectDetail, ProjectSummary, Service, SkillCategory, Technology,
} from './types';

export class ApiError extends Error {}

const cache = new Map<string, Promise<unknown>>();

/** GET a JSON document from the public API. Results are cached for the duration of one build. */
function request<T>(path: string, params: Record<string, string | number | boolean | undefined> = {}): Promise<T> {
  const url = new URL(API_BASE + path);
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined) url.searchParams.set(key, String(value));
  }
  const key = url.toString();

  if (!cache.has(key)) {
    cache.set(key, (async () => {
      let response: Response;
      try {
        response = await fetch(url, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(20_000) });
      } catch (cause) {
        throw new ApiError(`Could not reach the API at ${API_BASE}. Start the backend, or run "npm run mock-api" and point API_BASE_URL at it. (${(cause as Error).message})`);
      }
      if (!response.ok) {
        throw new ApiError(`The API answered ${response.status} for ${url.pathname}.`);
      }
      return response.json();
    })());
  }
  return cache.get(key) as Promise<T>;
}

export const getProfile = async () => (await request<{ data: Profile }>('/profile')).data;
export const getServices = async () => (await request<{ data: Service[] }>('/services')).data;
export const getSkills = async () => (await request<{ data: SkillCategory[] }>('/skills')).data;
export const getExperiences = async () => (await request<{ data: Experience[] }>('/experiences')).data;
export const getEducation = async () => (await request<{ data: Education[] }>('/education')).data;
export const getCertifications = async () => (await request<{ data: Certification[] }>('/certifications')).data;
export const getTechnologies = async () => (await request<{ data: Technology[] }>('/technologies')).data;
export const getProject = async (slug: string) => (await request<{ data: ProjectDetail }>(`/projects/${slug}`)).data;

/** Every published project, following pagination (the catalogue is small). */
export async function getAllProjects(filters: { featured?: boolean } = {}): Promise<ProjectSummary[]> {
  const all: ProjectSummary[] = [];
  for (let page = 1; ; page++) {
    const result = await request<Paginated<ProjectSummary>>('/projects', { per_page: 50, page, featured: filters.featured });
    all.push(...result.data);
    if (page >= result.meta.last_page) break;
  }
  return all;
}

export const getFeaturedProjects = () => getAllProjects({ featured: true });

/** Articles are optional: the blog stays hidden until the first one is published. */
export async function getArticleCount(): Promise<number> {
  const result = await request<Paginated<unknown>>('/articles');
  return result.meta.total;
}
