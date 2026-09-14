// @ts-check
const fs = require('fs');
const path = require('path');

/**
 * Load infra/config/urls.local.json (or .example).
 * @returns {Record<string, unknown>}
 */
function loadUrlsConfig() {
  const local = path.join(__dirname, '..', '..', '..', 'config', 'urls.local.json');
  const example = path.join(__dirname, '..', '..', '..', 'config', 'urls.local.json.example');
  const file = fs.existsSync(local) ? local : example;
  return JSON.parse(fs.readFileSync(file, 'utf8'));
}

/**
 * Site root without trailing slash, e.g. http://localhost/WordPressWebsite
 * @param {Record<string, unknown>} cfg
 */
function siteBase(cfg) {
  const fromEnv = process.env.HW_BASE_URL;
  const fromCfg = typeof cfg.base_url === 'string' ? cfg.base_url : '';
  return (fromEnv || fromCfg || 'http://localhost/WordPressWebsite').replace(/\/$/, '');
}

/**
 * Absolute URL for a path key in urls config or a raw path segment.
 * Leading slashes in config paths are joined under base_url (not host root).
 * @param {Record<string, unknown>} cfg
 * @param {string} pathKeyOrSegment
 */
function siteUrl(cfg, pathKeyOrSegment) {
  const paths = /** @type {Record<string, string>} */ (cfg.paths || {});
  let segment = paths[pathKeyOrSegment] ?? pathKeyOrSegment;
  if (!segment.startsWith('/')) {
    segment = `/${segment}`;
  }
  return `${siteBase(cfg)}${segment}`;
}

/**
 * REST path under the WordPress install (no leading slash — respects Playwright baseURL).
 * @param {Record<string, unknown>} cfg
 * @param {string} restPath e.g. wp-json/hw/v1/home
 */
function restPath(cfg, restPath) {
  const base = siteBase(cfg);
  let pathname = '';
  try {
    pathname = new URL(base).pathname.replace(/\/$/, '');
  } catch {
    pathname = '';
  }
  const clean = restPath.replace(/^\//, '');
  return pathname ? `${pathname}/${clean}` : clean;
}

module.exports = { loadUrlsConfig, siteBase, siteUrl, restPath };
