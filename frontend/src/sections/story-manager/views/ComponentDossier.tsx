import { useState } from "react";
import { useDesk } from "../deskContext";
import { flattenChapters, linkedTo } from "../format";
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

export function ComponentDossier({ entity }: { entity: EntityRow }) {
  const desk = useDesk();
  const { entities, links, notes, tree } = desk.payload;
  const [draft, setDraft] = useState(entity);
  const [file, setFile] = useState<File>();
  const [busy, setBusy] = useState(false);
  const [relId, setRelId] = useState(0);
  const [role, setRole] = useState("");
  const [linking, setLinking] = useState(false);
  const [showRelationship, setShowRelationship] = useState(false);
  const character = entity.entity_type === "character";
  const relations = linkedTo(links, "entity", entity.id, flattenChapters(tree), entities, notes)
    .filter((ref) => ref.kind !== "chapter" && ref.kind !== "note" && ref.role && !systemRoles.has(ref.role));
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
  return (
    <article className="hw-sm-dossier" aria-label="Component dossier">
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
