import { isExploreCatalogSort } from "../../../islands/explore/fetchExplore";
import { Chip, Group, Seg } from "../exploreFilterPanelBits";
import type { SectionProps } from "./panelTypes";

export function SortSection({
  draft,
  schema,
  sortSummary,
  onChange,
}: SectionProps & { sortSummary: string }) {
  const catalogOn = isExploreCatalogSort(draft.sortBy);
  const sortLabels = schema?.sort_labels ?? {};
  const laneKeys = schema?.simple_sort_options ?? [];
  /* Catalog list must not repeat keys already shown as lanes (e.g. recently_updated). */
  const catalogKeys = (schema?.catalog_sort_options ?? []).filter((key) => !laneKeys.includes(key));
  return (
    <>
      <Group title="Curated lists" summary={!catalogOn ? sortSummary : "None"}>
        <div className="hw-e7-panel__chips">
          {laneKeys.map((key) => {
            const on = !catalogOn && (draft.lane === key || draft.sortBy === key);
            return (
              <Chip
                key={`lane-${key}`}
                label={sortLabels[key] || key}
                on={on}
                onClick={() =>
                  onChange({
                    ...draft,
                    lane: key,
                    sortBy: key,
                    sortDir: "desc",
                  })
                }
              />
            );
          })}
        </div>
      </Group>

      <Group
        title="Catalog sort"
        summary={catalogOn ? sortSummary : "None"}
        action={
          catalogOn ? (
            <Seg
              label="Sort direction"
              value={draft.sortDir === "asc" ? "asc" : "desc"}
              options={[
                { key: "desc", label: "Descending" },
                { key: "asc", label: "Ascending" },
              ]}
              onChange={(dir) => onChange({ ...draft, sortDir: dir === "asc" ? "asc" : "desc" })}
            />
          ) : undefined
        }
      >
        <div className="hw-e7-panel__chips">
          {catalogKeys.map((key) => {
            const on = catalogOn && draft.sortBy === key;
            return (
              <Chip
                key={`cat-${key}`}
                label={sortLabels[key] || key}
                on={on}
                onClick={() =>
                  onChange({
                    ...draft,
                    sortBy: key,
                    sortDir: draft.sortDir || "desc",
                  })
                }
              />
            );
          })}
        </div>
      </Group>
    </>
  );
}
