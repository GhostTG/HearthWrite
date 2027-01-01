import { useEffect, useRef, useState, type MouseEvent, type ReactNode } from "react";
import type { Editor } from "@tiptap/react";
import type { HighlightTone, TextAlignValue } from "./writing/docExtensions";
import { parseChartItems, type CalloutTone, type InlineFontKey, type TextColorKey } from "./writing/docRichExtensions";

export type ProsePrefs = {
  font: "lora" | "sans" | "display";
  size: number;
  leading: number;
  bookIndent: boolean;
};

type FormatBarProps = {
  editor: Editor | null;
  onLink: () => void;
  onUploadImage?: (file: File) => Promise<void>;
  prosePrefs?: ProsePrefs;
  onProsePrefsChange?: (next: ProsePrefs) => void;
};

type StyleName = "body" | "h1" | "h2" | "h3" | "h4";
type PopoverName = null | "style" | "align" | "font" | "color" | "highlight" | "typo" | "table" | "chart" | "callout" | "symbols" | "more";

const CALLOUT_TONES: Array<{ id: CalloutTone; label: string }> = [
  { id: "system", label: "System box" },
  { id: "lore", label: "Lore note" },
  { id: "letter", label: "Letter" },
  { id: "notice", label: "Notice" },
];

const INLINE_FONTS: Array<{ id: InlineFontKey; label: string }> = [
  { id: "lora", label: "Lora (Serif)" },
  { id: "display", label: "Cormorant (Display)" },
  { id: "sans", label: "DM Sans (Clean)" },
  { id: "mono", label: "Monospace (System)" },
];

const TEXT_COLORS: Array<{ id: TextColorKey; label: string }> = [
  { id: "ember", label: "Ember" },
  { id: "gold", label: "Gold" },
  { id: "sage", label: "Sage" },
  { id: "slate", label: "Slate" },
  { id: "crimson", label: "Crimson" },
  { id: "violet", label: "Violet" },
  { id: "muted", label: "Muted" },
];

const HIGHLIGHT_TONES: Array<{ id: HighlightTone; label: string }> = [
  { id: "amber", label: "Warm amber" },
  { id: "ember", label: "Ember" },
  { id: "sage", label: "Sage" },
  { id: "slate", label: "Slate" },
];

const SYMBOLS = [
  { ch: "—", label: "Em dash" },
  { ch: "–", label: "En dash" },
  { ch: "…", label: "Ellipsis" },
  { ch: "« »", label: "Guillemets" },
  { ch: "§", label: "Section" },
  { ch: "✦", label: "Fleuron" },
];

export function FormatBar({ editor, onLink, onUploadImage, prosePrefs, onProsePrefsChange }: FormatBarProps) {
  const [openMenu, setOpenMenu] = useState<PopoverName>(null);
  const [uploadingImg, setUploadingImg] = useState(false);
  const [chartTitle, setChartTitle] = useState("Character Stats");
  const [chartData, setChartData] = useState("Strength: 42\nAgility: 68\nArcana: 91");
  const [condensed, setCondensed] = useState(false);
  const trackRef = useRef<HTMLDivElement | null>(null);
  const imgInputRef = useRef<HTMLInputElement | null>(null);

  useEffect(() => {
    const host = trackRef.current?.parentElement;
    if (!host || typeof ResizeObserver === "undefined") return undefined;
    const sync = () => {
      setCondensed(host.clientWidth > 0 && host.clientWidth < 760);
    };
    sync();
    const ro = new ResizeObserver(sync);
    ro.observe(host);
    return () => ro.disconnect();
  }, []);
  const style: StyleName = editor?.isActive("heading", { level: 1 })
    ? "h1"
    : editor?.isActive("heading", { level: 2 })
      ? "h2"
      : editor?.isActive("heading", { level: 3 })
        ? "h3"
        : editor?.isActive("heading", { level: 4 })
          ? "h4"
          : "body";

  const activeAlign: TextAlignValue =
    (editor?.getAttributes("paragraph")?.textAlign as TextAlignValue | undefined) ||
    (editor?.getAttributes("heading")?.textAlign as TextAlignValue | undefined) ||
    "left";

  function keepFocus(command: () => void) {
    return (event: MouseEvent) => {
      event.preventDefault();
      command();
    };
  }

  function toggleMenu(name: PopoverName) {
    setOpenMenu((prev) => (prev === name ? null : name));
  }

  function applyStyle(next: StyleName) {
    const chain = editor?.chain().focus();
    if (!chain) return;
    if (next === "h1") chain.setHeading({ level: 1 }).run();
    else if (next === "h2") chain.setHeading({ level: 2 }).run();
    else if (next === "h3") chain.setHeading({ level: 3 }).run();
    else if (next === "h4") chain.setHeading({ level: 4 }).run();
    else chain.setParagraph().run();
    setOpenMenu(null);
  }

  const styleLabels: Record<StyleName, string> = {
    body: "Body",
    h1: "Title",
    h2: "Heading",
    h3: "Subhead",
    h4: "Minor",
  };

  return (
    <div ref={trackRef} className={`hw-sm-toolbar hw-sm-format-track hw-sm-format-track--full${condensed ? " is-condensed" : ""}`} role="group" aria-label="Formatting">
      <div className="hw-sm-tool-group">
        <Tool label="Undo" active={false} onMouseDown={keepFocus(() => editor?.chain().focus().undo().run())}>
          <UndoIcon />
        </Tool>
        <Tool label="Redo" active={false} onMouseDown={keepFocus(() => editor?.chain().focus().redo().run())}>
          <RedoIcon />
        </Tool>
      </div>

      <div className="hw-sm-tool-group">
        <div className="hw-sm-style">
          <button
            type="button"
            aria-haspopup="menu"
            aria-expanded={openMenu === "style"}
            aria-label="Paragraph style"
            onMouseDown={keepFocus(() => toggleMenu("style"))}
          >
            <span className={`hw-sm-style-sample is-${style}`}>{styleLabels[style]}</span>
          </button>
          {openMenu === "style" ? (
            <div className="hw-sm-style-menu" role="menu">
              {(["body", "h1", "h2", "h3", "h4"] as StyleName[]).map((key) => (
                <button
                  key={key}
                  type="button"
                  role="menuitem"
                  className={style === key ? "is-active" : ""}
                  onMouseDown={keepFocus(() => applyStyle(key))}
                >
                  <span className={`hw-sm-style-sample is-${key}`}>{styleLabels[key]}</span>
                </button>
              ))}
            </div>
          ) : null}
        </div>

        {prosePrefs && onProsePrefsChange ? (
          <div className="hw-sm-style hw-sm-typo-pop">
            <button
              type="button"
              className={`hw-sm-tool hw-sm-tool--wide${openMenu === "typo" ? " is-active" : ""}`}
              aria-haspopup="menu"
              aria-expanded={openMenu === "typo"}
              aria-label="Page typography"
              title="Page typography"
              onMouseDown={keepFocus(() => toggleMenu("typo"))}
            >
              Aa
            </button>
            {openMenu === "typo" ? (
              <div className="hw-sm-style-menu hw-sm-typo-menu" role="menu" onMouseDown={(e) => e.stopPropagation()}>
                <div className="hw-sm-typo-row">
                  <span>Font</span>
                  <div className="hw-sm-typo-seg">
                    {([
                      ["lora", "Serif"],
                      ["sans", "Sans"],
                      ["display", "Display"],
                    ] as const).map(([id, label]) => (
                      <button
                        key={id}
                        type="button"
                        className={prosePrefs.font === id ? "is-active" : ""}
                        onMouseDown={keepFocus(() => onProsePrefsChange({ ...prosePrefs, font: id }))}
                      >
                        {label}
                      </button>
                    ))}
                  </div>
                </div>
                <div className="hw-sm-typo-row">
                  <span>Size ({prosePrefs.size}px)</span>
                  <div className="hw-sm-typo-seg">
                    <button
                      type="button"
                      aria-label="Decrease text size"
                      onMouseDown={keepFocus(() => onProsePrefsChange({ ...prosePrefs, size: Math.max(14, prosePrefs.size - 1) }))}
                    >
                      −
                    </button>
                    <button
                      type="button"
                      aria-label="Increase text size"
                      onMouseDown={keepFocus(() => onProsePrefsChange({ ...prosePrefs, size: Math.min(22, prosePrefs.size + 1) }))}
                    >
                      +
                    </button>
                  </div>
                </div>
                <div className="hw-sm-typo-row">
                  <span>Spacing</span>
                  <div className="hw-sm-typo-seg">
                    {[1.45, 1.65, 1.85, 2.1].map((lh) => (
                      <button
                        key={lh}
                        type="button"
                        className={Math.abs(prosePrefs.leading - lh) < 0.05 ? "is-active" : ""}
                        onMouseDown={keepFocus(() => onProsePrefsChange({ ...prosePrefs, leading: lh }))}
                      >
                        {lh}
                      </button>
                    ))}
                  </div>
                </div>
                <label className="hw-sm-typo-check">
                  <input
                    type="checkbox"
                    checked={prosePrefs.bookIndent}
                    onChange={(e) => onProsePrefsChange({ ...prosePrefs, bookIndent: e.target.checked })}
                  />
                  <span>Book first-line indent</span>
                </label>
              </div>
            ) : null}
          </div>
        ) : null}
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
        <Tool label="Strikethrough" active={!!editor?.isActive("strike")} onMouseDown={keepFocus(() => editor?.chain().focus().toggleStrike().run())}>
          <StrikeIcon />
        </Tool>
        <div className="hw-sm-style">
          <Tool label="Highlight" active={!!editor?.isActive("highlight")} onMouseDown={keepFocus(() => toggleMenu("highlight"))}>
            <HighlightIcon />
          </Tool>
          {openMenu === "highlight" ? (
            <div className="hw-sm-style-menu hw-sm-hl-menu" role="menu">
              {HIGHLIGHT_TONES.map((t) => (
                <button
                  key={t.id}
                  type="button"
                  role="menuitem"
                  className="hw-sm-hl-item"
                  onMouseDown={keepFocus(() => {
                    editor?.chain().focus().setDocHighlight(t.id).run();
                    setOpenMenu(null);
                  })}
                >
                  <span className={`hw-sm-hl-swatch is-${t.id}`} aria-hidden="true" />
                  <span>{t.label}</span>
                </button>
              ))}
              <button
                type="button"
                role="menuitem"
                className="hw-sm-hl-item"
                onMouseDown={keepFocus(() => {
                  editor?.chain().focus().unsetDocHighlight().run();
                  setOpenMenu(null);
                })}
              >
                <span>None</span>
              </button>
            </div>
          ) : null}
        </div>
        <Tool
          label="Clear formatting"
          active={false}
          onMouseDown={keepFocus(() => editor?.chain().focus().unsetAllMarks().unsetDocTextAlign().run())}
        >
          <ClearFmtIcon />
        </Tool>
      </div>

      <div className="hw-sm-tool-group">
        <div className="hw-sm-style">
          <Tool label="Alignment" active={openMenu === "align" || activeAlign !== "left"} onMouseDown={keepFocus(() => toggleMenu("align"))}>
            <AlignIcon mode={activeAlign} />
          </Tool>
          {openMenu === "align" ? (
            <div className="hw-sm-style-menu" role="menu">
              {(["left", "center", "right", "justify"] as TextAlignValue[]).map((mode) => (
                <button
                  key={mode}
                  type="button"
                  role="menuitem"
                  className={activeAlign === mode ? "is-active" : ""}
                  onMouseDown={keepFocus(() => {
                    editor?.chain().focus().setDocTextAlign(mode).run();
                    setOpenMenu(null);
                  })}
                >
                  <AlignIcon mode={mode} />
                  <span style={{ textTransform: "capitalize" }}>{mode}</span>
                </button>
              ))}
              <button type="button" role="menuitem" onMouseDown={keepFocus(() => { editor?.chain().focus().indentBlock().run(); setOpenMenu(null); })}>
                <IndentIcon dir="in" />
                <span>Indent</span>
              </button>
              <button type="button" role="menuitem" onMouseDown={keepFocus(() => { editor?.chain().focus().outdentBlock().run(); setOpenMenu(null); })}>
                <IndentIcon dir="out" />
                <span>Outdent</span>
              </button>
            </div>
          ) : null}
        </div>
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
        <div className="hw-sm-style">
          <Tool label="Callout box" active={openMenu === "callout" || !!editor?.isActive("docCallout")} onMouseDown={keepFocus(() => toggleMenu("callout"))}>
            <CalloutIcon />
          </Tool>
          {openMenu === "callout" ? (
            <div className="hw-sm-style-menu" role="menu">
              {CALLOUT_TONES.map((tone) => (
                <button
                  key={tone.id}
                  type="button"
                  role="menuitem"
                  className={editor?.isActive("docCallout", { tone: tone.id }) ? "is-active" : ""}
                  onMouseDown={keepFocus(() => {
                    if (editor?.isActive("docCallout")) {
                      editor.chain().focus().setDocCalloutTone(tone.id).run();
                    } else {
                      editor?.chain().focus().insertDocCallout(tone.id).run();
                    }
                    setOpenMenu(null);
                  })}
                >
                  <span>{tone.label}</span>
                </button>
              ))}
              {editor?.isActive("docCallout") ? (
                <button
                  type="button"
                  role="menuitem"
                  onMouseDown={keepFocus(() => {
                    editor?.chain().focus().unsetDocCallout().run();
                    setOpenMenu(null);
                  })}
                >
                  <span>Remove callout</span>
                </button>
              ) : null}
            </div>
          ) : null}
        </div>
        <Tool
          label="Spoiler block"
          active={!!editor?.isActive("docSpoiler")}
          onMouseDown={keepFocus(() => {
            if (!editor) return;
            if (editor.isActive("docSpoiler")) {
              editor.chain().focus().unsetDocSpoiler().run();
            } else {
              editor.chain().focus().insertDocSpoiler("Spoiler").run();
            }
          })}
        >
          <SpoilerIcon />
        </Tool>
        <Tool label="Link" active={!!editor?.isActive("link")} onMouseDown={keepFocus(onLink)}>
          <LinkIcon />
        </Tool>
        <Tool
          label="Scene break"
          active={false}
          onMouseDown={keepFocus(() => {
            if (!editor) return;
            const ok = editor.chain().focus().setHorizontalRule().run();
            if (!ok) editor.chain().focus().insertContent('<hr class="hw-scene-break"><p></p>').run();
          })}
        >
          <SceneIcon />
        </Tool>
        <div className="hw-sm-style">
          <Tool label="Literary punctuation" active={openMenu === "symbols"} onMouseDown={keepFocus(() => toggleMenu("symbols"))}>
            <span className="hw-sm-tool-txt" aria-hidden="true">—</span>
          </Tool>
          {openMenu === "symbols" ? (
            <div className="hw-sm-style-menu hw-sm-symbol-menu" role="menu">
              {SYMBOLS.map((s) => (
                <button
                  key={s.ch}
                  type="button"
                  role="menuitem"
                  title={s.label}
                  onMouseDown={keepFocus(() => {
                    editor?.chain().focus().insertContent(s.ch).run();
                    setOpenMenu(null);
                  })}
                >
                  <strong>{s.ch}</strong>
                  <span>{s.label}</span>
                </button>
              ))}
            </div>
          ) : null}
        </div>

        <div className="hw-sm-style">
          <button
            type="button"
            className={`hw-sm-tool hw-sm-tool--wide${openMenu === "font" ? " is-active" : ""}`}
            aria-haspopup="menu"
            aria-expanded={openMenu === "font"}
            aria-label="Selection font"
            title="Switch font"
            onMouseDown={keepFocus(() => toggleMenu("font"))}
          >
            Font
          </button>
          {openMenu === "font" ? (
            <div className="hw-sm-style-menu" role="menu">
              <button
                type="button"
                role="menuitem"
                onMouseDown={keepFocus(() => {
                  editor?.chain().focus().unsetDocFont().run();
                  setOpenMenu(null);
                })}
              >
                Default font
              </button>
              {INLINE_FONTS.map((f) => (
                <button
                  key={f.id}
                  type="button"
                  role="menuitem"
                  onMouseDown={keepFocus(() => {
                    editor?.chain().focus().setDocFont(f.id).run();
                    setOpenMenu(null);
                  })}
                >
                  <span data-hw-font={f.id}>{f.label}</span>
                </button>
              ))}
            </div>
          ) : null}
        </div>

        <div className="hw-sm-style">
          <button
            type="button"
            className={`hw-sm-tool${openMenu === "color" ? " is-active" : ""}`}
            aria-haspopup="menu"
            aria-expanded={openMenu === "color"}
            aria-label="Text color"
            title="Text color"
            onMouseDown={keepFocus(() => toggleMenu("color"))}
          >
            <span className="hw-sm-color-a" aria-hidden="true">A<i /></span>
          </button>
          {openMenu === "color" ? (
            <div className="hw-sm-style-menu hw-sm-color-menu" role="menu">
              <button
                type="button"
                role="menuitem"
                onMouseDown={keepFocus(() => {
                  editor?.chain().focus().unsetDocColor().run();
                  setOpenMenu(null);
                })}
              >
                Default ink
              </button>
              {TEXT_COLORS.map((c) => (
                <button
                  key={c.id}
                  type="button"
                  role="menuitem"
                  onMouseDown={keepFocus(() => {
                    editor?.chain().focus().setDocColor(c.id).run();
                    setOpenMenu(null);
                  })}
                >
                  <span className={`hw-sm-color-dot is-${c.id}`} aria-hidden="true" />
                  <span>{c.label}</span>
                </button>
              ))}
            </div>
          ) : null}
        </div>

        {onUploadImage ? (
          <>
            <input
              ref={imgInputRef}
              type="file"
              accept="image/jpeg,image/png,image/webp,image/gif"
              hidden
              onChange={(event) => {
                const file = event.target.files?.[0];
                event.target.value = "";
                if (!file) return;
                setUploadingImg(true);
                void onUploadImage(file).finally(() => setUploadingImg(false));
              }}
            />
            <button
              type="button"
              className="hw-sm-tool"
              disabled={uploadingImg}
              aria-label="Insert image"
              title={uploadingImg ? "Uploading image…" : "Insert image"}
              onMouseDown={(event) => event.preventDefault()}
              onClick={() => imgInputRef.current?.click()}
            >
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                <rect x="3" y="4" width="18" height="16" rx="2" />
                <circle cx="9" cy="10" r="1.6" />
                <path d="m21 16-5-5-6 6-2-2-5 5" />
              </svg>
            </button>
          </>
        ) : null}

        <div className="hw-sm-style">
          <button
            type="button"
            className={`hw-sm-tool${openMenu === "table" ? " is-active" : ""}`}
            aria-haspopup="menu"
            aria-expanded={openMenu === "table"}
            aria-label="Insert or edit table"
            title="Insert or edit table"
            onMouseDown={keepFocus(() => toggleMenu("table"))}
          >
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <rect x="3" y="4" width="18" height="16" rx="2" />
              <line x1="3" y1="10" x2="21" y2="10" />
              <line x1="10" y1="4" x2="10" y2="20" />
            </svg>
          </button>
          {openMenu === "table" ? (
            <div className="hw-sm-style-menu" role="menu">
              <button type="button" role="menuitem" onMouseDown={keepFocus(() => { editor?.chain().focus().insertDocTable({ rows: 3, cols: 3 }).run(); setOpenMenu(null); })}>
                Insert 3×3 table
              </button>
              <button type="button" role="menuitem" onMouseDown={keepFocus(() => { editor?.chain().focus().insertDocTable({ rows: 4, cols: 2 }).run(); setOpenMenu(null); })}>
                Insert 2×4 stat sheet
              </button>
              <button type="button" role="menuitem" onMouseDown={keepFocus(() => { editor?.chain().focus().addDocTableRow().run(); setOpenMenu(null); })}>
                + Add row
              </button>
              <button type="button" role="menuitem" onMouseDown={keepFocus(() => { editor?.chain().focus().deleteDocTable().run(); setOpenMenu(null); })}>
                Delete table
              </button>
            </div>
          ) : null}
        </div>

        <div className="hw-sm-style">
          <button
            type="button"
            className={`hw-sm-tool${openMenu === "chart" ? " is-active" : ""}`}
            aria-haspopup="menu"
            aria-expanded={openMenu === "chart"}
            aria-label="Insert inline chart"
            title="Insert inline chart"
            onMouseDown={keepFocus(() => toggleMenu("chart"))}
          >
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <line x1="6" y1="20" x2="6" y2="12" />
              <line x1="12" y1="20" x2="12" y2="6" />
              <line x1="18" y1="20" x2="18" y2="10" />
            </svg>
          </button>
          {openMenu === "chart" ? (
            <div className="hw-sm-style-menu hw-sm-chart-pop" role="menu" onMouseDown={(e) => e.stopPropagation()}>
              <label className="hw-sm-chart-field">
                <span>Title</span>
                <input value={chartTitle} onChange={(e) => setChartTitle(e.target.value)} />
              </label>
              <label className="hw-sm-chart-field">
                <span>Rows (Label: Value)</span>
                <textarea rows={4} value={chartData} onChange={(e) => setChartData(e.target.value)} />
              </label>
              <button
                type="button"
                className="hw-sm-btn hw-sm-btn--primary"
                onClick={() => {
                  const items = parseChartItems(chartData);
                  if (!items.length) return;
                  editor?.chain().focus().insertDocChart({ title: chartTitle, items }).run();
                  setOpenMenu(null);
                }}
              >
                Insert chart
              </button>
            </div>
          ) : null}
        </div>
      </div>

      {condensed ? (
        <div className="hw-sm-style">
          <Tool label="More tools" active={openMenu === "more"} onMouseDown={keepFocus(() => toggleMenu("more"))}>
            <span className="hw-sm-tool-txt" aria-hidden="true">⋯</span>
          </Tool>
          {openMenu === "more" ? (
            <div className="hw-sm-style-menu" role="menu">
              <button type="button" role="menuitem" onMouseDown={keepFocus(() => { editor?.chain().focus().setHorizontalRule().run(); setOpenMenu(null); })}>
                Scene break
              </button>
              <button type="button" role="menuitem" onMouseDown={keepFocus(() => { editor?.chain().focus().insertDocCallout("system").run(); setOpenMenu(null); })}>
                System box
              </button>
              <button type="button" role="menuitem" onMouseDown={keepFocus(() => { editor?.chain().focus().insertDocSpoiler("Spoiler").run(); setOpenMenu(null); })}>
                Spoiler block
              </button>
              <button type="button" role="menuitem" onMouseDown={keepFocus(() => { editor?.chain().focus().insertDocTable({ rows: 3, cols: 3 }).run(); setOpenMenu(null); })}>
                Insert 3×3 table
              </button>
              <button type="button" role="menuitem" onMouseDown={keepFocus(() => { editor?.chain().focus().unsetAllMarks().unsetDocTextAlign().run(); setOpenMenu(null); })}>
                Clear formatting
              </button>
              {onUploadImage ? (
                <button type="button" role="menuitem" onMouseDown={(e) => e.preventDefault()} onClick={() => { setOpenMenu(null); imgInputRef.current?.click(); }}>
                  Insert image
                </button>
              ) : null}
            </div>
          ) : null}
        </div>
      ) : null}

      <button
        type="button"
        className="hw-sm-format-mention"
        onMouseDown={(event) => event.preventDefault()}
        onClick={() => {
          if (!editor) return;
          const { $from } = editor.state.selection;
          const previous = $from.parent.textBetween(Math.max(0, $from.parentOffset - 1), $from.parentOffset, "", "\0");
          editor.chain().focus().insertContent(previous && !/\s/.test(previous) ? " @" : "@").run();
        }}
      >
        @ Index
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
    <button
      type="button"
      className={`hw-sm-tool${active ? " is-active" : ""}`}
      aria-label={label}
      aria-pressed={active}
      title={label}
      onMouseDown={onMouseDown}
    >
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

function StrikeIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M3 8h10M10.5 4.8c0-1.1-1.1-1.8-2.6-1.8-1.4 0-2.4.7-2.4 1.7 0 .8.6 1.3 1.7 1.6M5.4 11.2c0 1.2 1.2 2 2.8 2 1.6 0 2.7-.8 2.7-1.9 0-.7-.4-1.2-1.2-1.5" />
    </svg>
  );
}

function HighlightIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M9.8 2.8 13.2 6.2 7.2 12.2H3.8V8.8zM3 14h10" />
    </svg>
  );
}

function ClearFmtIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M3.5 3.5h9M8 3.5 6.4 12.5M10.5 9.5l3 3M13.5 9.5l-3 3" />
    </svg>
  );
}

function AlignIcon({ mode }: { mode: TextAlignValue }) {
  if (mode === "center") {
    return (
      <svg viewBox="0 0 16 16" aria-hidden="true">
        <path d="M2.5 4h11M4.5 7h7M2.5 10h11M5 13h6" />
      </svg>
    );
  }
  if (mode === "right") {
    return (
      <svg viewBox="0 0 16 16" aria-hidden="true">
        <path d="M2.5 4h11M5.5 7h8M2.5 10h11M6.5 13h7" />
      </svg>
    );
  }
  if (mode === "justify") {
    return (
      <svg viewBox="0 0 16 16" aria-hidden="true">
        <path d="M2.5 4h11M2.5 7h11M2.5 10h11M2.5 13h11" />
      </svg>
    );
  }
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M2.5 4h11M2.5 7h8M2.5 10h11M2.5 13h7" />
    </svg>
  );
}

function IndentIcon({ dir }: { dir: "in" | "out" }) {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M7 4h6.5M7 8h6.5M7 12h6.5" />
      {dir === "in" ? <path d="M2.5 5.5 5 8l-2.5 2.5" /> : <path d="M5 5.5 2.5 8 5 10.5" />}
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

function CalloutIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <rect x="2.5" y="3" width="11" height="10" rx="1.6" />
      <path d="M5.5 6.5h5M5.5 9.5h3.5" />
    </svg>
  );
}

function SpoilerIcon() {
  return (
    <svg viewBox="0 0 16 16" aria-hidden="true">
      <path d="M2 8s2.3-3.5 6-3.5S14 8 14 8s-2.3 3.5-6 3.5S2 8 2 8Z" />
      <circle cx="8" cy="8" r="1.5" />
      <path d="M3 13 13 3" />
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
