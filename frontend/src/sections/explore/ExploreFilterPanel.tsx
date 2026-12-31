import { useEffect, useId, useMemo, useRef, useState, type RefObject } from "react";
import { createPortal } from "react-dom";
import type {
  ExploreCountPreview,
  ExploreFiltersSchema,
  ExploreQueryState,
  ExploreSavedRecipe,
} from "../../types/explore";
import { activeChips } from "./exploreLabels";
import { GenreSection } from "./panel/GenreSection";
import { LengthSection } from "./panel/LengthSection";
import { PanelFoot } from "./panel/PanelFoot";
import { PanelRail } from "./panel/PanelRail";
import { RatingSection } from "./panel/RatingSection";
import type { RailSection } from "./panel/RailIcon";
import { SortSection } from "./panel/SortSection";
import { TagsSection } from "./panel/TagsSection";
import { computePanelSummary } from "./panel/panelSummary";
import { usePanelModalBehavior } from "./panel/usePanelModalBehavior";
import { useTagFilterState } from "./panel/useTagFilterState";
import "./explore-filter-panel.css";

export type ExploreFilterPanelProps = {
  open: boolean;
  draft: ExploreQueryState;
  schema: ExploreFiltersSchema | null;
  matchCount: number | null;
  matchPending: boolean;
  matchFailed?: boolean;
  preview: ExploreCountPreview[];
  onClose: () => void;
  onChange: (next: ExploreQueryState) => void;
  onApply: () => void;
  onReset: () => void;
  /** Saved Filter Recipes (3 free / unlimited Premium). */
  loggedIn?: boolean;
  recipes?: ExploreSavedRecipe[];
  recipeLimit?: number;
  recipeIsPremium?: boolean;
  recipeUpgradeUrl?: string;
  recipeNotice?: string;
  onSaveRecipe?: (name: string) => Promise<void> | void;
  onApplyRecipe?: (recipe: ExploreSavedRecipe) => void;
  onDeleteRecipe?: (id: string) => void;
  /** @deprecated Focus trap is owned by the centered modal; kept for call-site compat. */
  trapRootRef?: RefObject<HTMLElement | null>;
};

export function ExploreFilterPanel({
  open,
  draft,
  schema,
  matchCount,
  matchPending,
  matchFailed = false,
  preview: _preview,
  onClose,
  onChange,
  onApply,
  onReset,
  loggedIn = false,
  recipes = [],
  recipeLimit = 3,
  recipeIsPremium = false,
  recipeUpgradeUrl = "/premium/",
  recipeNotice = "",
  onSaveRecipe,
  onApplyRecipe,
  onDeleteRecipe,
}: ExploreFilterPanelProps) {
  const titleId = useId();
  const panelRef = useRef<HTMLDivElement>(null);
  const workRef = useRef<HTMLDivElement>(null);
  const [section, setSection] = useState<RailSection>("genre");
  const [savingOpen, setSavingOpen] = useState(false);
  const [recipeName, setRecipeName] = useState("");
  const [savingBusy, setSavingBusy] = useState(false);
  void _preview;

  const tags = useTagFilterState(schema);
  const recipeChips = useMemo(() => activeChips(draft, schema), [draft, schema]);

  /* Reset workspace scroll when switching sections. */
  useEffect(() => {
    if (workRef.current) {
      workRef.current.scrollTop = 0;
    }
  }, [section]);

  usePanelModalBehavior(open, onClose, panelRef);

  if (!open || typeof document === "undefined") return null;

  const {
    genreSummary,
    statusSummary,
    tagSummary,
    lengthSummary,
    sortSummary,
    flagOut,
    activeCount,
    failed,
    countNum,
    showLabel,
    railItems,
  } = computePanelSummary(draft, schema, matchCount, matchFailed);
  const sectionProps = { draft, schema, onChange };

  return createPortal(
    <div className="hw-e7-modal-root" data-hw-explore-filters="modal">
      <div className="hw-e7-panel-scrim" onClick={onClose} aria-hidden="true" />
      <div
        ref={panelRef}
        id="hw-explore-panel"
        className="hw-e7-panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
      >
        <div className="hw-e7-panel__head">
          <h2 id={titleId} className="hw-e7-panel__title">
            Filters
          </h2>
          {activeCount > 0 ? (
            <span className="hw-e7-panel__badge" aria-label={`${activeCount} active`}>
              {activeCount} active
            </span>
          ) : null}
          <button
            type="button"
            className="hw-e7-panel__close hw-e7-hit"
            aria-label="Close filters"
            onClick={onClose}
          >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" aria-hidden="true">
              <path d="M6 6l12 12M18 6L6 18" />
            </svg>
          </button>
        </div>

        {loggedIn && (recipes.length > 0 || onSaveRecipe) ? (
          <div className="hw-e7-panel__saved" aria-label="Saved filter recipes">
            <span className="hw-e7-panel__recipe-lbl">
              Saved{!recipeIsPremium ? ` (${recipes.length}/${recipeLimit})` : ""}
            </span>
            <div className="hw-e7-panel__saved-list">
              {recipes.map((rcp) => (
                <span key={rcp.id} className="hw-e7-panel__saved-pill">
                  <button
                    type="button"
                    className="hw-e7-panel__saved-use"
                    onClick={() => onApplyRecipe?.(rcp)}
                  >
                    {rcp.name}
                  </button>
                  {onDeleteRecipe ? (
                    <button
                      type="button"
                      className="hw-e7-panel__saved-del"
                      aria-label={`Delete saved recipe ${rcp.name}`}
                      onClick={() => onDeleteRecipe(rcp.id)}
                    >
                      ×
                    </button>
                  ) : null}
                </span>
              ))}
              {onSaveRecipe ? (
                savingOpen ? (
                  <form
                    className="hw-e7-panel__save-form"
                    onSubmit={(e) => {
                      e.preventDefault();
                      const trimmed = recipeName.trim();
                      if (!trimmed || savingBusy) return;
                      setSavingBusy(true);
                      void Promise.resolve(onSaveRecipe(trimmed)).finally(() => {
                        setSavingBusy(false);
                        setRecipeName("");
                        setSavingOpen(false);
                      });
                    }}
                  >
                    <input
                      type="text"
                      value={recipeName}
                      maxLength={60}
                      placeholder="Recipe name…"
                      aria-label="Filter recipe name"
                      onChange={(e) => setRecipeName(e.target.value)}
                    />
                    <button type="submit" disabled={savingBusy || !recipeName.trim()}>
                      Save
                    </button>
                    <button type="button" onClick={() => setSavingOpen(false)}>
                      Cancel
                    </button>
                  </form>
                ) : recipes.length >= recipeLimit && !recipeIsPremium ? (
                  <a className="hw-e7-panel__saved-upgrade" href={recipeUpgradeUrl}>
                    3/3 free · Upgrade for unlimited
                  </a>
                ) : (
                  <button
                    type="button"
                    className="hw-e7-panel__saved-add"
                    onClick={() => setSavingOpen(true)}
                  >
                    + Save recipe
                  </button>
                )
              ) : null}
            </div>
            {recipeNotice ? <p className="hw-e7-panel__saved-note">{recipeNotice}</p> : null}
          </div>
        ) : null}

        {recipeChips.length > 0 ? (
          <div className="hw-e7-panel__recipe" aria-label="Active filters">
            <span className="hw-e7-panel__recipe-lbl">Active</span>
            {recipeChips.map((chip) => (
              <button
                key={chip.key}
                type="button"
                className={`hw-e7-panel__rchip${chip.out ? " is-out" : " is-in"}`}
                aria-label={chip.out ? `Remove excluded filter ${chip.label}` : `Remove filter ${chip.label}`}
                onClick={() => onChange(chip.remove(draft))}
              >
                {chip.out ? <s>Not</s> : null}
                <span>{chip.label}</span>
                <i aria-hidden="true">×</i>
              </button>
            ))}
          </div>
        ) : null}


        <div className="hw-e7-panel__well">
          <PanelRail
            railItems={railItems}
            section={section}
            onSelect={setSection}
            genreSummary={genreSummary}
            statusSummary={statusSummary}
            lengthSummary={lengthSummary}
            sortSummary={sortSummary}
          />

          <div ref={workRef} className="hw-e7-panel__work" role="tabpanel" aria-label={railItems.find((i) => i.key === section)?.label}>
            {section === "genre" ? (
              <GenreSection {...sectionProps} genreSummary={genreSummary} statusSummary={statusSummary} />
            ) : null}
            {section === "tags" ? (
              <TagsSection draft={draft} onChange={onChange} tagSummary={tagSummary} flagOut={flagOut} tags={tags} />
            ) : null}
            {section === "length" ? (
              <LengthSection draft={draft} onChange={onChange} lengthSummary={lengthSummary} />
            ) : null}
            {section === "rating" ? <RatingSection draft={draft} onChange={onChange} /> : null}
            {section === "sort" ? <SortSection {...sectionProps} sortSummary={sortSummary} /> : null}
          </div>
        </div>

        <PanelFoot
          failed={failed}
          countNum={countNum}
          matchPending={matchPending}
          showLabel={showLabel}
          onReset={onReset}
          onApply={onApply}
        />
      </div>
    </div>,
    document.body,
  );
}
