import { useState } from "react";
import type { EntityRow } from "../types";

export function WorldIndex({
  categories,
  entries,
  category,
  onCategory,
  onOpen,
  onCreate,
  onCustom,
  onDelete,
  onDeleteEntries,
}: {
  categories: string[];
  entries: EntityRow[];
  category: string;
  onCategory: (name: string) => void;
  onOpen: (id: number) => void;
  onCreate: () => void;
  onCustom: (name: string) => void;
  onDelete: (name: string) => void;
  onDeleteEntries: (name: string) => void;
}) {
  const [custom, setCustom] = useState("");
  const shown = category ? entries.filter((row) => (row.attrs.category || "") === category) : [];
  return (
    <section>
      <div className="hw-sm-group-head">
        <div>
          <h2>Lore</h2>
          <p className="hw-sm-meta">Shelves for the setting. Open a shelf to add entries. Actions in the corner of a shelf can remove the shelf or the entries inside it.</p>
        </div>
        {category ? <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={onCreate}>New entry</button> : null}
      </div>
      {!category ? (
        <>
          <ul className="hw-sm-categories">
            {categories.map((name) => {
              const count = entries.filter((row) => (row.attrs.category || "") === name).length;
              return (
                <li key={name} className="hw-sm-shelf">
                  <button type="button" className="hw-sm-category" onClick={() => onCategory(name)}>
                    <strong>{name}</strong>
                    <small>{count} {count === 1 ? "entry" : "entries"}</small>
                  </button>
                  <ShelfMenu name={name} count={count} onDelete={onDelete} onDeleteEntries={onDeleteEntries} />
                </li>
              );
            })}
          </ul>
          <form
            className="hw-sm-inline"
            onSubmit={(event) => {
              event.preventDefault();
              const name = custom.trim();
              if (!name) return;
              onCustom(name);
              setCustom("");
            }}
          >
            <input value={custom} onChange={(event) => setCustom(event.target.value)} aria-label="Custom category" placeholder="Custom category" />
            <button type="submit" className="hw-sm-btn">Add category</button>
          </form>
        </>
      ) : (
        <>
          <div className="hw-sm-shelf-open">
            <button type="button" className="hw-sm-btn" onClick={() => onCategory("")}>All categories</button>
            <h3>{category}</h3>
            <ShelfMenu
              name={category}
              count={shown.length}
              onDelete={onDelete}
              onDeleteEntries={onDeleteEntries}
            />
          </div>
          {shown.length === 0 ? <p className="hw-sm-meta">No entries in {category}.</p> : null}
          <ul className="hw-sm-cards">
            {shown.map((row) => (
              <li key={row.id}>
                <button type="button" className="hw-sm-object" onClick={() => onOpen(row.id)}>
                  <strong>{row.name}</strong>
                  {row.summary ? <p>{row.summary}</p> : null}
                </button>
              </li>
            ))}
          </ul>
        </>
      )}
    </section>
  );
}

function ShelfMenu({
  name,
  count,
  onDelete,
  onDeleteEntries,
}: {
  name: string;
  count: number;
  onDelete: (name: string) => void;
  onDeleteEntries: (name: string) => void;
}) {
  return (
    <details className="hw-sm-menu hw-sm-card-menu">
      <summary aria-label={`Actions for ${name}`}>Actions</summary>
      <div>
        <button type="button" onClick={() => onDelete(name)}>Delete shelf</button>
        <button type="button" onClick={() => onDeleteEntries(name)} disabled={count === 0}>
          Delete {count === 1 ? "entry" : "entries"} inside
        </button>
      </div>
    </details>
  );
}
