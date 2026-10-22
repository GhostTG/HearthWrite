import { useCallback, useEffect, useMemo, useState } from "react";
import { EmberField } from "../../components/EmberField";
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
  type ExploreQueryState,
  type ExploreStoriesPayload,
} from "../../types/explore";
import { ExploreFiltersModal } from "./ExploreFiltersModal";
import { ExploreResults } from "./ExploreResults";
import { ExploreToolbar } from "./ExploreToolbar";
import type { ReaderListRow } from "./ExplorePhoneCard";
import { postRegistryAction } from "../../lib/registryAjax";
import { roomUiEnabled } from "../../lib/roomUi";
import { ExploreRoom } from "./room/ExploreRoom";
import "./explore-app.css";

export type ExploreFixture = {
  schema: ExploreFiltersSchema;
  payload: ExploreStoriesPayload;
  lists?: ReaderListRow[];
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
  n += query.contentRatings?.length ?? 0;
  n += query.languages?.length ?? 0;
  if (query.updatedWithin) n += 1;
  if (!query.lengths.length && ((query.lengthMin ?? 0) > 0 || (query.lengthMax ?? 0) > 0)) n += 1;
  return n;
}

export function ExploreApp({
  boot,
  fixture,
  initialPreviewId,
  initialMenuId,
  forcePhone = false,
}: ExploreAppProps) {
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
  const [schema, setSchema] = useState<ExploreFiltersSchema | null>(fixture?.schema ?? null);
  const [payload, setPayload] = useState<ExploreStoriesPayload | null>(fixture?.payload ?? null);
  const [loading, setLoading] = useState(!fixture);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [error, setError] = useState("");
  const [toast, setToast] = useState<{ id: number; message: string; tone: "ok" | "err" } | null>(
    null,
  );

  const showToast = useCallback((message: string, tone: "ok" | "err" = "ok") => {
    const id = Date.now();
    setToast({ id, message, tone });
    window.setTimeout(() => {
      setToast((prev) => (prev?.id === id ? null : prev));
    }, 2600);
  }, []);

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

  useEffect(() => {
    const pendingUrlTags = readExploreUrlTagSlugs();
    if (pendingUrlTags.length && !schema) return;

    if (fixture) return undefined;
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
  }, [boot.restNonce, boot.restStories, fixture, query, schema]);

  const applyQuery = useCallback((next: ExploreQueryState) => {
    const normalized = { ...next, page: 1 };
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

  const toggleWantToRead = useCallback(
    async (item: ExploreItem) => {
      if (item.id <= 0 || item.card?.is_dummy) return;
    if (fixture) {
      const nextStatus = item.is_want_to_read ? "none" : "want_to_read";
      const title = item.card?.title || item.title || "Story";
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
      );
      return;
    }
    if (!boot.nonce) return;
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
    [boot, fixture, showToast],
  );

  const onLaneChange = (lane: string) => {
    const catalogOn = isExploreCatalogSort(query.sortBy);
    applyQuery({
      ...query,
      lane,
      /* Keep catalog Sort by when set; otherwise order by the new list. */
      sortBy: catalogOn ? query.sortBy : lane,
      sortDir: catalogOn ? query.sortDir : "desc",
    });
  };
  const onCatalogSortChange = (sort: string) => {
    if (!sort) {
      applyQuery({ ...query, sortBy: query.lane || query.sortBy, sortDir: "desc" });
      return;
    }
    /* Catalog sort keeps the active ranking list selected. */
    applyQuery({ ...query, sortBy: sort, sortDir: defaultExploreSortDir(sort) });
  };
  const toastNode = toast ? (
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
  ) : null;

  /* Room Phase 2 (R6): the stacks. Flag off keeps the original Explore below untouched. */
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
          onSearchSubmit={() => applyQuery({ ...query, search: searchValue })}
          applyQuery={applyQuery}
          onLaneChange={onLaneChange}
          onCatalogSortChange={onCatalogSortChange}
          onPageChange={(page) => {
            setQuery((q) => ({ ...q, page }));
            document.querySelector(".hw-exr__crown")?.scrollIntoView({ behavior: "smooth", block: "start" });
          }}
          onOpenFilters={() => {
            setDraft({ ...query, search: searchValue });
            setFiltersOpen(true);
          }}
          onCloseFilters={() => setFiltersOpen(false)}
          onDraftChange={setDraft}
          onApplyDraft={() => {
            applyQuery(draft);
            setFiltersOpen(false);
          }}
          onReset={resetFilters}
        />
        {toastNode}
      </div>
    );
  }

  return (
    <div className="hw-explore-app hw-atmosphere-canvas hw-stage--ad-aware" data-hw-explore="react">
      <Stage density="wide" adAware pad={false} className="hw-explore-app__stage">
        <ExploreToolbar
          query={query}
          searchValue={searchValue}
          schema={schema}
          filterCount={countActiveFilters(query)}
          filtersOpen={filtersOpen}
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
          resultCount={payload?.pagination.total ?? 0}
          forcePhone={forcePhone}
        />

        {error ? <p className="hw-explore-app__status">{error}</p> : null}

        <ExploreResults
          payload={payload}
          loading={loading}
          onPageChange={(page) => setQuery((q) => ({ ...q, page }))}
          onReset={resetFilters}
          onToggleWantToRead={boot.loggedIn || fixture ? toggleWantToRead : undefined}
          boot={boot}
          seedLists={fixture ? fixture.lists ?? [] : undefined}
          initialPreviewId={initialPreviewId}
          initialMenuId={initialMenuId}
          onToast={showToast}
          forcePhone={forcePhone}
        />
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

      <EmberField density="sparse" className="hw-explore-app__embers" />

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
