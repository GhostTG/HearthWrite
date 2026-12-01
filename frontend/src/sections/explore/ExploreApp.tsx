import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { WpExploreBootstrap } from "../../islands/explore/bootstrap";
import {
  defaultExploreSortDir,
  fetchExploreCount,
  fetchExploreFilters,
  fetchExploreStories,
  isExploreCatalogSort,
  placeTagSlugsInCategories,
  readExploreQueryFromUrl,
  readExploreUrlTagSlugs,
  syncExploreQueryToUrl,
} from "../../islands/explore/fetchExplore";
import {
  DEFAULT_EXPLORE_QUERY,
  type ExploreCountPreview,
  type ExploreFiltersSchema,
  type ExploreQueryState,
  type ExploreStoriesPayload,
} from "../../types/explore";
import { roomUiEnabled } from "../../lib/roomUi";
import { ExploreRoom } from "./room/ExploreRoom";
import { ExploreShelf } from "./shelf/ExploreShelf";
import { exploreFitRow, explorePerPageForCols } from "./shelf/exploreGrid";
import "./explore-app.css";

/** Prefer a whole-row page size for the current content width before the first fetch. */
function fittedExplorePerPage(): number {
  if (typeof window === "undefined") return DEFAULT_EXPLORE_QUERY.perPage;
  const inner = Math.min(Math.max(0, window.innerWidth - 96), 2464);
  return explorePerPageForCols(exploreFitRow(inner).cols);
}

export type ExploreFixture = {
  schema: ExploreFiltersSchema;
  payload: ExploreStoriesPayload;
};

type ExploreAppProps = {
  boot: WpExploreBootstrap;
  /** Storybook / local preview. Skips network fetches. */
  fixture?: ExploreFixture;
  initialPreviewId?: number;
  initialMenuId?: number;
  /** Render the phone composition even when the viewport is wider (Storybook frame). */
  forcePhone?: boolean;
};

/** Default / empty filter tokens must never count toward the Filters badge. */
function isDefaultFilterToken(value: string): boolean {
  const v = value.trim().toLowerCase();
  return !v || v === "any" || v === "all" || v === "none";
}

function countNonDefault(list: string[] | undefined): number {
  return (list ?? []).filter((slug) => !isDefaultFilterToken(slug)).length;
}

function countActiveFilters(query: ExploreQueryState): number {
  let n = 0;
  const genreCount = countNonDefault(query.genres);
  n += genreCount;
  n += countNonDefault(query.excludedGenres);
  n += countNonDefault(query.status);
  n += countNonDefault(query.storyCategories);
  n += query.lengths.length;
  if (query.ratingMin > 0) n += 1;
  if (query.updatesMin > 0) n += 1;
  if (query.shortStory) n += 1;
  const tagCount = Object.values(query.tags).reduce(
    (sum, list) => sum + countNonDefault(list),
    0,
  );
  n += tagCount;
  n += Object.values(query.excludedTags).reduce(
    (sum, list) => sum + countNonDefault(list),
    0,
  );
  if (query.genreMatchMode === "all" && genreCount > 1) n += 1;
  if (query.tagMatchMode === "all" && tagCount > 0) n += 1;
  n += countNonDefault(query.contentRatings);
  n += countNonDefault(query.languages);
  if (query.updatedWithin) n += 1;
  if (!query.lengths.length && ((query.lengthMin ?? 0) > 0 || (query.lengthMax ?? 0) > 0)) n += 1;
  return n;
}

function previewFromPayload(payload: ExploreStoriesPayload | null): ExploreCountPreview[] {
  if (!payload?.items?.length) return [];
  return payload.items
    .filter((item) => item.id > 0 && !item.card?.is_dummy)
    .slice(0, 12)
    .map((item) => ({
      id: item.id,
      title: item.card?.title || item.title || "",
      cover: item.card?.cover || "",
      cloth: (item.card as { cloth?: [string, string] } | undefined)?.cloth,
    }));
}

export function ExploreApp({
  boot,
  fixture,
  forcePhone = false,
}: ExploreAppProps) {
  const initial = useMemo(
    () => {
      const defaultSort = boot.defaultSort || DEFAULT_EXPLORE_QUERY.sortBy;
      const fromUrl = readExploreQueryFromUrl(defaultSort);
      // When the URL omits per_page, start on a whole-row size for this viewport so the
      // shelf ResizeObserver does not cancel the first fetch (was flashing "0 stories").
      const perPage =
        fromUrl.perPage != null && fromUrl.perPage > 0 ? fromUrl.perPage : fittedExplorePerPage();
      return {
        ...DEFAULT_EXPLORE_QUERY,
        sortBy: defaultSort,
        lane: defaultSort,
        ...fromUrl,
        perPage,
      };
    },
    [boot.defaultSort],
  );

  const [query, setQuery] = useState<ExploreQueryState>(initial);
  const [draft, setDraft] = useState<ExploreQueryState>(initial);
  const [searchValue, setSearchValue] = useState(initial.search);
  const [schema, setSchema] = useState<ExploreFiltersSchema | null>(fixture?.schema ?? null);
  const [payload, setPayload] = useState<ExploreStoriesPayload | null>(fixture?.payload ?? null);
  const [loading, setLoading] = useState(!fixture);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [error, setError] = useState("");
  const [matchCount, setMatchCount] = useState<number | null>(null);
  const [matchPending, setMatchPending] = useState(false);
  const [matchFailed, setMatchFailed] = useState(false);
  const [matchPreview, setMatchPreview] = useState<ExploreCountPreview[]>([]);
  const seedKeyRef = useRef("");
  /** Apply / chip filter changes push; lane/sort/page replace. */
  const urlHistoryRef = useRef<"push" | "replace">("replace");
  /** Skip rewriting the URL when restoring from popstate. */
  const skipUrlSyncRef = useRef(false);

  useEffect(() => {
    if (fixture) return undefined;
    void fetchExploreFilters(boot.restFilters, boot.restNonce)
      .then(setSchema)
      .catch((err) => console.error(err));
    return undefined;
  }, [boot.restFilters, boot.restNonce, fixture]);

  /* Deep-link ?tag=slug from homepage heatmap / popular tags once schema is known. */
  useEffect(() => {
    if (!schema) return;
    const urlTags = readExploreUrlTagSlugs();
    if (!urlTags.length) return;
    const placed = placeTagSlugsInCategories(urlTags, schema);
    const apply = (q: ExploreQueryState): ExploreQueryState => {
      const existing = Object.values(q.tags).flat();
      if (urlTags.every((slug) => existing.includes(slug))) return q;
      const nextTags = { ...q.tags };
      for (const [cat, slugs] of Object.entries(placed)) {
        const merged = new Set([...(nextTags[cat] ?? []), ...slugs]);
        nextTags[cat] = [...merged];
      }
      return { ...q, tags: nextTags, page: 1 };
    };
    urlHistoryRef.current = "replace";
    setQuery(apply);
    setDraft(apply);
  }, [schema]);

  /* Back/forward: restore applied query from the URL (brief §4.5 / §10.7). */
  useEffect(() => {
    if (fixture) return undefined;
    const onPopState = () => {
      const defaultSort = boot.defaultSort || DEFAULT_EXPLORE_QUERY.sortBy;
      const fromUrl = readExploreQueryFromUrl(defaultSort);
      let next: ExploreQueryState = {
        ...DEFAULT_EXPLORE_QUERY,
        sortBy: defaultSort,
        lane: defaultSort,
        ...fromUrl,
      };
      if (schema) {
        const urlTags = readExploreUrlTagSlugs();
        if (urlTags.length) {
          const placed = placeTagSlugsInCategories(urlTags, schema);
          const nextTags = { ...next.tags };
          for (const [cat, slugs] of Object.entries(placed)) {
            nextTags[cat] = [...new Set([...(nextTags[cat] ?? []), ...slugs])];
          }
          next = { ...next, tags: nextTags };
        }
      }
      skipUrlSyncRef.current = true;
      urlHistoryRef.current = "replace";
      setQuery(next);
      setDraft(next);
      setSearchValue(next.search);
      setFiltersOpen(false);
    };
    window.addEventListener("popstate", onPopState);
    return () => window.removeEventListener("popstate", onPopState);
  }, [boot.defaultSort, fixture, schema]);

  useEffect(() => {
    const pendingUrlTags = readExploreUrlTagSlugs();
    if (pendingUrlTags.length && !schema) return;

    if (fixture) return undefined;
    let cancelled = false;
    setLoading(true);
    setError("");
    const mode = urlHistoryRef.current;
    urlHistoryRef.current = "replace";
    if (skipUrlSyncRef.current) {
      skipUrlSyncRef.current = false;
    } else {
      syncExploreQueryToUrl(query, mode);
    }
    void fetchExploreStories(boot.restStories, query, boot.restNonce)
      .then((data) => {
        if (!cancelled) setPayload(data);
      })
      .catch((err) => {
        if (!cancelled) {
          setError("Could not load stories.");
          console.error(err);
        }
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [boot.restNonce, boot.restStories, fixture, query, schema]);

  const applyQuery = useCallback((next: ExploreQueryState, history: "push" | "replace" = "push") => {
    const normalized = { ...next, page: next.page > 0 ? next.page : 1 };
    urlHistoryRef.current = history;
    setQuery(normalized);
    setDraft(normalized);
    setSearchValue(normalized.search);
  }, []);

  const resetFilters = useCallback(() => {
    const defaultSort = boot.defaultSort || DEFAULT_EXPLORE_QUERY.sortBy;
    const next = {
      ...DEFAULT_EXPLORE_QUERY,
      sortBy: defaultSort,
      lane: defaultSort,
      search: "",
    };
    applyQuery(next);
    setFiltersOpen(false);
  }, [applyQuery, boot.defaultSort]);

  /** Panel "Reset all": draft only, keep search (brief §3.2). */
  const resetDraftFilters = useCallback(() => {
    setDraft({
      ...DEFAULT_EXPLORE_QUERY,
      sortBy: query.sortBy,
      lane: query.lane,
      sortDir: query.sortDir,
      perPage: query.perPage,
      search: draft.search,
    });
  }, [draft.search, query.lane, query.perPage, query.sortBy, query.sortDir]);

  const openFilters = useCallback(() => {
    const seeded = { ...query, search: searchValue };
    setDraft(seeded);
    setMatchFailed(false);
    setMatchPending(false);
    const total = payload?.flags?.catalog_total ?? payload?.pagination?.total ?? null;
    setMatchCount(total);
    setMatchPreview(previewFromPayload(payload));
    seedKeyRef.current = JSON.stringify(seeded);
    setFiltersOpen(true);
  }, [payload, query, searchValue]);

  const closeFilters = useCallback(() => {
    setFiltersOpen(false);
    setDraft({ ...query, search: searchValue });
    setMatchFailed(false);
  }, [query, searchValue]);

  /* Debounced count_only while the panel is open. First open is seeded — skip until draft changes. */
  useEffect(() => {
    if (!filtersOpen) return undefined;
    if (fixture) {
      setMatchCount(fixture.payload.pagination?.total ?? 0);
      setMatchPreview(previewFromPayload(fixture.payload));
      setMatchPending(false);
      setMatchFailed(false);
      return undefined;
    }
    const draftKey = JSON.stringify(draft);
    if (draftKey === seedKeyRef.current) return undefined;

    let cancelled = false;
    const controller = new AbortController();
    const handle = window.setTimeout(() => {
      setMatchPending(true);
      setMatchFailed(false);
      void fetchExploreCount(boot.restStories, draft, boot.restNonce, controller.signal)
        .then((data) => {
          if (cancelled) return;
          setMatchCount(data.total);
          setMatchPreview(data.preview ?? []);
        })
        .catch((err) => {
          if (cancelled || (err instanceof DOMException && err.name === "AbortError")) return;
          setMatchFailed(true);
          setMatchCount(null);
          setMatchPreview([]);
        })
        .finally(() => {
          if (!cancelled) setMatchPending(false);
        });
    }, 250);

    return () => {
      cancelled = true;
      controller.abort();
      window.clearTimeout(handle);
    };
  }, [boot.restNonce, boot.restStories, draft, filtersOpen, fixture]);

  const onLaneChange = (lane: string) => {
    const catalogOn = isExploreCatalogSort(query.sortBy);
    applyQuery(
      {
        ...query,
        lane,
        page: 1,
        /* Keep catalog Sort by when set; otherwise order by the new list. */
        sortBy: catalogOn ? query.sortBy : lane,
        sortDir: catalogOn ? query.sortDir : "desc",
      },
      "replace",
    );
  };
  const onCatalogSortChange = (sort: string) => {
    if (!sort) {
      applyQuery({ ...query, sortBy: query.lane || query.sortBy, sortDir: "desc", page: 1 }, "replace");
      return;
    }
    /* Catalog sort keeps the active ranking list selected. */
    applyQuery({ ...query, sortBy: sort, sortDir: defaultExploreSortDir(sort), page: 1 }, "replace");
  };

  /* Room flag on keeps the room stacks. The shelf wall is the default Explore page. */
  if (roomUiEnabled() && !forcePhone) {
    return (
      <div className="hw-explore-app hw-explore-app--room" data-hw-explore="react">
        <ExploreRoom
          boot={boot}
          query={query}
          draft={draft}
          schema={schema}
          payload={payload}
          loading={loading}
          error={error}
          searchValue={searchValue}
          filterCount={countActiveFilters(query)}
          filtersOpen={filtersOpen}
          countFilters={countActiveFilters}
          onSearchChange={setSearchValue}
          onSearchSubmit={() => applyQuery({ ...query, search: searchValue, page: 1 }, "push")}
          applyQuery={applyQuery}
          onLaneChange={onLaneChange}
          onCatalogSortChange={onCatalogSortChange}
          onPageChange={(page) => {
            applyQuery({ ...query, page }, "replace");
            document.querySelector(".hw-exr__crown")?.scrollIntoView({ behavior: "smooth", block: "start" });
          }}
          onOpenFilters={() => {
            setDraft({ ...query, search: searchValue });
            setFiltersOpen(true);
          }}
          onCloseFilters={() => setFiltersOpen(false)}
          onDraftChange={setDraft}
          onApplyDraft={() => {
            applyQuery({ ...draft, page: 1 }, "push");
            setFiltersOpen(false);
          }}
          onReset={resetFilters}
        />
      </div>
    );
  }

  const tokenQuery = filtersOpen ? draft : query;
  const badgeCount = countActiveFilters(tokenQuery);

  return (
    <div className="hw-explore-app" data-hw-explore="react">
      <ExploreShelf
        boot={boot}
        query={query}
        tokenQuery={tokenQuery}
        schema={schema}
        payload={payload}
        loading={loading}
        error={error}
        searchValue={searchValue}
        filterCount={badgeCount}
        filtersOpen={filtersOpen}
        forcePhone={forcePhone}
        onSearchChange={setSearchValue}
        onSearchSubmit={() => applyQuery({ ...query, search: searchValue, page: 1 }, "push")}
        onLaneChange={onLaneChange}
        onCatalogSortChange={onCatalogSortChange}
        onSortDirChange={(sortDir) => applyQuery({ ...query, sortDir, page: 1 }, "replace")}
        onPerPageChange={(perPage) => applyQuery({ ...query, perPage, page: 1 }, "replace")}
        onPageChange={(page) => {
          applyQuery({ ...query, page }, "replace");
          window.scrollTo({ top: 0, behavior: "smooth" });
        }}
        onOpenFilters={openFilters}
        onCloseFilters={closeFilters}
        onClearAll={resetFilters}
        onRemoveChip={(next) => {
          if (filtersOpen) {
            setDraft({ ...next, page: 1 });
            return;
          }
          applyQuery({ ...next, page: 1 }, "push");
        }}
        filterPanel={{
          draft,
          schema,
          matchCount,
          matchPending,
          matchFailed,
          preview: matchPreview,
          onClose: closeFilters,
          onChange: setDraft,
          onApply: () => {
            applyQuery({ ...draft, page: 1 }, "push");
            setFiltersOpen(false);
          },
          onReset: resetDraftFilters,
        }}
      />
    </div>
  );
}
