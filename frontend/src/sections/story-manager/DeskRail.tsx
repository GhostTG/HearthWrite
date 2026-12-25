import { useState, type ReactNode } from "react";
import { Tree, TreePart, TreeRow } from "../../shared/h3/TreeRow";
import { useDesk } from "./deskContext";
import { flattenChapters, noteChapterId } from "./format";
import type { RailTab } from "./deskState";
import type { DeskMode, EntityRow, IndexCategory } from "./types";
import { FeatureTag } from "./views/FeatureTag";
import { MapIndex } from "./views/MapIndex";

const TABS: { id: RailTab; label: string }[] = [
  { id: "manuscript", label: "Manuscript" },
  { id: "codex", label: "Index" },
  { id: "boards", label: "Boards" },
];

const BOARDS: { id: DeskMode; label: string }[] = [
  { id: "outline", label: "Outline" },
  { id: "timeline", label: "Timeline" },
  { id: "map", label: "Map" },
];

type CodexKind = "character" | "location" | "plot_thread" | "world_entry" | "note" | "outline";

const TYPE_OPTIONS: { id: "all" | CodexKind; label: string }[] = [
  { id: "all", label: "All" },
  { id: "character", label: "Characters" },
  { id: "location", label: "Places" },
  { id: "plot_thread", label: "Threads" },
  { id: "world_entry", label: "Other entries" },
  { id: "note", label: "Notes" },
];

function matches(name: string, query: string) {
  const q = query.trim().toLowerCase();
  return !q || name.toLowerCase().includes(q);
}

export function DeskRail({ manuscript, onNewComponent }: { manuscript: ReactNode; onNewComponent: (categoryId?: string) => void }) {
  const desk = useDesk();
  const { payload, railTab, mode, entityId, notesFocusId } = desk;
  const [filter, setFilter] = useState("");
  const [type, setType] = useState<"all" | CodexKind>("all");
  const [customCategory, setCustomCategory] = useState("");
  const [indexId, setIndexId] = useState("");
  const [indexName, setIndexName] = useState("");
  const [indexType, setIndexType] = useState<IndexCategory["feature_type"]>("character");
  const [indexBusy, setIndexBusy] = useState(false);
  const indexCategories = payload.index_categories || [];
  const indexCategory = indexCategories.find((row) => row.id === indexId);

  const entities = payload.entities.filter((row) => row.attrs?.kind !== "axis_scale" && row.entity_type !== "timeline_event" && row.entity_type !== "map" && row.entity_type !== "map_marker" && row.entity_type !== "piece_folder");
  const notes = payload.notes;
  const outline = entities.filter((row) => row.entity_type === "outline_item" || row.entity_type === "outline_stage");
  const groups: { id: CodexKind; label: string; rows: { id: number; title: string; entity?: EntityRow }[] }[] = [
    { id: "character", label: "Characters", rows: entities.filter((row) => row.entity_type === "character").map((row) => ({ id: row.id, title: row.name || "Untitled", entity: row })) },
    { id: "location", label: "Places", rows: entities.filter((row) => row.entity_type === "location").map((row) => ({ id: row.id, title: row.name || "Untitled", entity: row })) },
    { id: "plot_thread", label: "Threads", rows: entities.filter((row) => row.entity_type === "plot_thread").map((row) => ({ id: row.id, title: row.name || "Untitled", entity: row })) },
    { id: "world_entry", label: "Other entries", rows: entities.filter((row) => row.entity_type === "world_entry").map((row) => ({ id: row.id, title: row.name || "Untitled", entity: row })) },
    { id: "note", label: "Notes", rows: notes.map((row) => ({ id: row.id, title: row.title || "Untitled" })) },
    { id: "outline", label: "Outline", rows: outline.map((row) => ({ id: row.id, title: row.name || "Untitled", entity: row })) },
  ];

  function visible(group: (typeof groups)[number], query = filter) {
    return group.rows.filter((row) => matches(row.title, query)).sort((a, b) => a.title.localeCompare(b.title));
  }

  function openRow(groupId: CodexKind, row: { id: number; entity?: EntityRow }) {
    if (groupId === "note") {
      if (!noteChapterId(payload.links, row.id)) {
        desk.goMode("pieces");
      }
      desk.openRecord("note", row.id);
    }
    else if (row.entity) desk.openRecord(row.entity.entity_type, row.id, row.entity);
  }

  function selected(groupId: CodexKind, id: number) {
    if (groupId === "note") return !entityId && notesFocusId === id;
    return entityId === id;
  }

  async function updateIndex(action: () => Promise<void>) {
    setIndexBusy(true);
    try {
      await action();
    } finally {
      setIndexBusy(false);
    }
  }

  function filled(query: string) {
    return groups
      .filter((group) => group.id !== "outline" || group.rows.length > 0)
      .map((group) => ({ ...group, rows: visible(group, query) }))
      .filter((group) => group.rows.length > 0);
  }
  const filteredGroups = filled(filter);
  const activeKind: CodexKind | "all" = type;

  const list = (rows: { id: number; title: string; entity?: EntityRow }[], groupId: CodexKind) => (
    <Tree label={groups.find((group) => group.id === groupId)?.label || "Index"}>
      {rows.map((row) => (
        <TreeRow
          key={`${groupId}-${row.id}`}
          leaf
          title={row.title}
          trailing={<FeatureTag attrs={row.entity?.attrs} />}
          selected={selected(groupId, row.id)}
          tabIndex={0}
          onSelect={() => openRow(groupId, row)}
        />
      ))}
    </Tree>
  );

  return (
    <div className="hw-sm-rail">
      <div className="rail-tabs" role="tablist" aria-label="Rail">
        {TABS.map((tab) => (
          <button
            key={tab.id}
            type="button"
            role="tab"
            className={railTab === tab.id ? "on" : undefined}
            aria-selected={railTab === tab.id}
            onClick={() => desk.patch({ railTab: tab.id })}
          >
            {tab.label}
          </button>
        ))}
      </div>
      <div className="pane-b">
        {railTab === "manuscript" ? (
          <>
            {manuscript}
          </>
        ) : null}
        {mode === "map" && railTab !== "manuscript" ? <MapIndex places /> : null}
        {railTab === "codex" && mode !== "map" ? (
          <>
            {mode === "pieces" ? null : (
              <button type="button" className="hw-sm-textbtn" onClick={() => desk.goMode("pieces")}>Pieces</button>
            )}
            <div className="hw-sm-rail-controls">
              <label className="hw-sm-rail-field">
                <span className="hw-sm-rail-field-label">Filter</span>
                <input
                  type="search"
                  value={filter}
                  placeholder="Filter Index…"
                  aria-label="Filter Index"
                  onChange={(event) => setFilter(event.target.value)}
                />
              </label>
              <label className="hw-sm-rail-field">
                <span className="hw-sm-rail-field-label">Type</span>
                <select aria-label="Index type" value={indexCategory ? `index:${indexId}` : type} onChange={(event) => {
                  const value = event.target.value;
                  if (value.startsWith("index:")) setIndexId(value.slice(6));
                  else { setIndexId(""); setType(value as typeof type); }
                }}>
                  {TYPE_OPTIONS.filter((option) => option.id !== "world_entry" || groups.some((group) => group.id === "world_entry" && group.rows.length > 0)).map((option) => (
                    <option key={option.id} value={option.id}>{option.label}</option>
                  ))}
                  {outline.length > 0 ? <option value="outline">Outline</option> : null}
                  {indexCategories.map((category) => <option key={category.id} value={`index:${category.id}`}>{category.name}</option>)}
                </select>
              </label>
            </div>
            <details>
              <summary>Add Index category</summary>
              <form className="hw-sm-index-form" onSubmit={(event) => {
                event.preventDefault();
                if (!indexName.trim() || indexBusy) return;
                void updateIndex(async () => {
                  await desk.changeIndexCategory({ op: "add", name: indexName.trim(), feature_type: indexType });
                  setIndexName("");
                }).catch(desk.fail);
              }}>
                <label className="field">
                  <span className="field-label">Category name</span>
                  <input required maxLength={80} value={indexName} onChange={(event) => setIndexName(event.target.value)} />
                </label>
                <label className="field">
                  <span className="field-label">Entry type</span>
                  <select value={indexType} onChange={(event) => setIndexType(event.target.value as typeof indexType)}>
                    <option value="character">Characters</option>
                    <option value="location">Places</option>
                    <option value="note">Notes</option>
                  </select>
                </label>
                <button type="submit" className="hw-sm-btn" disabled={indexBusy || !indexName.trim()}>Add category</button>
              </form>
            </details>
            {indexCategory ? (() => {
              const kind = indexCategory.feature_type;
              const group = groups.find((row) => row.id === kind);
              const memberIds = new Set(indexCategory.items);
              const included = group ? visible(group).filter((row) => memberIds.has(row.id)) : [];
              const available = group ? visible(group, "").filter((row) => !memberIds.has(row.id)) : [];
              return (
                <fieldset className="hw-sm-index-form" disabled={indexBusy}>
                  <legend>{indexCategory.name}</legend>
                  {included.length ? (
                    <ul className="hw-sm-index-members">
                      {included.map((row) => (
                        <li key={row.id}>
                          <button type="button" className="hw-sm-textbtn" onClick={() => openRow(kind, row)}>{row.title}</button>
                          <FeatureTag attrs={row.entity?.attrs} />
                          <button type="button" className="hw-sm-btn" aria-label={`Remove ${row.title} from ${indexCategory.name}`} onClick={() => void updateIndex(() => desk.changeIndexCategory({
                            op: "exclude", category_id: indexCategory.id, item_id: String(row.id),
                          })).catch(desk.fail)}>Remove</button>
                        </li>
                      ))}
                    </ul>
                  ) : <p className="empty-note">No matching entries in this category.</p>}
                  {available.length ? (
                    <form className="hw-sm-index-form" key={indexCategory.id} onSubmit={(event) => {
                      event.preventDefault();
                      const form = event.currentTarget;
                      const itemId = new FormData(form).get("entry");
                      if (typeof itemId !== "string" || !itemId) return;
                      void updateIndex(async () => {
                        await desk.changeIndexCategory({ op: "include", category_id: indexCategory.id, item_id: itemId });
                        form.reset();
                      }).catch(desk.fail);
                    }}>
                      <select name="entry" aria-label="Existing entry" required defaultValue="">
                        <option value="" disabled>Choose an existing entry</option>
                        {available.map((row) => <option key={row.id} value={row.id}>{row.title}</option>)}
                      </select>
                      <button type="submit" className="hw-sm-btn">Add existing</button>
                    </form>
                  ) : null}
                  <button type="button" className="hw-sm-btn" onClick={() => {
                    if (!window.confirm(`Delete “${indexCategory.name}”? Its entries will stay in the Index.`)) return;
                    void updateIndex(async () => {
                      await desk.changeIndexCategory({ op: "delete", category_id: indexCategory.id });
                      setIndexId("");
                    }).catch(desk.fail);
                  }}>Delete category</button>
                </fieldset>
              );
            })() : activeKind === "world_entry" ? (
              <>
                {(() => {
                  const group = groups.find((item) => item.id === "world_entry");
                  const rows = group ? visible(group) : [];
                  if (!group || rows.length === 0) return <p className="empty-note">No lore yet.</p>;
                  return list(rows, "world_entry");
                })()}
                <form
                  className="hw-sm-tree-addform"
                  onSubmit={(event) => {
                    event.preventDefault();
                    const name = customCategory.trim();
                    if (!name) return;
                    setCustomCategory("");
                    void desk.changeWorldCategory(name, "add").catch(desk.fail);
                  }}
                >
                  <input aria-label="New category" placeholder="New category" value={customCategory} onChange={(event) => setCustomCategory(event.target.value)} />
                  <button type="submit" className="hw-sm-btn" disabled={!customCategory.trim()}>Add</button>
                </form>
              </>
            ) : (
              <>
                {activeKind === "all" ? (
                  filteredGroups.length === 0 ? <p className="empty-note">No Index entries yet.</p> : (
                    <Tree label="Index">
                      {filteredGroups.map((group) => (
                        <TreePart key={group.id} title={group.label} count={group.rows.length}>
                          {group.rows.map((row) => (
                            <TreeRow
                              key={`${group.id}-${row.id}`}
                              leaf
                              title={row.title}
                              trailing={<FeatureTag attrs={row.entity?.attrs} />}
                              selected={selected(group.id, row.id)}
                              tabIndex={0}
                              onSelect={() => openRow(group.id, row)}
                            />
                          ))}
                        </TreePart>
                      ))}
                    </Tree>
                  )
                ) : (
                  (() => {
                    const group = groups.find((item) => item.id === activeKind);
                    const rows = group ? visible(group) : [];
                    if (!group || rows.length === 0) return <p className="empty-note">No {group?.label.toLowerCase() || "entries"} yet.</p>;
                    return list(rows, group.id);
                  })()
                )}
              </>
            )}
          </>
        ) : null}
        {railTab === "boards" && mode !== "map" ? (
          <>
            <h3 className="section-label">Boards</h3>
            <Tree label="Boards">
              {BOARDS.map((board) => (
                <TreeRow
                  key={board.id}
                  leaf
                  title={board.label}
                  selected={mode === board.id}
                  tabIndex={0}
                  onSelect={() => desk.goMode(board.id)}
                />
              ))}
            </Tree>
            <MapIndex places={false} />
          </>
        ) : null}
      </div>
      {railTab === "manuscript" ? (() => {
        const allChapters = flattenChapters(payload.tree);
        const totalWords = allChapters.reduce((sum, ch) => sum + (Number(ch.word_count) || 0), 0);
        const pubCount = allChapters.filter((ch) => ch.status === "publish").length;
        const draftCount = Math.max(0, allChapters.length - pubCount);
        return (
          <div className="hw-sm-binder-foot">
            <div className="hw-sm-binder-stat">
              <span>Manuscript</span>
              <b>{totalWords.toLocaleString()} words</b>
            </div>
            <div className="hw-sm-binder-stat">
              <span>Chapters</span>
              <b>{pubCount} published · {draftCount} draft</b>
            </div>
          </div>
        );
      })() : null}
      {railTab === "codex" && <div className="hw-sm-index-footer">
        <button type="button" className="hw-sm-btn" onClick={() => onNewComponent(indexCategory?.id)}>+ New component</button>
      </div>}
    </div>
  );
}
