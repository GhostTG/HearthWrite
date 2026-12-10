import { useState, type ReactNode } from "react";
import { Tree, TreePart, TreeRow } from "../../shared/h3/TreeRow";
import { useDesk } from "./deskContext";
import type { RailTab } from "./deskState";
import type { DeskMode, EntityRow } from "./types";
import { MapIndex } from "./views/MapIndex";

const TABS: { id: RailTab; label: string }[] = [
  { id: "manuscript", label: "Manuscript" },
  { id: "codex", label: "Codex" },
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
  { id: "world_entry", label: "Lore" },
  { id: "note", label: "Notes" },
];

const ADD_OPTIONS: { id: Exclude<CodexKind, "world_entry">; label: string; placeholder: string }[] = [
  { id: "character", label: "Character", placeholder: "Character name" },
  { id: "location", label: "Place", placeholder: "Place name" },
  { id: "plot_thread", label: "Thread", placeholder: "Thread name" },
  { id: "note", label: "Note", placeholder: "Note title" },
  { id: "outline", label: "Outline", placeholder: "Outline title" },
];

function matches(name: string, query: string) {
  const q = query.trim().toLowerCase();
  return !q || name.toLowerCase().includes(q);
}

function InlineAdd({
  label,
  placeholder,
  onAdd,
}: {
  label: string;
  placeholder: string;
  onAdd: (name: string) => Promise<void>;
}) {
  const [value, setValue] = useState("");
  const [busy, setBusy] = useState(false);
  return (
    <form
      className="hw-sm-tree-addform"
      onSubmit={(event) => {
        event.preventDefault();
        const name = value.trim();
        if (!name || busy) return;
        setBusy(true);
        void onAdd(name).finally(() => {
          setBusy(false);
          setValue("");
        });
      }}
    >
      <input aria-label={label} placeholder={placeholder} value={value} onChange={(event) => setValue(event.target.value)} />
      <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={busy || !value.trim()}>Add</button>
    </form>
  );
}

export function DeskRail({ manuscript }: { manuscript: ReactNode }) {
  const desk = useDesk();
  const { payload, categories, railTab, mode, entityId, notesFocusId, chapterId } = desk;
  const [filter, setFilter] = useState("");
  const [type, setType] = useState<(typeof TYPE_OPTIONS)[number]["id"]>("all");
  const [addKind, setAddKind] = useState<Exclude<CodexKind, "world_entry">>("character");
  const [loreCategory, setLoreCategory] = useState("");
  const [customCategory, setCustomCategory] = useState("");

  const entities = payload.entities.filter((row) => row.attrs?.kind !== "axis_scale" && row.entity_type !== "timeline_event" && row.entity_type !== "map" && row.entity_type !== "map_marker");
  const notes = payload.notes;
  const outline = entities.filter((row) => row.entity_type === "outline_item" || row.entity_type === "outline_stage");
  const groups: { id: CodexKind; label: string; rows: { id: number; title: string; entity?: EntityRow }[] }[] = [
    { id: "character", label: "Characters", rows: entities.filter((row) => row.entity_type === "character").map((row) => ({ id: row.id, title: row.name || "Untitled", entity: row })) },
    { id: "location", label: "Places", rows: entities.filter((row) => row.entity_type === "location").map((row) => ({ id: row.id, title: row.name || "Untitled", entity: row })) },
    { id: "plot_thread", label: "Threads", rows: entities.filter((row) => row.entity_type === "plot_thread").map((row) => ({ id: row.id, title: row.name || "Untitled", entity: row })) },
    { id: "world_entry", label: "Lore", rows: entities.filter((row) => row.entity_type === "world_entry").map((row) => ({ id: row.id, title: row.name || "Untitled", entity: row })) },
    { id: "note", label: "Notes", rows: notes.map((row) => ({ id: row.id, title: row.title || "Untitled" })) },
    { id: "outline", label: "Outline", rows: outline.map((row) => ({ id: row.id, title: row.name || "Untitled", entity: row })) },
  ];

  function visible(group: (typeof groups)[number], query = filter) {
    return group.rows.filter((row) => matches(row.title, query)).sort((a, b) => a.title.localeCompare(b.title));
  }

  function openRow(groupId: CodexKind, row: { id: number; entity?: EntityRow }) {
    if (groupId === "note") desk.openRecord("note", row.id);
    else if (row.entity) desk.openRecord(row.entity.entity_type, row.id, row.entity);
  }

  function selected(groupId: CodexKind, id: number) {
    if (groupId === "note") return !entityId && notesFocusId === id;
    return entityId === id;
  }

  async function createNamed(kind: Exclude<CodexKind, "world_entry">, name: string) {
    if (kind === "note") {
      if (!chapterId) return;
      const saved = await desk.saveChapterNote({ title: name, body: "" }, chapterId);
      if (saved) desk.openRecord("note", saved.id);
      return;
    }
    await desk.saveEntity({
      entity_type: kind === "outline" ? "outline_item" : kind,
      name,
      summary: "",
      status: kind === "plot_thread" ? "open" : kind === "outline" ? "planned" : "",
    }, true);
  }

  function filled(query: string) {
    return groups
      .filter((group) => group.id !== "outline" || group.rows.length > 0)
      .map((group) => ({ ...group, rows: visible(group, query) }))
      .filter((group) => group.rows.length > 0);
  }
  const shownGroups = filled("");
  const filteredGroups = filled(filter);
  const activeKind: CodexKind | "all" = type;
  const createKind = activeKind === "all" ? addKind : activeKind === "world_entry" ? null : activeKind;
  const createMeta = ADD_OPTIONS.find((option) => option.id === createKind) || null;

  const list = (rows: { id: number; title: string; entity?: EntityRow }[], groupId: CodexKind) => (
    <Tree label={groups.find((group) => group.id === groupId)?.label || "Codex"}>
      {rows.map((row) => (
        <TreeRow
          key={`${groupId}-${row.id}`}
          leaf
          title={row.title}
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
            <h3 className="section-label">{payload.story?.title || "Manuscript"}</h3>
            {manuscript}
            <h3 className="section-label">Codex</h3>
            {shownGroups.length === 0 ? (
              <>
                <p className="empty-note">No codex entries yet.</p>
                <button type="button" className="hw-sm-textbtn" onClick={() => desk.patch({ railTab: "codex" })}>Add an entry</button>
              </>
            ) : (
              <Tree label="Codex">
                {shownGroups.map((group) => (
                  <TreePart key={group.id} title={group.label} count={group.rows.length}>
                    {group.rows.map((row) => (
                      <TreeRow
                        key={`${group.id}-${row.id}`}
                        leaf
                        title={row.title}
                        selected={selected(group.id, row.id)}
                        tabIndex={0}
                        onSelect={() => openRow(group.id, row)}
                      />
                    ))}
                  </TreePart>
                ))}
              </Tree>
            )}
          </>
        ) : null}
        {mode === "map" && railTab !== "manuscript" ? <MapIndex places /> : null}
        {railTab === "codex" && mode !== "map" ? (
          <>
            {mode === "pieces" ? null : (
              <button type="button" className="hw-sm-textbtn" onClick={() => desk.goMode("pieces")}>Pieces</button>
            )}
            <label className="field">
              <span className="field-label">Filter</span>
              <input
                type="search"
                value={filter}
                placeholder="Filter"
                aria-label="Filter codex"
                onChange={(event) => setFilter(event.target.value)}
              />
            </label>
            <label className="field">
              <span className="field-label">Type</span>
              <select aria-label="Codex type" value={type} onChange={(event) => setType(event.target.value as typeof type)}>
                {TYPE_OPTIONS.filter((option) => option.id !== "outline" || outline.length > 0).map((option) => (
                  <option key={option.id} value={option.id}>{option.label}</option>
                ))}
                {outline.length > 0 ? <option value="outline">Outline</option> : null}
              </select>
            </label>
            {activeKind === "world_entry" ? (
              <>
                {(() => {
                  const group = groups.find((item) => item.id === "world_entry");
                  const rows = group ? visible(group) : [];
                  if (!group || rows.length === 0) return <p className="empty-note">No lore yet.</p>;
                  return list(rows, "world_entry");
                })()}
                <label className="field">
                  <span className="field-label">Category</span>
                  <select
                    aria-label="Lore category"
                    value={categories.includes(loreCategory) ? loreCategory : (categories[0] || "")}
                    onChange={(event) => setLoreCategory(event.target.value)}
                  >
                    {categories.map((name) => <option key={name} value={name}>{name}</option>)}
                  </select>
                </label>
                <InlineAdd
                  label="New lore entry"
                  placeholder="Entry name"
                  onAdd={(name) => {
                    const category = categories.includes(loreCategory) ? loreCategory : (categories[0] || "Lore");
                    return desk.saveEntity({
                      entity_type: "world_entry",
                      name,
                      summary: "",
                      attrs: { category },
                    }, true).then(() => undefined);
                  }}
                />
                <form
                  className="hw-sm-tree-addform"
                  onSubmit={(event) => {
                    event.preventDefault();
                    const name = customCategory.trim();
                    if (!name) return;
                    setLoreCategory(name);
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
                  filteredGroups.length === 0 ? <p className="empty-note">No codex entries yet.</p> : (
                    <Tree label="Codex">
                      {filteredGroups.map((group) => (
                        <TreePart key={group.id} title={group.label} count={group.rows.length}>
                          {group.rows.map((row) => (
                            <TreeRow
                              key={`${group.id}-${row.id}`}
                              leaf
                              title={row.title}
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
                {createMeta && activeKind === "all" ? (
                  <label className="field">
                    <span className="field-label">Add</span>
                    <select aria-label="New entry type" value={addKind} onChange={(event) => setAddKind(event.target.value as typeof addKind)}>
                      {ADD_OPTIONS.filter((option) => option.id !== "outline" || outline.length > 0).map((option) => (
                        <option key={option.id} value={option.id}>{option.label}</option>
                      ))}
                    </select>
                  </label>
                ) : null}
                {createMeta ? (
                  createMeta.id === "note" && !chapterId ? (
                    <p className="empty-note">Open a chapter to add a note.</p>
                  ) : (
                    <InlineAdd
                      label={createMeta.placeholder}
                      placeholder={createMeta.placeholder}
                      onAdd={(name) => createNamed(createMeta.id, name).catch(desk.fail)}
                    />
                  )
                ) : null}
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
    </div>
  );
}
