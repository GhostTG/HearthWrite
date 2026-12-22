import { useState } from "react";
import { useDesk } from "../deskContext";
import { flattenChapters, kindLabel, linkedTo } from "../format";
import type { EntityRow } from "../types";
import { CharacterFields } from "./CharacterFields";
import { ComponentPortrait } from "./ComponentPortrait";
import { uploadPortrait } from "../api";
import { FeatureTag, FeatureTagFields } from "./FeatureTag";

const systemRoles = new Set(["related", "appears", "timeline", "timeline_flow", "flow", "plot", "chapter_note", "drafted", "pin_of", "placed"]);

type CustomField = { label: string; value: string };

function readCustomFields(raw: string | undefined): CustomField[] {
  if (!raw) return [];
  try {
    const parsed = JSON.parse(raw);
    if (!Array.isArray(parsed)) return [];
    return parsed
      .filter((item): item is CustomField => item && typeof item.label === "string" && typeof item.value === "string")
      .slice(0, 20);
  } catch {
    return [];
  }
}

const CHARACTER_TRAIT_META = [
  { key: "role", label: "Role in story", long: false },
  { key: "pronouns", label: "Pronouns", long: false },
  { key: "age", label: "Age or life stage", long: false },
  { key: "occupation", label: "Occupation", long: false },
  { key: "appearance", label: "Appearance", long: true },
  { key: "personality", label: "Personality", long: true },
  { key: "motivation", label: "Core motivation", long: true },
] as const;

function sheetInitials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return "?";
  return parts.slice(0, 2).map((p) => p[0]?.toUpperCase() || "").join("");
}

export function ComponentDossier({ entity }: { entity: EntityRow }) {
  const desk = useDesk();
  const { entities, links, notes, tree } = desk.payload;
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState(entity);
  const [file, setFile] = useState<File>();
  const [busy, setBusy] = useState(false);
  const [relId, setRelId] = useState(0);
  const [role, setRole] = useState("");
  const [linking, setLinking] = useState(false);
  const [showRelationship, setShowRelationship] = useState(false);
  const character = entity.entity_type === "character";
  const allRefs = linkedTo(links, "entity", entity.id, flattenChapters(tree), entities, notes);
  const relations = allRefs
    .filter((ref) => ref.kind !== "chapter" && ref.kind !== "note" && ref.kind !== "timeline_event" && ref.role && !systemRoles.has(ref.role));
  const chapterRefs = allRefs.filter((ref) => ref.kind === "chapter");
  const beatRefs = allRefs.filter((ref) => ref.kind === "timeline_event");
  const targets = entities.filter((row) => row.id !== entity.id && ["character", "location", "plot_thread", "world_entry"].includes(row.entity_type));
  const changed = draft !== entity || !!file;
  const attrs = (next: Record<string, string>) => setDraft((current) => ({ ...current, attrs: next }));
  const customFields = readCustomFields(draft.attrs.custom_fields);
  const setCustomFields = (next: CustomField[]) => {
    const clean = next.slice(0, 20);
    attrs({ ...draft.attrs, custom_fields: clean.length ? JSON.stringify(clean) : "" });
  };

  async function save() {
    if (busy || !draft.name.trim()) return;
    setBusy(true);
    try {
      const saved = await desk.saveEntity({
        ...draft,
        name: draft.name.trim(),
        media_id: file ? await uploadPortrait(desk.boot, file) : draft.media_id,
      }, false);
      if (!saved) throw new Error("The saved component could not be loaded.");
      setDraft(saved);
      setFile(undefined);
      setEditing(false);
    } catch (error) {
      desk.fail(error);
    } finally {
      setBusy(false);
    }
  }

  async function addRelationship() {
    if (!relId || !role.trim() || linking) return;
    setLinking(true);
    try {
      await desk.linkPair("entity", entity.id, "entity", relId, role.trim());
      setRelId(0);
      setRole("");
      setShowRelationship(false);
    } catch (error) {
      desk.fail(error);
    } finally {
      setLinking(false);
    }
  }

  const relationships = (
    <section className="hw-sm-component-well">
      <div className="hw-sm-pieces-line">
        <h3>Relationships</h3>
        <button type="button" className="hw-sm-textbtn" disabled={!targets.length} aria-expanded={showRelationship} onClick={() => setShowRelationship(!showRelationship)}>+ Add relationship</button>
      </div>
      {relations.length > 0 && <ul className="hw-sm-component-relations">{relations.map((ref) => (
        <li key={`${ref.id}:${ref.role}`}>
          <button type="button" className="hw-sm-textbtn" onClick={() => desk.openRecord(ref.kind, ref.id)}>{ref.title}</button>
          <span>{ref.role}</span>
        </li>
      ))}</ul>}
      {showRelationship && (
        <form className="hw-sm-component-grid" onSubmit={(event) => { event.preventDefault(); void addRelationship(); }}>
          <label className="hw-sm-field">
            <span>Entry</span>
            <select required value={relId || ""} onChange={(event) => setRelId(Number(event.target.value))}>
              <option value="" disabled>Choose an entry</option>
              {targets.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
            </select>
          </label>
          <label className="hw-sm-field">
            <span>Relationship</span>
            <input maxLength={32} required value={role} onChange={(event) => setRole(event.target.value)} />
          </label>
          <button className="hw-sm-btn" disabled={linking || !relId || !role.trim()}>Add relationship</button>
        </form>
      )}
    </section>
  );
  const sheetTypeLabel = entity.entity_type === "world_entry" && entity.attrs.category
    ? entity.attrs.category
    : kindLabel(entity.entity_type);
  const shortTraits = character ? CHARACTER_TRAIT_META.filter((f) => !f.long) : [];
  const longTraits = character ? CHARACTER_TRAIT_META.filter((f) => f.long) : [];
  const viewCustomFields = readCustomFields(entity.attrs.custom_fields).filter((f) => f.label.trim() || f.value.trim());
  const bodyParagraphs = (entity.body || "").split(/\n{2,}/).map((p) => p.trim()).filter(Boolean);

  if (!editing) {
    return (
      <article className="hw-sm-comp-sheet" aria-label={`${sheetTypeLabel} sheet`}>
        <header className="hw-sm-component-well hw-sm-comp-hero">
          <div className="hw-sm-comp-portrait" aria-hidden="true">
            {entity.media_url
              ? <img src={entity.media_url} alt="" />
              : <span>{sheetInitials(entity.name || "Untitled")}</span>}
          </div>
          <div className="hw-sm-comp-head">
            <div className="hw-sm-comp-top">
              <div className="hw-sm-comp-title-wrap">
                <h2 className="hw-sm-comp-title">{entity.name || "Untitled"}</h2>
                <div className="hw-sm-comp-badges">
                  <span className="hw-sm-comp-type">{sheetTypeLabel}</span>
                  <FeatureTag attrs={entity.attrs} />
                  {entity.status && <span className="hw-sm-comp-type">{entity.status}</span>}
                </div>
              </div>
              <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setEditing(true)}>Edit</button>
            </div>
            <p className={`hw-sm-comp-summary${entity.summary.trim() ? "" : " is-empty"}`}>
              {entity.summary.trim() || "No summary recorded yet."}
            </p>
            {character && (
              <dl className="hw-sm-comp-facts">
                {shortTraits.map((f) => {
                  const val = (entity.attrs[f.key] || "").trim();
                  return (
                    <div key={f.key} className="hw-sm-comp-fact">
                      <dt>{f.label}</dt>
                      <dd className={val ? undefined : "is-empty"}>{val || "—"}</dd>
                    </div>
                  );
                })}
              </dl>
            )}
          </div>
        </header>

        <div className="hw-sm-comp-body-grid">
          {character && (
            <section className="hw-sm-component-well hw-sm-comp-section" aria-label="Character profile">
              <div className="hw-sm-comp-section-head">
                <h3 className="hw-sm-comp-section-title">Character profile</h3>
              </div>
              <div className="hw-sm-comp-traits-grid">
                {longTraits.map((f) => {
                  const val = (entity.attrs[f.key] || "").trim();
                  return (
                    <div key={f.key} className="hw-sm-comp-trait-card">
                      <h4>{f.label}</h4>
                      <p className={val ? undefined : "is-empty"}>{val || "—"}</p>
                    </div>
                  );
                })}
              </div>
            </section>
          )}

          <section className="hw-sm-component-well hw-sm-comp-section" aria-label={character ? "Backstory and arc" : "Overview"}>
            <div className="hw-sm-comp-section-head">
              <h3 className="hw-sm-comp-section-title">{character ? "Backstory & arc" : "Overview"}</h3>
            </div>
            {bodyParagraphs.length > 0 ? (
              <div className="hw-sm-comp-prose">
                {bodyParagraphs.map((para, i) => <p key={i}>{para}</p>)}
              </div>
            ) : (
              <p className="hw-sm-comp-muted">No details recorded yet.</p>
            )}
          </section>

          {viewCustomFields.length > 0 && (
            <section className="hw-sm-component-well hw-sm-comp-section hw-sm-comp-wide" aria-label="Custom fields">
              <div className="hw-sm-comp-section-head">
                <h3 className="hw-sm-comp-section-title">Custom fields</h3>
              </div>
              <dl className="hw-sm-comp-facts hw-sm-comp-facts--custom">
                {viewCustomFields.map((field, idx) => (
                  <div key={idx} className="hw-sm-comp-fact">
                    <dt>{field.label || `Field ${idx + 1}`}</dt>
                    <dd className={field.value.trim() ? undefined : "is-empty"}>{field.value.trim() || "—"}</dd>
                  </div>
                ))}
              </dl>
            </section>
          )}

          <section className="hw-sm-component-well hw-sm-comp-section" aria-label="Relationships">
            <div className="hw-sm-comp-section-head">
              <h3 className="hw-sm-comp-section-title">Relationships</h3>
              <button
                type="button"
                className="hw-sm-textbtn"
                disabled={!targets.length}
                aria-expanded={showRelationship}
                onClick={() => setShowRelationship(!showRelationship)}
              >
                + Add relationship
              </button>
            </div>
            {relations.length > 0 ? (
              <ul className="hw-sm-comp-rel-pills">
                {relations.map((ref) => (
                  <li key={`${ref.id}:${ref.role}`}>
                    <button type="button" className="hw-sm-comp-rel-pill" onClick={() => desk.openRecord(ref.kind, ref.id)}>
                      <strong>{ref.title}</strong>
                      <span>{ref.role}</span>
                    </button>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="hw-sm-comp-muted">No relationships linked yet.</p>
            )}
            {showRelationship && (
              <form className="hw-sm-component-grid" onSubmit={(event) => { event.preventDefault(); void addRelationship(); }}>
                <label className="hw-sm-field">
                  <span>Entry</span>
                  <select required value={relId || ""} onChange={(event) => setRelId(Number(event.target.value))}>
                    <option value="" disabled>Choose an entry</option>
                    {targets.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
                  </select>
                </label>
                <label className="hw-sm-field">
                  <span>Relationship</span>
                  <input maxLength={32} required value={role} onChange={(event) => setRole(event.target.value)} />
                </label>
                <button className="hw-sm-btn" disabled={linking || !relId || !role.trim()}>Add relationship</button>
              </form>
            )}
          </section>

          <section className="hw-sm-component-well hw-sm-comp-section" aria-label="Story appearances">
            <div className="hw-sm-comp-section-head">
              <h3 className="hw-sm-comp-section-title">Appearances &amp; links</h3>
            </div>
            {chapterRefs.length > 0 || beatRefs.length > 0 ? (
              <ul className="hw-sm-comp-rel-pills">
                {chapterRefs.map((ref) => (
                  <li key={`ch:${ref.id}`}>
                    <button type="button" className="hw-sm-comp-rel-pill" onClick={() => desk.openRecord("chapter", ref.id)}>
                      <strong>{ref.title}</strong>
                      <span>Chapter</span>
                    </button>
                  </li>
                ))}
                {beatRefs.map((ref) => (
                  <li key={`beat:${ref.id}`}>
                    <button type="button" className="hw-sm-comp-rel-pill" onClick={() => desk.openRecord("timeline_event", ref.id)}>
                      <strong>{ref.title}</strong>
                      <span>Timeline</span>
                    </button>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="hw-sm-comp-muted">No chapter or timeline appearances linked yet.</p>
            )}
          </section>
        </div>
      </article>
    );
  }

  return (
    <article className="hw-sm-dossier" aria-label="Component dossier">
      <div className="hw-sm-dossier-edit-bar">
        <span className="hw-sm-dossier-edit-label">Editing {sheetTypeLabel.toLowerCase()}</span>
        <button type="button" className="hw-sm-btn" disabled={busy} onClick={() => { setDraft(entity); setFile(undefined); setEditing(false); }}>Cancel</button>
      </div>
      <form id="hw-sm-dossier-edit" className="hw-sm-dossier-form" onSubmit={(event) => { event.preventDefault(); void save(); }}>
        <fieldset disabled={busy} className="hw-sm-dossier-fields">
          <header className="hw-sm-component-well hw-sm-dossier-header">
            <ComponentPortrait name={draft.name} url={entity.media_url} file={file} onFile={setFile} />
            <div className="hw-sm-dossier-identity">
              <div className="hw-sm-pieces-line">
                <input className="hw-sm-pieces-title" required aria-label="Name" value={draft.name} onChange={(event) => setDraft({ ...draft, name: event.target.value })} />
                <FeatureTag attrs={draft.attrs} />
              </div>
              <label className="hw-sm-field">
                <span>Summary</span>
                <textarea rows={2} value={draft.summary} onChange={(event) => setDraft({ ...draft, summary: event.target.value })} />
              </label>
              <FeatureTagFields attrs={draft.attrs} onChange={attrs} />
            </div>
          </header>
          <div className={`hw-sm-dossier-columns${character ? " has-traits" : ""}`}>
            {character && <section className="hw-sm-component-well"><CharacterFields attrs={draft.attrs} onChange={attrs} /></section>}
            <div className="hw-sm-component-well hw-sm-dossier-body">
              {entity.entity_type === "world_entry" && <label className="hw-sm-field">
                <span>Index category</span>
                <input value={draft.attrs.category || ""} onChange={(event) => attrs({ ...draft.attrs, category: event.target.value })} />
              </label>}
              <label className="hw-sm-field">
                <span>{character ? "Backstory & arc notes" : "Body"}</span>
                <textarea rows={7} value={draft.body} onChange={(event) => setDraft({ ...draft, body: event.target.value })} />
              </label>
            </div>
          </div>
          <section className="hw-sm-component-well hw-sm-custom-fields" aria-label="Custom fields">
            <div className="hw-sm-pieces-line">
              <h3>Custom fields</h3>
              <button
                type="button"
                className="hw-sm-textbtn"
                disabled={customFields.length >= 20}
                onClick={() => setCustomFields([...customFields, { label: "", value: "" }])}
              >
                + Add field
              </button>
            </div>
            {customFields.map((field, idx) => (
              <div key={idx} className="hw-sm-custom-field-row">
                <input
                  aria-label={`Field ${idx + 1} label`}
                  placeholder="Field name"
                  maxLength={48}
                  value={field.label}
                  onChange={(event) => setCustomFields(customFields.map((f, i) => (i === idx ? { ...f, label: event.target.value } : f)))}
                />
                <input
                  aria-label={`Field ${idx + 1} value`}
                  placeholder="Value"
                  maxLength={240}
                  value={field.value}
                  onChange={(event) => setCustomFields(customFields.map((f, i) => (i === idx ? { ...f, value: event.target.value } : f)))}
                />
                <button
                  type="button"
                  className="hw-sm-btn"
                  aria-label={`Remove field ${idx + 1}`}
                  onClick={() => setCustomFields(customFields.filter((_, i) => i !== idx))}
                >
                  ×
                </button>
              </div>
            ))}
          </section>
        </fieldset>
      </form>
      {relationships}
      <div className="hw-sm-pieces-actions hw-sm-dossier-actions">
        <button type="button" className="hw-sm-btn" disabled={busy} onClick={() => {
          if (window.confirm(`Delete “${entity.name}”?`)) void desk.deleteEntity(entity.id).catch(desk.fail);
        }}>Delete</button>
        <button form="hw-sm-dossier-edit" className="hw-sm-btn" disabled={busy || !changed || !draft.name.trim()}>{busy ? "Saving…" : "Save"}</button>
      </div>
    </article>
  );
}
