import { useId, useMemo, useState, type ReactNode } from "react";
import { SearchIcon } from "./desk-icons";

export type CommandItem = {
  id: string;
  label: string;
  section: string;
  keywords?: string;
};

export function CommandPalette({
  label = "Search",
  placeholder = "Search",
  items,
  onPick,
  onQuery,
  trailing,
  quiet = false,
}: {
  label?: string;
  placeholder?: string;
  items: CommandItem[];
  onPick?: (item: CommandItem) => void;
  onQuery?: (query: string) => void;
  trailing?: ReactNode;
  /** Home search stays a field until the writer types. The desk bar still opens on focus. */
  quiet?: boolean;
}) {
  const listId = useId();
  const [query, setQuery] = useState("");
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    if (!q) return items;
    return items.filter((item) => {
      const hay = `${item.label} ${item.section} ${item.keywords || ""}`.toLowerCase();
      return hay.includes(q);
    });
  }, [items, query]);
  const sections = [...new Set(filtered.map((item) => item.section))];

  function changeQuery(next: string) {
    setQuery(next);
    onQuery?.(next);
  }

  function choose(item: CommandItem) {
    onPick?.(item);
    changeQuery("");
    setOpen(false);
  }

  function move(delta: number) {
    if (filtered.length === 0) return;
    setActive((index) => (index + delta + filtered.length) % filtered.length);
  }

  return (
    <div className="cmd">
      <SearchIcon />
      <input
        type="search"
        role="combobox"
        aria-label={label}
        aria-expanded={open}
        aria-controls={listId}
        aria-autocomplete="list"
        placeholder={placeholder}
        value={query}
        onChange={(event) => {
          changeQuery(event.target.value);
          setOpen(quiet ? event.target.value.trim().length > 0 : true);
          setActive(0);
        }}
        onFocus={() => { if (!quiet) setOpen(true); }}
        onKeyDown={(event) => {
          if (event.key === "ArrowDown") {
            event.preventDefault();
            setOpen(true);
            move(1);
          } else if (event.key === "ArrowUp") {
            event.preventDefault();
            setOpen(true);
            move(-1);
          } else if (event.key === "Enter" && open && filtered[active]) {
            event.preventDefault();
            choose(filtered[active]);
          } else if (event.key === "Escape") {
            event.preventDefault();
            setOpen(false);
          }
        }}
      />
      {trailing}
      {open ? (
        <div className="cmd-shell" id={listId} role="listbox" aria-label={label}>
          {filtered.length === 0 ? <p className="empty-note">No matches</p> : null}
          {sections.map((section) => (
            <div key={section}>
              <div className="sec">{section}</div>
              {filtered
                .map((item, index) => ({ item, index }))
                .filter((row) => row.item.section === section)
                .map(({ item, index }) => (
                  <button
                    key={item.id}
                    type="button"
                    role="option"
                    aria-selected={index === active}
                    className={index === active ? "on" : undefined}
                    onMouseEnter={() => setActive(index)}
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => choose(item)}
                  >
                    {item.label}
                  </button>
                ))}
            </div>
          ))}
        </div>
      ) : null}
    </div>
  );
}
