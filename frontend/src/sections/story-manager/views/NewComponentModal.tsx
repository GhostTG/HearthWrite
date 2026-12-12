import { useEffect, useId, useRef, useState, type FormEvent } from "react";
import { useDesk } from "../deskContext";
import { CharacterFields } from "./CharacterFields";
import { ComponentPortrait } from "./ComponentPortrait";
import { uploadPortrait } from "../api";
import { FeatureTagFields } from "./FeatureTag";
import "./story-pieces.css";

const types = [
  { id: "character", label: "Character", category: "Characters" },
  { id: "location", label: "Place", category: "Places" },
  { id: "note", label: "Note", category: "Notes" },
  { id: "plot_thread", label: "Thread", category: "Threads" },
  { id: "world_entry", label: "Custom", category: "Other entries" },
] as const;

export default function NewComponentModal({ categoryId, onClose, onCreated }: {
  categoryId: string;
  onClose: () => void;
  onCreated: (kind: string, id: number) => void;
}) {
  const desk = useDesk();
  const categories = desk.payload.index_categories || [];
  const initial = categories.find((category) => category.id === categoryId);
  const [kind, setKind] = useState<(typeof types)[number]["id"]>(initial?.feature_type ?? "character");
  const [category, setCategory] = useState(categoryId);
  const [name, setName] = useState("");
  const [summary, setSummary] = useState("");
  const [attrs, setAttrs] = useState<Record<string, string>>({});
  const [portrait, setPortrait] = useState<File>();
  const [open, setOpen] = useState(true);
  const [busy, setBusy] = useState(false);
  const [savedId, setSavedId] = useState(0);
  const [error, setError] = useState("");
  const dialog = useRef<HTMLDialogElement>(null);
  const label = useId();
  const type = types.find((row) => row.id === kind) ?? types[0];
  const showPortrait = kind === "character" || kind === "location";

  useEffect(() => {
    const node = dialog.current;
    node?.showModal();
    return () => node?.close();
  }, []);

  async function submit(event: FormEvent) {
    event.preventDefault();
    if (busy || !name.trim()) return;
    setBusy(true);
    setError("");
    try {
      let id = savedId;
      if (!id) {
        const saved = kind === "note"
          ? await desk.saveChapterNote({ title: name.trim(), body: summary })
          : await desk.saveEntity({
              entity_type: kind,
              name: name.trim(),
              summary,
              media_id: showPortrait && portrait ? await uploadPortrait(desk.boot, portrait) : 0,
              attrs: kind === "world_entry" ? { ...attrs, category } : attrs,
              status: kind === "plot_thread" ? "open" : "",
            }, false);
        if (!saved) throw new Error("The saved component could not be loaded.");
        id = saved.id;
        setSavedId(id);
      }
      if (category && kind !== "world_entry") {
        await desk.changeIndexCategory({ op: "include", category_id: category, item_id: String(id) });
      }
      if (open) onCreated(kind, id);
      onClose();
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : "The component could not be created.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <dialog ref={dialog} className="hw-sm-component-modal" aria-labelledby={label} onCancel={(event) => {
      event.preventDefault();
      if (!busy) onClose();
    }}>
      <form className="hw-sm-component-form" onSubmit={(event) => void submit(event)}>
        <header className="hw-sm-pieces-line">
          <h2 id={label}>New component</h2>
          <button type="button" className="hw-sm-btn" aria-label="Close" disabled={busy} onClick={onClose}>×</button>
        </header>
        <fieldset className="hw-sm-component-inputs" disabled={busy || !!savedId}>
          <div className="hw-sm-pieces-segments hw-sm-component-types" role="group" aria-label="Component type">
            {types.map(({ id, label: text }) => <button key={id} type="button" aria-pressed={kind === id} onClick={() => {
              if (kind === id) return;
              setKind(id);
              setCategory("");
              setAttrs({});
              setPortrait(undefined);
            }}>{text}</button>)}
          </div>
          <div className={`hw-sm-component-top${showPortrait ? " has-portrait" : ""}`}>
            {showPortrait && <ComponentPortrait name={name} file={portrait} onFile={setPortrait} />}
            <div className="hw-sm-component-grid">
              <label className="hw-sm-field">
                <span>{kind === "note" ? "Title" : "Name"}</span>
                <input autoFocus required value={name} onChange={(event) => setName(event.target.value)} />
              </label>
              <label className="hw-sm-field">
                <span>Index category</span>
                <select value={category} onChange={(event) => setCategory(event.target.value)}>
                  <option value="">{type.category}</option>
                  {kind === "world_entry"
                    ? desk.categories.map((row) => <option key={row}>{row}</option>)
                    : categories.filter((row) => row.feature_type === kind).map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
                </select>
              </label>
              <label className="hw-sm-field hw-sm-component-wide">
                <span>Summary</span>
                <textarea rows={2} value={summary} onChange={(event) => setSummary(event.target.value)} />
              </label>
              {kind !== "note" && <div className="hw-sm-component-wide"><FeatureTagFields attrs={attrs} onChange={setAttrs} /></div>}
            </div>
          </div>
          {kind === "character" && (
            <details className="hw-sm-component-well">
              <summary>Identity &amp; traits <span>(Optional)</span></summary>
              <CharacterFields compact attrs={attrs} onChange={setAttrs} />
            </details>
          )}
        </fieldset>
        {error && <p role="alert">{savedId ? `Component created. Index category not saved: ${error}` : error}</p>}
        <footer className="hw-sm-pieces-line">
          <label><input type="checkbox" checked={open} disabled={busy} onChange={(event) => setOpen(event.target.checked)} /> Open dossier after creating</label>
          <div className="hw-sm-pieces-actions">
            <button type="button" className="hw-sm-btn" disabled={busy} onClick={onClose}>{savedId ? "Close" : "Cancel"}</button>
            <button className="hw-sm-btn hw-sm-btn--primary" disabled={busy || !name.trim()}>{savedId ? "Retry category" : `Create ${type.label.toLowerCase()}`}</button>
          </div>
        </footer>
      </form>
    </dialog>
  );
}
