import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { WpExploreBootstrap } from "../../islands/explore/bootstrap";
import {
  defaultExploreSortDir,
  deleteExploreRecipe,
  fetchExploreCount,
  fetchExploreFilters,
  fetchExploreRecipes,
  fetchExploreStories,
  isExploreCatalogSort,
  peekExploreStoriesCache,
  placeTagSlugsInCategories,
  readExploreQueryFromUrl,
  readExploreUrlTagSlugs,
  saveExploreRecipe,
  syncExploreQueryToUrl,
} from "../../islands/explore/fetchExplore";
import {
  DEFAULT_EXPLORE_QUERY,
  type ExploreCountPreview,
  type ExploreFiltersSchema,
  type ExploreQueryState,
  type ExploreSavedRecipe,
  type ExploreStoriesPayload,
  type ExploreSuggestTag,
} from "../../types/explore";
import { AI_DISCLOSURE_TAG_KEY, getAiDisclosureFilter, termName } from "./exploreLabels";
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
  const tagCount = Object.entries(query.tags).reduce(
    (sum, [cat, list]) => (cat === AI_DISCLOSURE_TAG_KEY ? sum : sum + countNonDefault(list)),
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
  if (getAiDisclosureFilter(query) !== "all") n += 1;
  n += query.hideLibrary?.length ?? 0;
  if (!query.lengths.length && ((query.lengthMin ?? 0) > 0 || (query.lengthMax ?? 0) > 0)) n += 1;
  return n;
}

function buildExploreDocumentTitle(query: ExploreQueryState, schema: ExploreFiltersSchema | null): string {
  const parts: string[] = [];
  if (query.search.trim()) {
    parts.push(`Search: “${query.search.trim()}”`);
  }
  if (query.genres.length) {
    const names = query.genres.slice(0, 2).map((slug) => termName(schema?.genre_terms, slug));
    parts.push(names.join(" & "));
  }
  const tagSlugs = Object.entries(query.tags).flatMap(([cat, list]) =>
    list.map((slug) => termName(schema?.tag_categories?.[cat], slug)),
  );
  if (tagSlugs.length && parts.length < 2) {
    parts.push(tagSlugs.slice(0, 2).join(", "));
  }
  const sortLabel = schema?.sort_labels?.[query.sortBy];
  if (sortLabel && query.sortBy !== "momentum") {
    parts.push(sortLabel);
  }
  if (!parts.length) return "Explore Web Serials | Hearthwrite";
  return `${parts.join(" · ")} — Explore | Hearthwrite`;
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
  const [recipes, setRecipes] = useState<ExploreSavedRecipe[]>([]);
  const [recipeLimit, setRecipeLimit] = useState(boot.isPremium ? 50 : 3);
  const [recipeIsPremium, setRecipeIsPremium] = useState(Boolean(boot.isPremium));
  const [recipeUpgradeUrl, setRecipeUpgradeUrl] = useState(boot.premiumUrl || "/premium/");
  const [recipeNotice, setRecipeNotice] = useState("");
  const seedKeyRef = useRef("");
  /** Apply / chip filter changes push; lane/sort/page replace. */
  const urlHistoryRef = useRef<"push" | "replace">("replace");
  /** Skip rewriting the URL when restoring from popstate. */
  const skipUrlSyncRef = useRef(false);

  useEffect(() => {
    if (fixture) return undefined;
    const controller = new AbortController();
    let cancelled = false;
    void fetchExploreFilters(boot.restFilters, boot.restNonce, controller.signal)
      .then((loadedSchema) => {
        if (cancelled) return;
        setSchema(loadedSchema);
        /* Deep-link ?tag=slug from homepage heatmap / popular tags once schema is known. */
        const urlTags = readExploreUrlTagSlugs();
        if (!urlTags.length) return;
        const placed = placeTagSlugsInCategories(urlTags, loadedSchema);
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
      })
      .catch((err) => {
        if (cancelled || (err instanceof DOMException && err.name === "AbortError")) return;
        console.error(err);
      });
    return () => {
      cancelled = true;
      controller.abort();
    };
  }, [boot.restFilters, boot.restNonce, fixture]);

  /* Sync document.title dynamically on client filter changes. */
  useEffect(() => {
    if (fixture || typeof document === "undefined") return;
    document.title = buildExploreDocumentTitle(query, schema);
  }, [fixture, query, schema]);

  /* Load Saved Filter Recipes for logged-in readers. */
  useEffect(() => {
    if (fixture || !boot.loggedIn || !boot.restRecipes) return undefined;
    const controller = new AbortController();
    let cancelled = false;
    void fetchExploreRecipes(boot.restRecipes, boot.restNonce, controller.signal)
      .then((res) => {
        if (cancelled) return;
        setRecipes(res.recipes);
        setRecipeLimit(res.limit);
        setRecipeIsPremium(res.is_premium);
        if (res.upgrade_url) setRecipeUpgradeUrl(res.upgrade_url);
      })
      .catch(() => {});
    return () => {
      cancelled = true;
      controller.abort();
    };
  }, [boot.loggedIn, boot.restNonce, boot.restRecipes, fixture]);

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

  const pendingUrlTags = !fixture && !schema && readExploreUrlTagSlugs().length > 0;
  const fetchKey = fixture || pendingUrlTags ? null : JSON.stringify(query);
  const [prevFetchKey, setPrevFetchKey] = useState<string | null>(fetchKey);
  if (fetchKey !== prevFetchKey) {
    setPrevFetchKey(fetchKey);
    if (fetchKey !== null) {
      setLoading(true);
      setError("");
    }
  }

  useEffect(() => {
    if (fetchKey === null) return undefined;
    const mode = urlHistoryRef.current;
    urlHistoryRef.current = "replace";
    if (skipUrlSyncRef.current) {
      skipUrlSyncRef.current = false;
    } else {
      syncExploreQueryToUrl(query, mode);
    }

    const cached = peekExploreStoriesCache(boot.restStories, query);
    const controller = new AbortController();
    let cancelled = false;

    if (cached) {
      void Promise.resolve(cached.data).then((d) => {
        if (cancelled) return;
        setPayload(d);
        setError("");
        setLoading(false);
      });
      if (!cached.stale) {
        return () => {
          cancelled = true;
          controller.abort();
        };
      }
    }

    void fetchExploreStories(boot.restStories, query, boot.restNonce, {
      signal: controller.signal,
      forceRefresh: !!cached?.stale,
    })
      .then((data) => {
        if (!cancelled) {
          setPayload(data);
          setError("");
        }
      })
      .catch((err) => {
        if (cancelled || (err instanceof DOMException && err.name === "AbortError")) return;
        if (!cached) {
          setError("Could not load stories.");
          console.error(err);
        }
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
      controller.abort();
    };
  }, [boot.restNonce, boot.restStories, fetchKey, query]);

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
    if (!filtersOpen || fixture) return undefined;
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

  const onSaveRecipe = useCallback(
    async (name: string) => {
      if (!boot.restRecipes) return;
      setRecipeNotice("");
      const res = await saveExploreRecipe(boot.restRecipes, name, draft, boot.restNonce);
      if (res.ok && res.recipes) {
        setRecipes(res.recipes);
        if (res.limit) setRecipeLimit(res.limit);
      } else if (res.message) {
        setRecipeNotice(res.message);
      }
    },
    [boot.restNonce, boot.restRecipes, draft],
  );

  const onApplyRecipe = useCallback(
    (recipe: ExploreSavedRecipe) => {
      const defaultSort = boot.defaultSort || DEFAULT_EXPLORE_QUERY.sortBy;
      const merged: ExploreQueryState = {
        ...DEFAULT_EXPLORE_QUERY,
        sortBy: defaultSort,
        lane: defaultSort,
        perPage: query.perPage,
        ...recipe.query,
        page: 1,
      };
      applyQuery(merged, "push");
      setFiltersOpen(false);
    },
    [applyQuery, boot.defaultSort, query.perPage],
  );

  const onDeleteRecipe = useCallback(
    (id: string) => {
      if (!boot.restRecipes) return;
      void deleteExploreRecipe(boot.restRecipes, id, boot.restNonce).then((res) => {
        if (res.ok && res.recipes) setRecipes(res.recipes);
      });
    },
    [boot.restNonce, boot.restRecipes],
  );

  const onPickSuggestionTag = useCallback(
    (tag: ExploreSuggestTag) => {
      if (tag.kind === "genre") {
        const genres = query.genres.includes(tag.slug) ? query.genres : [...query.genres, tag.slug];
        applyQuery({ ...query, search: "", genres, page: 1 }, "push");
        return;
      }
      const cat = tag.category || "trope";
      const existing = query.tags[cat] ?? [];
      const nextCat = existing.includes(tag.slug) ? existing : [...existing, tag.slug];
      applyQuery(
        { ...query, search: "", tags: { ...query.tags, [cat]: nextCat }, page: 1 },
        "push",
      );
    },
    [applyQuery, query],
  );

  const onPickSuggestionAuthor = useCallback(
    (authorName: string) => {
      applyQuery({ ...query, search: authorName, page: 1 }, "push");
    },
    [applyQuery, query],
  );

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
        onPickSuggestionTag={onPickSuggestionTag}
        onPickSuggestionAuthor={onPickSuggestionAuthor}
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
          matchCount: fixture ? (fixture.payload.pagination?.total ?? 0) : matchCount,
          matchPending: fixture ? false : matchPending,
          matchFailed: fixture ? false : matchFailed,
          preview: fixture ? previewFromPayload(fixture.payload) : matchPreview,
          onClose: closeFilters,
          onChange: setDraft,
          onApply: () => {
            applyQuery({ ...draft, page: 1 }, "push");
            setFiltersOpen(false);
          },
          onReset: resetDraftFilters,
          loggedIn: Boolean(boot.loggedIn),
          recipes,
          recipeLimit,
          recipeIsPremium,
          recipeUpgradeUrl,
          recipeNotice,
          onSaveRecipe,
          onApplyRecipe,
          onDeleteRecipe,
        }}
      />
    </div>
  );
}
