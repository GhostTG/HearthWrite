import { HwPackIcon } from "../../../shared/hw-icons/HwPackIcon";
import { genrePackIcon } from "../../../shared/hw-icons/packNames";
import { termName } from "../exploreLabels";
import { Check, Chip, Group, Seg } from "../exploreFilterPanelBits";
import { cycleTri, toggleInList } from "../exploreFilterPanelHelpers";
import type { SectionProps } from "./panelTypes";

export function GenreSection({
  draft,
  schema,
  genreSummary,
  statusSummary,
  onChange,
}: SectionProps & { genreSummary: string; statusSummary: string }) {
  const genres = schema?.genre_terms ?? [];
  return (
    <>
      <Group
        title="Genre"
        summary={genreSummary}
        action={
          <Seg
            label="Genre match"
            value={draft.genreMatchMode === "all" ? "all" : "any"}
            options={[
              { key: "any", label: "Match any" },
              { key: "all", label: "Match all" },
            ]}
            onChange={(genreMatchMode) =>
              onChange({ ...draft, genreMatchMode: genreMatchMode === "all" ? "all" : "any" })
            }
          />
        }
      >
        <div className="hw-e7-panel__gens">
          {genres.map((term) => {
            const on = draft.genres.includes(term.slug);
            const out = draft.excludedGenres.includes(term.slug);
            const icon = genrePackIcon(term.slug);
            return (
              <button
                key={term.slug}
                type="button"
                className={`hw-e7-panel__gen${on ? " is-on" : ""}${out ? " is-out" : ""}`}
                aria-pressed={on || out}
                aria-label={out ? `${term.name}, excluded` : term.name}
                onClick={() => {
                  const next = cycleTri(draft.genres, draft.excludedGenres, term.slug);
                  onChange({ ...draft, genres: next.included, excludedGenres: next.excluded });
                }}
              >
                {icon ? <HwPackIcon name={icon} size={20} /> : null}
                <span className="hw-e7-panel__gname">{term.name}</span>
                {on ? (
                  <span className="hw-e7-panel__gstate" aria-hidden="true">
                    <Check />
                  </span>
                ) : out ? (
                  <span className="hw-e7-panel__gstate" aria-hidden="true">
                    Not
                  </span>
                ) : null}
              </button>
            );
          })}
        </div>
      </Group>

      <Group title="Status" summary={statusSummary}>
        <div className="hw-e7-panel__cbs hw-e7-panel__cbs--three">
          {(schema?.status_terms ?? []).map((term) => {
            const on = draft.status.includes(term.slug);
            return (
              <button
                key={term.slug}
                type="button"
                className={`hw-e7-panel__cb${on ? " is-on" : ""}`}
                aria-pressed={on}
                onClick={() => onChange({ ...draft, status: toggleInList(draft.status, term.slug) })}
              >
                <i>{on ? <Check /> : null}</i>
                <span>{term.name}</span>
              </button>
            );
          })}
        </div>
      </Group>

      <Group
        title="Story type"
        summary={
          draft.storyCategories.length || draft.shortStory
            ? [
                ...draft.storyCategories.map((slug) => termName(schema?.story_category_terms, slug)),
                ...(draft.shortStory ? ["Short stories"] : []),
              ].join(", ")
            : "Any"
        }
      >
        <div className="hw-e7-panel__type-row">
          <div className="hw-e7-panel__chips">
            {(schema?.story_category_terms ?? []).map((term) => {
              const on = draft.storyCategories.includes(term.slug);
              return (
                <Chip
                  key={term.slug}
                  label={term.name}
                  on={on}
                  onClick={() =>
                    onChange({ ...draft, storyCategories: toggleInList(draft.storyCategories, term.slug) })
                  }
                />
              );
            })}
          </div>
          <button
            type="button"
            role="switch"
            aria-checked={draft.shortStory}
            className={`hw-e7-panel__switch-btn${draft.shortStory ? " is-on" : ""}`}
            onClick={() => onChange({ ...draft, shortStory: !draft.shortStory })}
          >
            <span>Short stories only</span>
            <span className="hw-e7-panel__switch" aria-hidden="true" />
          </button>
        </div>
      </Group>
    </>
  );
}
