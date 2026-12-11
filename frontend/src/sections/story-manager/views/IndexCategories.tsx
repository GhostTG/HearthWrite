import { useState } from "react";
import type { IndexCategory } from "../types";

type FeatureType = IndexCategory["feature_type"];

export function IndexCategoryForm({ onAdd }: { onAdd: (name: string, type: FeatureType) => Promise<void> }) {
  const [name, setName] = useState("");
  const [type, setType] = useState<FeatureType>("character");
  const [busy, setBusy] = useState(false);
  return (
    <details>
      <summary>Add Index category</summary>
      <form className="hw-sm-inline" onSubmit={(event) => {
        event.preventDefault();
        if (!name.trim() || busy) return;
        setBusy(true);
        void onAdd(name.trim(), type).then(() => setName("")).finally(() => setBusy(false)).catch(() => {});
      }}>
        <label className="hw-sm-field">
          <span>Category name</span>
          <input required maxLength={80} value={name} onChange={(event) => setName(event.target.value)} />
        </label>
        <label className="hw-sm-field">
          <span>Feature type</span>
          <select value={type} onChange={(event) => setType(event.target.value as FeatureType)}>
            <option value="character">Characters</option>
            <option value="location">Places</option>
            <option value="note">Notes</option>
          </select>
        </label>
        <button type="submit" className="hw-sm-btn" disabled={busy}>Add category</button>
      </form>
    </details>
  );
}

export function IndexCategoryContents({ category, items, onOpen, onCreate, onMembership, onDelete }: {
  category: IndexCategory;
  items: { id: number; title: string; description: string }[];
  onOpen: (id: number) => void;
  onCreate: () => void;
  onMembership: (id: number, include: boolean) => Promise<void>;
  onDelete: () => Promise<void>;
}) {
  const [selected, setSelected] = useState("");
  const [busy, setBusy] = useState(false);
  const included = items.filter((item) => category.items.includes(item.id));
  const available = items.filter((item) => !category.items.includes(item.id));
  const noun = category.feature_type === "location" ? "place" : category.feature_type;
  function run(action: () => Promise<void>) {
    setBusy(true);
    void action().finally(() => setBusy(false)).catch(() => {});
  }
  return (
    <div>
      <h2>{category.name}</h2>
      <p className="hw-sm-meta">{noun === "character" ? "Characters" : noun === "place" ? "Places" : "Notes"} in this category remain available in their default Index filter.</p>
      {included.length ? (
        <ul className="hw-sm-records-list hw-sm-index-category-list">
          {included.map((item) => (
            <li key={item.id}>
              <button type="button" onClick={() => onOpen(item.id)}><strong>{item.title}</strong><span>{item.description}</span></button>
              <button type="button" className="hw-sm-btn" aria-label={`Remove ${item.title} from ${category.name}`} disabled={busy} onClick={() => run(() => onMembership(item.id, false))}>Remove</button>
            </li>
          ))}
        </ul>
      ) : <p className="hw-sm-meta">Nothing in this category yet.</p>}
      <div className="hw-sm-inline">
        <button type="button" className="hw-sm-btn hw-sm-btn--primary" disabled={busy} onClick={onCreate}>Add {noun}</button>
        {available.length ? (
          <form className="hw-sm-inline" onSubmit={(event) => {
            event.preventDefault();
            if (!selected) return;
            run(async () => { await onMembership(Number(selected), true); setSelected(""); });
          }}>
            <select aria-label={`Existing ${noun}`} value={selected} onChange={(event) => setSelected(event.target.value)}>
              <option value="">Choose existing {noun}</option>
              {available.map((item) => <option key={item.id} value={item.id}>{item.title}</option>)}
            </select>
            <button type="submit" className="hw-sm-btn" disabled={!selected || busy}>Add existing</button>
          </form>
        ) : null}
        <button type="button" className="hw-sm-btn hw-sm-btn--danger" disabled={busy} onClick={() => {
          if (window.confirm(`Delete category “${category.name}”? Its records will remain in the Index.`)) run(onDelete);
        }}>Delete category</button>
      </div>
    </div>
  );
}
