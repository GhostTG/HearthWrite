import { useState } from "react";

export function DeskEmpty({
  sentence,
  verb,
  placeholder,
  onAdd,
}: {
  sentence: string;
  verb: string;
  placeholder: string;
  onAdd: (title: string) => Promise<void>;
}) {
  const [open, setOpen] = useState(false);
  const [value, setValue] = useState("");
  const [busy, setBusy] = useState(false);
  return (
    <div className="hw-sm-desk-empty">
      <p>{sentence}</p>
      {open ? (
        <form
          className="hw-sm-tree-addform"
          onSubmit={(event) => {
            event.preventDefault();
            const title = value.trim();
            if (!title || busy) return;
            setBusy(true);
            void onAdd(title).finally(() => {
              setBusy(false);
              setOpen(false);
              setValue("");
            });
          }}
        >
          <input autoFocus value={value} placeholder={placeholder} aria-label={placeholder} onChange={(event) => setValue(event.target.value)} />
          <button type="submit" className="hw-sm-btn hw-sm-btn--primary" disabled={busy || !value.trim()}>{verb}</button>
        </form>
      ) : (
        <button type="button" className="hw-sm-btn hw-sm-btn--primary" onClick={() => setOpen(true)}>{verb}</button>
      )}
    </div>
  );
}
