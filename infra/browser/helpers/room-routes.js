// @ts-check
const { loadUrlsConfig, siteBase } = require('../tests/helpers/site-urls');

/**
 * Route inventory from ROLLOUT §1a (atmosphere) and the §4 route lines,
 * merged with infra/config/urls.local.json paths and sample ids.
 * Scene pages match hw_room_is_scene_request(): home, auth, library, weekly prompt.
 */

/** @type {Array<{id: string, rollout: string, path: string, atmosphere: string, tier: string, hubWide?: boolean, retired?: boolean}>} */
const ROLLOUT_ROUTES = [
  { id: 'home', rollout: 'R3', path: '/', atmosphere: 'scene', tier: 'T1', hubWide: true },
  { id: 'login', rollout: 'R4', path: '/login/', atmosphere: 'scene', tier: 'T2' },
  { id: 'register', rollout: 'R4', path: '/register/', atmosphere: 'scene', tier: 'T2' },
  { id: 'lostpassword', rollout: 'R4', path: '/login/?action=lostpassword', atmosphere: 'scene', tier: 'T2' },
  { id: 'not-found', rollout: 'R5', path: '/hw-room-missing/', atmosphere: 'tint-only', tier: 'T3' },
  { id: 'explore', rollout: 'R6', path: '/explore/', atmosphere: 'tint-only', tier: 'T1', hubWide: true },
  { id: 'collections', rollout: 'R7', path: '/collections/', atmosphere: 'tint-only', tier: 'T2' },
  { id: 'collection-archive', rollout: 'R8', path: '', atmosphere: 'tint-only', tier: 'T3' },
  { id: 'library', rollout: 'R9', path: '/library/', atmosphere: 'scene', tier: 'T1' },
  { id: 'rankings', rollout: 'R10', path: '', atmosphere: 'none', tier: 'T3', retired: true },
  { id: 'weekly-prompt', rollout: 'R11', path: '/writing-arena/', atmosphere: 'scene', tier: 'T2' },
  { id: 'communities', rollout: 'R12', path: '/communities/', atmosphere: 'tint-only', tier: 'T2' },
  { id: 'feed', rollout: 'R13', path: '/social/', atmosphere: 'none', tier: 'T2' },
  { id: 'messages', rollout: 'R14', path: '/messages/', atmosphere: 'none', tier: 'T2' },
  { id: 'notifications', rollout: 'R15', path: '/notifications/', atmosphere: 'none', tier: 'T3' },
  { id: 'profile', rollout: 'R16', path: '/profile/', atmosphere: 'tint-only', tier: 'T1' },
  { id: 'jobs', rollout: 'R17', path: '/job-board/', atmosphere: 'none', tier: 'T2' },
  { id: 'shop', rollout: 'R18', path: '/cosmetics/', atmosphere: 'tint-only', tier: 'T2' },
  { id: 'wallet', rollout: 'R19', path: '/wallet/', atmosphere: 'none', tier: 'T3' },
  { id: 'premium', rollout: 'R20', path: '/premium/', atmosphere: 'tint-only', tier: 'T3' },
  { id: 'studio', rollout: 'R21', path: '/studio/', atmosphere: 'none', tier: 'T2' },
  { id: 'settings', rollout: 'R30', path: '/settings/', atmosphere: 'none', tier: 'T2' },
  { id: 'guidebook', rollout: 'R31', path: '/guidebook/', atmosphere: 'none', tier: 'T3' },
  { id: 'help', rollout: 'R31', path: '/help/', atmosphere: 'none', tier: 'T3' },
  { id: 'suggestions', rollout: 'R32', path: '/suggestions/', atmosphere: 'none', tier: 'T3' },
  { id: 'migrate', rollout: 'R33', path: '/guidebook/topic/importing-a-story/', atmosphere: 'tint-only', tier: 'T3' },
  { id: 'originality', rollout: 'R33', path: '/originality/', atmosphere: 'tint-only', tier: 'T3' },
  { id: 'privacy', rollout: 'R34', path: '/privacy/', atmosphere: 'none', tier: 'T3' },
  { id: 'terms', rollout: 'R34', path: '/terms/', atmosphere: 'none', tier: 'T3' },
];

/**
 * @param {string} name
 * @param {unknown} fallback
 */
function positiveId(name, fallback) {
  const raw = process.env[name];
  const value = raw != null && raw !== '' ? Number(raw) : Number(fallback || 0);
  return Number.isFinite(value) && value > 0 ? value : 0;
}

/**
 * @param {Record<string, unknown>} [cfg]
 */
function routeInventory(cfg) {
  const source = cfg || loadUrlsConfig();
  /** @type {Map<string, {id: string, rollout: string, path: string, atmosphere: string, tier: string, hubWide?: boolean, retired?: boolean, source?: string}>} */
  const byId = new Map(ROLLOUT_ROUTES.map((route) => [route.id, { ...route }]));
  const paths = /** @type {Record<string, string>} */ (source.paths || {});
  for (const [key, value] of Object.entries(paths)) {
    if (typeof value !== 'string' || value === '') continue;
    const existing = byId.get(key);
    if (existing) {
      existing.path = value;
      continue;
    }
    byId.set(key, {
      id: key,
      rollout: '',
      path: value,
      atmosphere: 'none',
      tier: 'T3',
      source: 'urls.local',
    });
  }
  const story = positiveId('HW_ROOM_STORY_ID', source.sample_story_id);
  if (story > 0) {
    byId.set('story', {
      id: 'story',
      rollout: 'R1',
      path: `/?p=${story}`,
      atmosphere: 'none',
      tier: 'T1',
    });
  }
  const chapter = positiveId('HW_ROOM_CHAPTER_ID', source.sample_chapter_id);
  if (chapter > 0) {
    byId.set('chapter', {
      id: 'chapter',
      rollout: 'R2',
      path: `/?p=${chapter}`,
      atmosphere: 'none',
      tier: 'T1',
    });
  }
  return [...byId.values()];
}

/**
 * @param {Array<{id: string}>} inventory
 * @param {string} id
 */
function byId(inventory, id) {
  return inventory.find((route) => route.id === id) || null;
}

/**
 * @param {Array<{retired?: boolean, path: string}>} inventory
 */
function runnable(inventory) {
  return inventory.filter((route) => !route.retired && route.path);
}

/**
 * Absolute URL under the WordPress base. A leading slash stays inside the install.
 * @param {Record<string, unknown>} cfg
 * @param {string} routePath
 */
function absoluteUrl(cfg, routePath) {
  const base = siteBase(cfg).replace(/\/$/, '');
  const parsed = new URL(routePath, 'http://room.local');
  return `${base}${parsed.pathname}${parsed.search}`;
}

module.exports = {
  ROLLOUT_ROUTES,
  loadUrlsConfig,
  routeInventory,
  byId,
  runnable,
  absoluteUrl,
};
