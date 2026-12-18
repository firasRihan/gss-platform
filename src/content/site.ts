import seed from './site.json';

export type CmsImage = { id: number; url: string; alt: string; mime: string; width: number; height: number };
export const imageSlots = ['main', 'detail', 'materials', 'direction', 'sorting'] as const;
type ImageSlot = (typeof imageSlots)[number];
export const projectCategories = ['landfill', 'sorting', 'composting', 'systems', 'other'] as const;
export type ProjectCategory = (typeof projectCategories)[number];
type ProjectDetails = { location: string; scope: string; category: ProjectCategory };
export type Job = { id: string; title: string; location: string; description: string; open: boolean };
export type MapPoint = { label: string; latitude: number; longitude: number };
export type Certification = { title: string; description: string; image?: CmsImage };
export type Entry = {
  copy?: Record<string, string>;
  locations?: MapPoint[];
  certifications?: Certification[];
  gallery?: CmsImage[];
  jobs?: Job[];
  title: string; summary: string; sections: string[][];
  social?: Record<string, string>;
  images?: Partial<Record<ImageSlot, CmsImage>>; project?: ProjectDetails;
  figures?: NumericProjectFigure[]; supportingCaption?: string; richSections?: string[][];
};
export type EntryKey = keyof typeof seed;
export const entryKeys = Object.keys(seed) as EntryKey[];
export type NumericProjectFigure = { value: number; unit: string; qualifier: string; animate?: boolean };
export type ProjectFigure = NumericProjectFigure | { label: string; qualifier: string };

export const pages = [
  { key: 'about', path: 'about', label: 'About Us' },
  { key: 'services', path: 'services', label: 'Services' },
  { key: 'projects', path: 'projects', label: 'Projects' },
  { key: 'sustainability', path: 'esg', label: 'ESG' },
  { key: 'careers', path: 'careers', label: 'Careers' },
  { key: 'contact', path: 'contact', label: 'Contact Us' },
] as const;

export const projects = [
  { key: 'saida', location: 'Saida, Lebanon', type: 'Rehabilitation', alt: 'Aerial view of the park on the restored Saida dumpsite', metric: { label: '2015', qualifier: 'Rehabilitation completed' }, source: '14–17' },
  { key: 'al-ghadir', location: 'Ghadir, Lebanon', type: 'Sanitary landfill', alt: 'Engineered landfill cell at Al Ghadir', metric: { value: 1500, unit: 'tonnes/day', qualifier: 'Reported waste handling capacity' }, source: '11–13' },
  { key: 'beirut-mount-lebanon', location: 'Beirut and Mount Lebanon', type: 'Integrated waste treatment', alt: 'Sorting equipment inside a waste treatment facility serving Beirut and Mount Lebanon', metric: { value: 4000, unit: 'tonnes/day', qualifier: 'Reported treatment-system capacity' }, source: '18–22' },
  { key: 'amroussieh', location: 'Amroussieh, Lebanon', type: 'Mechanical sorting', alt: 'Mechanical sorting equipment inside the Amroussieh plant', metric: { value: 1200, unit: 'tonnes/day', qualifier: 'Designed processing capacity' }, source: '23–26' },
  { key: 'coral', location: 'Beirut, Lebanon', type: 'Composting technology', alt: 'Interior of the Coral composting plant', metric: { value: 38, unit: 'tunnels', qualifier: 'Specialised composting tunnels' }, source: '27–29' },
  { key: 'baalbek', location: 'Baalbek, Lebanon', type: 'Operations and maintenance', alt: 'Workers on a sorting line at the Baalbek plant', metric: null, source: '30–31' },
  { key: 'ghadir-composting', location: 'Ghadir, Lebanon', type: 'Composting', alt: 'Site works for the Ghadir composting plant', metric: { value: 750, unit: 'tonnes/day', qualifier: 'Designed organic waste treatment capacity' }, source: '32–33' },
] as const;

export const email = 'info@gssgreen.com';
export const projectPath = (key: string) => `/projects/${key}/`;
const reconstructedPhotos = new Set([
  'al-ghadir', 'al-ghadir-basins', 'beirut-mount-lebanon', 'ghadir-composting',
  'ghadir-composting-structure', 'saida',
]);
export const projectImage = (key: string) =>
  `/assets/projects/${key}${reconstructedPhotos.has(key) ? '-ai-reconstruction' : ''}.webp`;
export const isReconstruction = (src: string) => /-ai-reconstruction(?:-\d+)?\.webp$/.test(src);
export type WebsiteProject = {
  key: string; location: string; type: string; alt: string; metric: ProjectFigure | null;
  managed?: boolean; category?: ProjectCategory;
};

export function editedMetric(metric: ProjectFigure, entry: Entry, index: number): ProjectFigure {
  const field = (name: string) => entry.copy?.['figure-' + index + '-' + name];
  const qualifier = field('qualifier') ?? metric.qualifier;
  if ('label' in metric) return { label: field('value') ?? metric.label, qualifier };
  return { ...metric, value: Number(field('value') ?? metric.value), unit: field('unit') ?? metric.unit, qualifier };
}

export function getProjects(content: Record<string, Entry>): WebsiteProject[] {
  const managed = Object.entries(content).flatMap(([key, entry]) => {
    const project = entry.project;
    return project ? [{
      key, location: project.location, type: project.scope, category: project.category,
      alt: '', metric: null, managed: true,
    }] : [];
  });
  return [...projects.map(project => ({
    ...project,
    metric: project.metric ? editedMetric(project.metric, content[project.key], 0) : null,
    location: content[project.key].copy?.location ?? project.location,
    type: content[project.key].copy?.scope ?? project.type,
  })), ...managed];
}

export async function getPaths() {
  return ['/', ...pages.map(({ path }) => `/${path}/`), ...getProjects(await getContent()).map(({ key }) => projectPath(key))];
}

export const archivalProjectPhotos: Partial<Record<string, {
  caption: string; width: number; height: number;
}>> = {
  'al-ghadir': { caption: 'Landfill cell during construction', width: 342, height: 227 },
  'ghadir-composting': { caption: 'Civil works at the composting plant', width: 465, height: 324 },
};
export const archivalPhotoSizes = '(max-width: 428px) calc(100vw - 48px), 380px';

export const imageExtensions: Readonly<Record<string, string>> = {
  'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp',
};
const detailPhotos = new Set([
  'al-ghadir-basins', 'amroussieh-conveyor', 'baalbek-materials', 'beirut-collection',
  'coral-equipment', 'ghadir-composting-structure',
]);

export function entryPhoto(key: string, entry: Entry, slot: ImageSlot, src: string, alt: string) {
  const image = entry.images?.[slot];
  if (image) {
    return {
      src: `/gss-media/${key}-${slot}.${imageExtensions[image.mime]}${import.meta.env.DEV ? '/' : ''}?v=${image.id}`,
      alt: image.alt, width: image.width, height: image.height,
    };
  }
  const photo = /^\/assets\/projects\/([\w-]+)\.webp$/.exec(src);
  if (!photo) return { src, alt };
  const width = detailPhotos.has(photo[1].replace(/-ai-reconstruction$/, '')) ? 1400 : 1800;
  return {
    src, alt,
    srcset: `${projectImage(`${photo[1]}-900`)} 900w, ${src} ${width}w`,
    sizes: '(max-width: 850px) calc(100vw - 48px), 48vw',
  };
}

function isCmsImage(value: unknown, endpoint: URL): value is CmsImage {
  if (!value || typeof value !== 'object') return false;
  const { id, url, alt, mime, width, height } = value as CmsImage;
  if (!Number.isSafeInteger(id) || id < 1 || typeof url !== 'string'
    || typeof alt !== 'string' || !alt.trim() || !Object.hasOwn(imageExtensions, mime)
    || !Number.isSafeInteger(width) || width < 1 || !Number.isSafeInteger(height) || height < 1) return false;
  const source = URL.parse(url);
  return !!source && source.origin === endpoint.origin && !source.username && !source.password
    && source.pathname.includes('/wp-content/uploads/') && !source.search && !source.hash;
}

function isEntry(value: unknown): value is Entry {
  if (!value || typeof value !== 'object') return false;
  const { title, summary, sections } = value as Entry;
  return typeof title === 'string' && !!title.trim()
    && typeof summary === 'string' && !!summary.trim()
    && Array.isArray(sections)
    && sections.every(section => Array.isArray(section) && section.length >= 2
      && section.every(part => typeof part === 'string' && !!part.trim()));
}

async function loadContent(): Promise<Record<string, Entry>> {
  const cmsUrl = process.env.GSS_CMS_URL;
  if (!cmsUrl) {
    if (process.env.GSS_REQUIRE_CMS === '1') throw new Error('Production builds require GSS_CMS_URL.');
    return seed;
  }

  const endpoint = new URL(cmsUrl);
  const preview = process.env.GSS_CMS_PREVIEW === '1';
  const localPreview = preview && process.env.GSS_REQUIRE_CMS !== '1' && !process.env.GSS_SITE_URL
    && endpoint.hostname === '127.0.0.1' && endpoint.protocol === 'http:';
  const route = endpoint.searchParams.get('rest_route') ?? endpoint.pathname;
  if ((endpoint.protocol !== 'https:' && !localPreview) || endpoint.username || endpoint.password) {
    throw new Error('GSS_CMS_URL must use HTTPS without embedded credentials.');
  }
  if ((preview && (process.env.GSS_REQUIRE_CMS === '1' || process.env.GSS_SITE_URL))
    || !route.endsWith(preview ? '/gss/v1/preview' : '/gss/v1/content')) {
    throw new Error('Use separate CMS endpoints for preview and production builds.');
  }

  const user = process.env.GSS_CMS_USER;
  const password = process.env.GSS_CMS_APP_PASSWORD;
  if (!user || !password || user.includes(':')) {
    throw new Error('CMS builds require GSS_CMS_USER and GSS_CMS_APP_PASSWORD.');
  }
  const response = await fetch(endpoint, {
    headers: contentHeaders(),
    redirect: 'error',
    signal: AbortSignal.timeout(15_000),
  });
  if (!response.ok) throw new Error(`WordPress content request failed (HTTP ${response.status}).`);
  const entries: unknown = await response.json();
  if (!entries || typeof entries !== 'object') throw new Error('Invalid WordPress content response.');
  const validated: Record<string, Entry> = Object.create(null);
  function validateEntryDetails(key: string, entry: Entry) {
    if (entry.copy !== undefined && (!entry.copy || typeof entry.copy !== 'object' || Array.isArray(entry.copy)
      || Object.values(entry.copy).some(value => typeof value !== 'string'))) throw new Error('Invalid page text.');
    if (entry.gallery !== undefined && (!Array.isArray(entry.gallery) || entry.gallery.length > 20
      || entry.gallery.some(image => !isCmsImage(image, endpoint)))) {
      throw new Error(`Invalid gallery for ${key}.`);
    }
    if (entry.locations !== undefined && (!Array.isArray(entry.locations) || entry.locations.some(point =>
      !point || typeof point.label !== 'string' || !point.label.trim() || !Number.isFinite(point.latitude)
      || Math.abs(point.latitude) > 90 || !Number.isFinite(point.longitude) || Math.abs(point.longitude) > 180))) {
      throw new Error(`Invalid map coordinates for ${key}.`);
    }
    if (entry.certifications !== undefined && (!Array.isArray(entry.certifications) || entry.certifications.some(item =>
      !item || (item.image !== undefined && !isCmsImage(item.image, endpoint)) || typeof item.title !== 'string' || !item.title.trim() || typeof item.description !== 'string' || !item.description.trim()))) {
      throw new Error('Invalid ESG certifications.');
    }
    if (entry.images !== undefined && (!entry.images || typeof entry.images !== 'object'
      || Array.isArray(entry.images) || Object.entries(entry.images).some(([slot, image]) =>
        !imageSlots.includes(slot as ImageSlot) || !isCmsImage(image, endpoint)))) {
      throw new Error(`WordPress entry "${key}" has invalid image metadata.`);
    }
    if (entry.figures !== undefined && (!Array.isArray(entry.figures) || entry.figures.length > 12
      || entry.figures.some(figure => !figure || !Number.isFinite(figure.value)
        || figure.value < 0 || figure.value >= 1e12
        || typeof figure.unit !== 'string' || typeof figure.qualifier !== 'string'
        || typeof figure.animate !== 'boolean'))) {
      throw new Error(`WordPress project "${key}" has invalid figures.`);
    }
    if (entry.supportingCaption !== undefined && typeof entry.supportingCaption !== 'string') {
      throw new Error(`WordPress project "${key}" has an invalid photo caption.`);
    }
    if (entry.richSections !== undefined && (!Array.isArray(entry.richSections) || entry.richSections.length !== entry.sections.length
      || entry.richSections.some((section, index) => !Array.isArray(section) || section.length !== entry.sections[index].length
        || section.some(part => typeof part !== 'string')))) {
      throw new Error(`WordPress project "${key}" has invalid rich text.`);
    }
  }
  for (const key of entryKeys) {
    const entry: unknown = Object.hasOwn(entries, key) && (entries as Record<string, unknown>)[key];
    if (!isEntry(entry) || (seed[key].sections.length > 0 && !entry.sections.length && !projects.some(project => project.key === key))) {
      throw new Error(`WordPress entry "${key}" is missing or incomplete.`);
    }
    if (key === 'careers' && (!Array.isArray(entry.jobs) || entry.jobs.some(job =>
      !job || typeof job.open !== 'boolean' || ![job.id, job.title, job.location, job.description].every(value =>
        typeof value === 'string' && value.trim())))) {
      throw new Error('WordPress Careers needs a valid job list.');
    }
    validateEntryDetails(key, entry);
    validated[key] = { ...entry, project: undefined };
  }
  for (const [key, entry] of Object.entries(entries as Record<string, Entry>)) {
    if (Object.hasOwn(seed, key) || !entry?.project) continue;
    const { project } = entry;
    if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(key) || !isEntry(entry)
      || typeof project.location !== 'string' || !project.location.trim()
      || typeof project.scope !== 'string' || !project.scope.trim() || !projectCategories.includes(project.category)) {
      throw new Error(`WordPress project "${key}" has invalid project details.`);
    }
    validateEntryDetails(key, entry);
    validated[key] = entry;
  }
  return validated;
}

let content: ReturnType<typeof loadContent> | undefined;
export const getContent = () => import.meta.env.DEV ? loadContent() : (content ??= loadContent());

export function contentHeaders() {
  return {
    Authorization: `Basic ${Buffer.from(`${process.env.GSS_CMS_USER}:${process.env.GSS_CMS_APP_PASSWORD}`).toString('base64')}`,
  };
}
