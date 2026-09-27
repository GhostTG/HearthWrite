import { useCallback, useEffect, useMemo, useState } from "react";
import { EmberField } from "../../components/EmberField";
import { usePhone } from "../../phone";
import { Stage } from "../../primitives/Stage";
import type { WpExploreBootstrap } from "../../islands/explore/bootstrap";
import {
  defaultExploreSortDir,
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
  type ExploreFiltersSchema,
  type ExploreItem,
  type ExploreLane,
  type ExploreQueryState,
  type ExploreStoriesPayload,
} from "../../types/explore";
import { ExploreFiltersModal } from "./ExploreFiltersModal";
import { ExplorePhoneShelves, type ExplorePhoneShelf } from "./ExplorePhoneShelves";
import { ExploreResults } from "./ExploreResults";
import { ExploreToolbar } from "./ExploreToolbar";
import {
  exploreLandingWantsList,
  exploreShelfQuery,
  isRealExploreItem,
  phoneShelfLanes,
  resolveExploreLanes,
} from "./exploreLanes";
import { postRegistryAction } from "../../lib/registryAjax";
import "./explore-app.css";

type ExploreAppProps = {
  boot: WpExploreBootstrap;
};

function countActiveFilters(query: ExploreQueryState): number {
  let n = 0;
  n += query.genres.length;
  n += query.excludedGenres.length;
  n += query.status.length;
  n += query.storyCategories.length;
  n += query.lengths.length;
  if (query.ratingMin > 0) n += 1;
  if (query.updatesMin > 0) n += 1;
  if (query.shortStory) n += 1;
  n += Object.values(query.tags).reduce((sum, list) => sum + list.length, 0);
  n += Object.values(query.excludedTags).reduce((sum, list) => sum + list.length, 0);
  if (query.genreMatchMode === "all" && query.genres.length > 1) n += 1;
  if (query.tagMatchMode === "all" && Object.values(query.tags).some((l) => l.length)) n += 1;
  return n;
}

export function ExploreApp({ boot }: ExploreAppProps) {
  const initial = useMemo(
    () => {
      const defaultSort = boot.defaultSort || DEFAULT_EXPLORE_QUERY.sortBy;
      const fromUrl = readExploreQueryFromUrl(defaultSort);
      return {
        ...DEFAULT_EXPLORE_QUERY,
        sortBy: defaultSort,
        lane: defaultSort,
        ...fromUrl,
      };
    },
    [boot.defaultSort],
  );

  const [query, setQuery] = useState<ExploreQueryState>(initial);
  const [draft, setDraft] = useState<ExploreQueryState>(initial);
  const [searchValue, setSearchValue] = useState(initial.search);
  const [schema, setSchema] = useState<ExploreFiltersSchema | null>(null);
  const [payload, setPayload] = useState<ExploreStoriesPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [error, setError] = useState("");
  const [toast, setToast] = useState<{ id: number; message: string; tone: "ok" | "err" } | null>(
    null,
  );
  const phone = usePhone();
  const defaultSort = boot.defaultSort || DEFAULT_EXPLORE_QUERY.sortBy;
  const [listFocus, setListFocus] = useState(() => exploreLandingWantsList(defaultSort));
  const [shelfRows, setShelfRows] = useState<{
    key: string;
    bySort: Record<string, { items: ExploreItem[]; error: boolean }>;
  }>({ key: "", bySort: {} });

  const showToast = useCallback((message: string, tone: "ok" | "err" = "ok") => {
    const id = Date.now();
    setToast({ id, message, tone });
    window.setTimeout(() => {
      setToast((prev) => (prev?.id === id ? null : prev));
    }, 2600);
  }, []);

  useEffect(() => {
    void fetchExploreFilters(boot.restFilters, boot.restNonce)
      .then(setSchema)
      .catch((err) => console.error(err));
  }, [boot.restFilters, boot.restNonce]);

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
    setQuery(apply);
    setDraft(apply);
  }, [schema]);

  /* Live search: debounce typing into the applied query */
  useEffect(() => {
    const handle = window.setTimeout(() => {
      setQuery((q) => {
        if (q.search === searchValue) return q;
        return { ...q, search: searchValue, page: 1 };
      });
      setDraft((d) => ({ ...d, search: searchValue }));
    }, 320);
    return () => window.clearTimeout(handle);
  }, [searchValue]);

  const narrowed =
    query.search.trim() !== "" ||
    countActiveFilters(query) > 0 ||
    isExploreCatalogSort(query.sortBy);
  const shelfBrowse = phone && !narrowed && !listFocus;
  const shelfLanes = useMemo(
    () => (shelfBrowse ? phoneShelfLanes(resolveExploreLanes(schema)) : []),
    [schema, shelfBrowse],
  );
  const shelfKey = shelfLanes.map((lane) => lane.sort).join("|");
  const shelves: ExplorePhoneShelf[] = shelfLanes.map((lane) => {
    const row = shelfRows.key === shelfKey ? shelfRows.bySort[lane.sort] : undefined;
    return {
      lane,
      items: row?.items ?? [],
      loading: !row,
      error: row?.error ?? false,
    };
  });

  useEffect(() => {
    if (shelfBrowse) return;

    const pendingUrlTags = readExploreUrlTagSlugs();
    if (pendingUrlTags.length && !schema) return;

    let cancelled = false;
    setLoading(true);
    setError("");
    syncExploreQueryToUrl(query);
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
  }, [boot.restNonce, boot.restStories, query, schema, shelfBrowse]);

  useEffect(() => {
    if (!shelfBrowse || !shelfKey) return undefined;
    let cancelled = false;
    for (const lane of shelfLanes) {
      void fetchExploreStories(boot.restStories, exploreShelfQuery(lane), boot.restNonce, {
        fill: false,
      })
        .then((data) => {
          if (cancelled) return;
          const items = (data.items ?? []).filter(isRealExploreItem);
          setShelfRows((prev) => {
            const bySort = prev.key === shelfKey ? prev.bySort : {};
            return {
              key: shelfKey,
              bySort: { ...bySort, [lane.sort]: { items, error: false } },
            };
          });
        })
        .catch((err) => {
          if (cancelled) return;
          console.error(err);
          setShelfRows((prev) => {
            const bySort = prev.key === shelfKey ? prev.bySort : {};
            return {
              key: shelfKey,
              bySort: { ...bySort, [lane.sort]: { items: [], error: true } },
            };
          });
        });
    }
    return () => {
      cancelled = true;
    };
  }, [boot.restNonce, boot.restStories, shelfBrowse, shelfKey, shelfLanes]);

  const applyQuery = useCallback((next: ExploreQueryState) => {
    const normalized = { ...next, page: 1 };
    setQuery(normalized);
    setDraft(normalized);
    setSearchValue(normalized.search);
  }, []);

  const resetFilters = useCallback(() => {
    const nextSort = boot.defaultSort || DEFAULT_EXPLORE_QUERY.sortBy;
    const next = {
      ...DEFAULT_EXPLORE_QUERY,
      sortBy: nextSort,
      lane: nextSort,
      search: "",
    };
    setListFocus(false);
    applyQuery(next);
    setFiltersOpen(false);
  }, [applyQuery, boot.defaultSort]);

  const openLaneList = useCallback(
    (lane: ExploreLane) => {
      setListFocus(true);
      const catalogOn = isExploreCatalogSort(query.sortBy);
      applyQuery({
        ...query,
        lane: lane.sort,
        sortBy: catalogOn ? query.sortBy : lane.sort,
        sortDir: catalogOn ? query.sortDir : "desc",
      });
    },
    [applyQuery, query],
  );

  const toggleWantToRead = useCallback(
    async (item: ExploreItem) => {
      if (!boot.nonce || item.id <= 0 || item.card?.is_dummy) return;
      const nextStatus = item.is_want_to_read ? "none" : "want_to_read";
      const title = item.card?.title || item.title || "Story";
      try {
        const { ok, data } = await postRegistryAction<{
          success?: boolean;
          code?: string;
        }>("hw_set_reader_status", {
          story_id: item.id,
          status: nextStatus,
        }, boot);
        const succeeded =
          ok &&
          (data == null ||
            (data.success === undefined && data.code === undefined) ||
            data.success === true);
        if (!succeeded) {
          showToast("Couldn’t update Want to Read. Try again.", "err");
          return;
        }
        setPayload((prev) => {
          if (!prev) return prev;
          return {
            ...prev,
            items: prev.items.map((row) =>
              row.id === item.id
                ? {
                    ...row,
                    reader_status: nextStatus,
                    is_want_to_read: nextStatus === "want_to_read" ? 1 : 0,
                  }
                : row,
            ),
          };
        });
        showToast(
          nextStatus === "want_to_read"
            ? `Added “${title}” to Want to Read`
            : `Removed “${title}” from Want to Read`,
          "ok",
        );
      } catch (err) {
        console.error(err);
        showToast("Couldn’t update Want to Read. Try again.", "err");
      }
    },
    [boot.ajaxUrl, boot.nonce, boot.restUrl, boot.restNonce, showToast],
  );

  return (
    <div className="hw-explore-app hw-atmosphere-canvas hw-stage--ad-aware" data-hw-explore="react">
      <Stage density="wide" adAware pad={false} className="hw-explore-app__stage">
        <ExploreToolbar
          query={query}
          searchValue={searchValue}
          schema={schema}
          filterCount={countActiveFilters(query)}
          filtersOpen={filtersOpen}
          hideLanes={shelfBrowse}
          onSearchChange={setSearchValue}
          onSearchSubmit={() => applyQuery({ ...query, search: searchValue })}
          onLaneChange={(lane) => {
            const catalogOn = isExploreCatalogSort(query.sortBy);
            applyQuery({
              ...query,
              lane,
              /* Keep catalog Sort by when set; otherwise order by the new list. */
              sortBy: catalogOn ? query.sortBy : lane,
              sortDir: catalogOn ? query.sortDir : "desc",
            });
          }}
          onCatalogSortChange={(sort) => {
            if (!sort) {
              applyQuery({
                ...query,
                sortBy: query.lane || query.sortBy,
                sortDir: "desc",
              });
              return;
            }
            applyQuery({
              ...query,
              /* Catalog sort keeps the active ranking list selected. */
              sortBy: sort,
              sortDir: defaultExploreSortDir(sort),
            });
          }}
          onSortDirChange={(sortDir) => applyQuery({ ...query, sortDir })}
          onPerPageChange={(perPage) => applyQuery({ ...query, perPage })}
          onOpenFilters={() => {
            setDraft({ ...query, search: searchValue });
            setFiltersOpen(true);
          }}
          onClearAll={resetFilters}
        />

        {error && !shelfBrowse ? <p className="hw-explore-app__status">{error}</p> : null}

        {shelfBrowse ? (
          <ExplorePhoneShelves shelves={shelves} onSeeAll={openLaneList} onReset={resetFilters} />
        ) : (
          <ExploreResults
            payload={payload}
            loading={loading}
            onPageChange={(page) => setQuery((q) => ({ ...q, page }))}
            onReset={resetFilters}
            onToggleWantToRead={boot.loggedIn ? toggleWantToRead : undefined}
            onBrowseShelves={phone && listFocus ? resetFilters : undefined}
          />
        )}
      </Stage>

      <ExploreFiltersModal
        open={filtersOpen}
        draft={draft}
        schema={schema}
        onClose={() => setFiltersOpen(false)}
        onChange={setDraft}
        onApply={() => {
          applyQuery(draft);
          setFiltersOpen(false);
        }}
        onReset={resetFilters}
      />

      <EmberField density="dense" className="hw-explore-app__embers" />

      {toast ? (
        <div
          className={`hw-explore-app__toast hw-explore-app__toast--${toast.tone}`}
          role="status"
          aria-live="polite"
        >
          <span className="hw-explore-app__toast-mark" aria-hidden="true">
            {toast.tone === "ok" ? "✓" : "!"}
          </span>
          <span>{toast.message}</span>
        </div>
      ) : null}
    </div>
  );
}
