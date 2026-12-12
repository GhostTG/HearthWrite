import { useState, type MouseEvent, type ReactNode } from "react";
import type { Editor } from "@tiptap/react";

type FormatBarProps = {
  editor: Editor | null;
  onLink: () => void;
};

type StyleName = "body" | "heading" | "subhead";

export function FormatBar({ editor, onLink }: FormatBarProps) {
  const [stylesOpen, setStylesOpen] = useState(false);
  const style: StyleName = editor?.isActive("heading", { level: 2 })
    ? "heading"
    : editor?.isActive("heading", { level: 3 })
      ? "subhead"
      : "body";

  function keepFocus(command: () => void) {
    return (event: MouseEvent) => {
      event.preventDefault();
      command();
    };
  }

  function applyStyle(next: StyleName) {
    const chain = editor?.chain().focus();
    if (!chain) return;
    if (next === "heading") chain.setHeading({ level: 2 }).run();
    else if (next === "subhead") chain.setHeading({ level: 3 }).run();
    else chain.setParagraph().run();
    setStylesOpen(false);
  }

  return (
    <div className="hw-sm-toolbar hw-sm-format-track" role="group" aria-label="Formatting">
      <div className="hw-sm-tool-group">
        <div className="hw-sm-style">
          <button
            type="button"
            aria-haspopup="menu"
            aria-expanded={stylesOpen}
            aria-label="Paragraph style"
            onMouseDown={keepFocus(() => setStylesOpen((open) => !open))}
          >
            <span className={`hw-sm-style-sample is-${style}`}>
              {style === "heading" ? "Heading" : style === "subhead" ? "Subhead" : "Body"}
            </span>
          </button>
          {stylesOpen ? (
            <div className="hw-sm-style-menu" role="menu">
              <button type="button" role="menuitem" className={style === "body" ? "is-active" : ""} onMouseDown={keepFocus(() => applyStyle("body"))}>
                <span className="hw-sm-style-sample is-body">Body</span>
              </button>
              <button type="button" role="menuitem" className={style === "heading" ? "is-active" : ""} onMouseDown={keepFocus(() => applyStyle("heading"))}>
                <span className="hw-sm-style-sample is-heading">Heading</span>
              </button>
              <button type="button" role="menuitem" className={style === "subhead" ? "is-active" : ""} onMouseDown={keepFocus(() => applyStyle("subhead"))}>
                <span className="hw-sm-style-sample is-subhead">Subhead</span>
              </button>
            </div>
          ) : null}
        </div>
      </div>
      <div className="hw-sm-tool-group">
        <Tool label="Bold" active={!!editor?.isActive("bold")} onMouseDown={keepFocus(() => editor?.chain().focus().toggleBold().run())}>
          <BoldIcon />
        </Tool>
        <Tool label="Italic" active={!!editor?.isActive("italic")} onMouseDown={keepFocus(() => editor?.chain().focus().toggleItalic().run())}>
          <ItalicIcon />
        </Tool>
        <Tool label="Underline" active={!!editor?.isActive("underline")} onMouseDown={keepFocus(() => editor?.chain().focus().toggleUnderline().run())}>
          <UnderlineIcon />
        </Tool>
      </div>
      <div className="hw-sm-tool-group">
        <Tool label="Bulleted list" active={!!editor?.isActive("bulletList")} onMouseDown={keepFocus(() => editor?.chain().focus().toggleBulletList().run())}>
          <ListIcon />
        </Tool>
        <Tool label="Numbered list" active={!!editor?.isActive("orderedList")} onMouseDown={keepFocus(() => editor?.chain().focus().toggleOrderedList().run())}>
          <NumberedIcon />
        </Tool>
        <Tool label="Quote" active={!!editor?.isActive("blockquote")} onMouseDown={keepFocus(() => editor?.chain().focus().toggleBlockquote().run())}>
          <QuoteIcon />
        </Tool>
        <Tool label="Link" active={!!editor?.isActive("link")} onMouseDown={keepFocus(onLink)}>
          <LinkIcon />
        </Tool>
        <Tool label="Scene break" active={false} onMouseDown={keepFocus(() => {
          if (!editor) return;
          const ok = editor.chain().focus().setHorizontalRule().run();
          if (!ok) editor.chain().focus().insertContent('<hr class="hw-scene-break"><p></p>').run();
        })}>
          <SceneIcon />
        </Tool>
      </div>
      <div className="hw-sm-tool-group">
        <Tool label="Undo" active={false} onMouseDown={keepFocus(() => editor?.chain().focus().undo().run())}>
          <UndoIcon />
        </Tool>
        <Tool label="Redo" active={false} onMouseDown={keepFocus(() => editor?.chain().focus().redo().run())}>
          <RedoIcon />
        </Tool>
      </div>
      <button type="button" className="hw-sm-format-mention"
        onMouseDown={(event) => event.preventDefault()}
        onClick={() => {
          if (!editor) return;
          const { $from } = editor.state.selection;
          const previous = $from.parent.textBetween(Math.max(0, $from.parentOffset - 1), $from.parentOffset, "", "\0");
          editor.chain().focus().insertContent(previous && !/\s/.test(previous) ? " @" : "@").run();
        }}>
        @ Mention
      </button>
    </div>
  );
}

function Tool({
  label,
  active,
  onMouseDown,
  children,
}: {
  label: string;
  active: boolean;
  onMouseDown: (event: MouseEvent) => void;
  children: ReactNode;
}) {
  return (
    <button type="button" className={`hw-sm-tool${active ? " is-active" : ""}`} aria-label={label} aria-pressed={active} title={label} onMouseDown={onMouseDown}>
      {children}
    </button>
  );
}

function BoldIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M4 2.5h5.2a3 3 0 0 1 0 6H4zM4 8.5h6a3 3 0 0 1 0 6H4z" />
    </svg>
  );
}

function ItalicIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M10 2.5H6.5M9.5 13.5H6M9.2 2.5 6.8 13.5" />
    </svg>
  );
}

function UnderlineIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M4.5 2.5v5.2a3.5 3.5 0 0 0 7 0V2.5M3.5 13.5h9" />
    </svg>
  );
}

function ListIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M6 4h7M6 8h7M6 12h7" />
      <circle cx="3.2" cy="4" r="0.7" fill="currentColor" stroke="none" />
      <circle cx="3.2" cy="8" r="0.7" fill="currentColor" stroke="none" />
      <circle cx="3.2" cy="12" r="0.7" fill="currentColor" stroke="none" />
    </svg>
  );
}

function NumberedIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M6.5 4h6.5M6.5 8h6.5M6.5 12h6.5M3 3.2h1.2V6M2.6 8.2h2.1L2.8 10.4h2" />
    </svg>
  );
}

function QuoteIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M6.5 4.5c-2 .4-3 1.6-3 3.2V12h3.2V8.2H5.2M12.5 4.5c-2 .4-3 1.6-3 3.2V12H12.7V8.2h-1.5" />
    </svg>
  );
}

function LinkIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M6.8 9.2 9.2 6.8M6.2 7.2 4.8 8.6a2.2 2.2 0 0 0 3.1 3.1l1.4-1.4M9.8 8.8l1.4-1.4a2.2 2.2 0 0 0-3.1-3.1L6.7 5.7" />
    </svg>
  );
}

function SceneIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <circle cx="3.5" cy="8" r="0.9" fill="currentColor" stroke="none" />
      <circle cx="8" cy="8" r="0.9" fill="currentColor" stroke="none" />
      <circle cx="12.5" cy="8" r="0.9" fill="currentColor" stroke="none" />
    </svg>
  );
}

function UndoIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M4 7.5h6.2a2.8 2.8 0 0 1 0 5.6H7M4 7.5 6.4 5M4 7.5 6.4 10" />
    </svg>
  );
}

function RedoIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M12 7.5H5.8a2.8 2.8 0 0 0 0 5.6H9M12 7.5 9.6 5M12 7.5 9.6 10" />
    </svg>
  );
}
