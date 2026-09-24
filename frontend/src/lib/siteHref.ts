type BootUrls = {
  homeUrl?: string;
  exploreUrl?: string;
  studioUrl?: string;
  arenaUrl?: string;
  communitiesUrl?: string;
  libraryUrl?: string;
};

export function hwBootUrl(key: keyof BootUrls, fallback: string): string {
  const home = (window as Window & { HearthwriteHome?: BootUrls }).HearthwriteHome;
  const value = home?.[key];
  return typeof value === "string" && value ? value : fallback;
}
