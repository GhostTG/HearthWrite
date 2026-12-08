import { useCallback, useState, type ReactNode } from "react";
import { CanvasSurface, TimelineStrip } from "./CanvasSurface";
import { CommandPalette, type CommandItem } from "./CommandPalette";
import { BackIcon, ChevronIcon } from "./desk-icons";
import type { DeskSwatch } from "./desk-swatches";
import { ChipSet, SelectField, SwatchField, TextAreaField, TextField, ToggleField } from "./FieldSet";
import { Inspector, InspectorLinks } from "./Inspector";
import { Pane } from "./Pane";
import { Popover } from "./Popover";
import { Tree, TreePart, TreeRow } from "./TreeRow";

const COMMANDS: CommandItem[] = [
  { id: "ch-1", label: "Chapter one", section: "Chapters" },
  { id: "ch-2", label: "Chapter two", section: "Chapters" },
  { id: "place", label: "Location", section: "Codex" },
  { id: "new-ch", label: "New chapter", section: "Commands" },
];

const MODES = ["Home", "Write", "Outline", "Timeline", "Map"] as const;

function DeskChrome({
  mode,
  focus,
  onFocus,
  children,
}: {
  mode: (typeof MODES)[number];
  focus: boolean;
  onFocus: (next: boolean) => void;
  children: ReactNode;
}) {
  return (
    <div className={`hw-desk${focus ? " is-focus" : ""}`}>
      <header className="topbar">
        <button type="button" className="back">
          <BackIcon />
          Back to overview
        </button>
        <span className="story-name">Story</span>
        <div className="seg" role="tablist" aria-label="Modes">
          {MODES.map((name) => (
            <button key={name} type="button" className={name === mode ? "on" : undefined} aria-selected={name === mode} role="tab">
              {name}
            </button>
          ))}
        </div>
        <CommandPalette label="Search" items={COMMANDS} />
        <span className="sp" />
        <span className="pill">
          <i className="dot" />
          Saved
        </span>
        <button type="button" className="btn sm" aria-pressed={focus} onClick={() => onFocus(!focus)}>
          Focus
        </button>
      </header>
      <div className="desk-body">{children}</div>
    </div>
  );
}

export function WriteDesk() {
  const [focus, setFocus] = useState(false);
  const [rail, setRail] = useState(false);
  const [inspector, setInspector] = useState(false);
  const [summary, setSummary] = useState("");
  const [purpose, setPurpose] = useState("");
  const [notes, setNotes] = useState("");
  const [pop, setPop] = useState(true);
  const closePop = useCallback(() => setPop(false), []);

  return (
    <DeskChrome mode="Write" focus={focus} onFocus={setFocus}>
      <Pane label="Rail" collapsed={rail} onCollapsedChange={setRail}>
        <div className="rail-tabs" role="tablist" aria-label="Rail">
          <button type="button" className="on">Manuscript</button>
          <button type="button">Codex</button>
          <button type="button">Boards</button>
        </div>
        <div className="pane-b">
          <Tree label="Manuscript">
            <TreePart title="Manuscript">
              <TreeRow title="Chapter one" number="1" selected meta="Published" status="published" tabIndex={0} />
              <TreeRow title="Chapter two" number="2" meta="Draft" status="draft" />
            </TreePart>
          </Tree>
          <h3 className="section-label">Codex</h3>
          <Tree label="Codex">
            <TreePart title="Places" count={0} />
          </Tree>
          <p className="empty-note">No codex entries yet</p>
        </div>
      </Pane>
      <section className="canvas" aria-label="Page">
        <div className="canvas-bar">
          <div className="seg" aria-label="Format">
            <button type="button" className="on">Body</button>
            <button type="button" aria-label="Bold">B</button>
            <button type="button" aria-label="Italic">I</button>
            <button type="button">Link</button>
          </div>
        </div>
        <div className="page">
          <div className="measure">
            <h2>Chapter one</h2>
            <p className="prose">
              <span className="selwrap">
                <span className="sel">selection</span>
                <Popover open={pop} title="Add to codex" className="anchor" onClose={closePop}>
                  <span className="row">
                    <button type="button" className="btn sm">Character</button>
                    <button type="button" className="btn sm">Place</button>
                    <button type="button" className="btn sm">Link</button>
                  </span>
                </Popover>
              </span>
            </p>
            <p className="empty-note">Chapter text loads from the manuscript.</p>
          </div>
        </div>
      </section>
      <Pane label="Inspector" side="end" width={300} collapsed={inspector} onCollapsedChange={setInspector}>
        <Inspector
          title="Chapter one"
          badge="Published"
          sections={[
            { id: "summary", title: "Summary", defaultOpen: true, children: <TextAreaField bare label="Summary" value={summary} onChange={setSummary} /> },
            { id: "purpose", title: "Purpose", defaultOpen: true, children: <TextAreaField bare label="Purpose" value={purpose} onChange={setPurpose} /> },
            { id: "notes", title: "Notes", defaultOpen: true, children: <TextAreaField bare label="Notes" value={notes} onChange={setNotes} /> },
            { id: "links", title: "Links", defaultOpen: true, children: <InspectorLinks items={[]} /> },
            { id: "events", title: "Timeline events", defaultOpen: true, children: <InspectorLinks items={[]} /> },
          ]}
        />
      </Pane>
    </DeskChrome>
  );
}

export function MapDesk() {
  const [focus, setFocus] = useState(false);
  const [rail, setRail] = useState(false);
  const [inspector, setInspector] = useState(false);
  const [base, setBase] = useState("sketch");
  const [tool, setTool] = useState("select");
  const [swatch, setSwatch] = useState<DeskSwatch>("accent");
  const [onTimeline, setOnTimeline] = useState(true);
  const [linked, setLinked] = useState("none");

  return (
    <DeskChrome mode="Map" focus={focus} onFocus={setFocus}>
      <Pane label="Rail" collapsed={rail} onCollapsedChange={setRail}>
        <div className="rail-tabs" role="tablist" aria-label="Rail">
          <button type="button">Manuscript</button>
          <button type="button" className="on">Codex</button>
          <button type="button">Boards</button>
        </div>
        <div className="pane-b">
          <h3 className="section-label">Maps</h3>
          <p className="empty-note">No maps yet</p>
          <h3 className="section-label">Unplaced locations</h3>
          <p className="drag-hint">Drag onto the map</p>
          <p className="empty-note">No locations yet</p>
        </div>
      </Pane>
      <CanvasSurface
        label="Map"
        toolbar={
          <>
            <strong>Map</strong>
            <span className="author-only">Author only</span>
            <ChipSet
              label="Map base"
              value={base}
              options={[
                { id: "image", label: "Image" },
                { id: "sketch", label: "Sketch" },
              ]}
              onChange={setBase}
            />
            <ChipSet
              label="Tools"
              value={tool}
              options={[
                { id: "select", label: "Select" },
                { id: "pin", label: "Pin" },
                { id: "region", label: "Region" },
                { id: "label", label: "Label" },
              ]}
              onChange={setTool}
            />
          </>
        }
        footer={<TimelineStrip ticks={[{ at: 0, label: "0" }, { at: 50, label: "50" }, { at: 100, label: "100" }]} />}
      >
        <div className="map-stage">
          {base === "sketch" ? (
            <svg viewBox="0 0 1000 780" preserveAspectRatio="none" role="img" aria-label="Sketch base">
              <rect className="sea" x="0" y="0" width="1000" height="780" />
              <g className="grid">
                {Array.from({ length: 9 }, (_, i) => (
                  <line key={`h${i}`} x1="0" y1={(i + 1) * 78} x2="1000" y2={(i + 1) * 78} />
                ))}
                {Array.from({ length: 11 }, (_, i) => (
                  <line key={`v${i}`} x1={(i + 1) * 80} y1="0" x2={(i + 1) * 80} y2="780" />
                ))}
              </g>
              <path className="land" d="M160 620 L220 180 L420 90 L640 160 L700 420 L520 640 L240 660 Z" />
              <path className="region" d="M430 200 L620 230 L640 400 L460 420 Z" />
            </svg>
          ) : (
            <p className="empty-note">No base image</p>
          )}
          <button type="button" className="pin on sw-accent" style={{ left: "32%", top: "42%" }} aria-label="Pin" />
          <span className="pinlab" style={{ left: "32%", top: "42%" }}>
            Pin
          </span>
        </div>
      </CanvasSurface>
      <Pane label="Inspector" side="end" width={300} collapsed={inspector} onCollapsedChange={setInspector}>
        <Inspector
          title="Pin"
          sections={[
            {
              id: "colour",
              title: "Colour",
              defaultOpen: true,
              children: (
                <>
                  <SwatchField value={swatch} onChange={setSwatch} />
                  <SelectField label="Location" value={linked} onChange={setLinked} options={[{ id: "none", label: "None" }]} />
                </>
              ),
            },
            { id: "when", title: "When", defaultOpen: true, children: <InspectorLinks items={[]} /> },
            { id: "chapters", title: "Chapters", defaultOpen: true, children: <InspectorLinks items={[]} /> },
          ]}
        >
          <ToggleField label="Show on timeline" pressed={onTimeline} onChange={setOnTimeline} />
        </Inspector>
      </Pane>
    </DeskChrome>
  );
}

export function TimelineDesk() {
  const [focus, setFocus] = useState(false);
  const [rail, setRail] = useState(false);
  const [inspector, setInspector] = useState(false);
  const [title, setTitle] = useState("Event");
  const [kind, setKind] = useState("span");
  const [start, setStart] = useState("48");
  const [end, setEnd] = useState("66");
  const [onMap, setOnMap] = useState(false);

  return (
    <DeskChrome mode="Timeline" focus={focus} onFocus={setFocus}>
      <Pane label="Rail" collapsed={rail} onCollapsedChange={setRail}>
        <div className="rail-tabs" role="tablist" aria-label="Rail">
          <button type="button">Manuscript</button>
          <button type="button" className="on">Codex</button>
          <button type="button">Boards</button>
        </div>
        <div className="pane-b">
          <h3 className="section-label">Events</h3>
          <Tree label="Events">
            <TreeRow mark title="Point" meta="12" swatch="info" tabIndex={0} />
            <TreeRow mark title="Event" selected meta="48–66" swatch="accent" />
          </Tree>
        </div>
      </Pane>
      <section className="canvas" aria-label="Timeline">
        <div className="tl-board">
          <div className="tl-axis-row">
            <div />
            <div>
              <div className="tl-chapters">
                <span className="ch-mark" style={{ left: "0%", width: "50%" }}>
                  Chapter one
                </span>
                <span className="ch-mark" style={{ left: "50%", width: "50%" }}>
                  Chapter two
                </span>
              </div>
              <div className="tl-ruler" aria-hidden="true">
                <i className="start" style={{ left: "0%" }}>0</i>
                <i style={{ left: "50%" }}>50</i>
                <i className="end" style={{ left: "100%" }}>100</i>
              </div>
            </div>
          </div>
          <div className="tl-lanes">
            <div className="lane">
              <div className="lane-name">Lane</div>
              <div className="lane-track">
                <span className="ev pt sw-info" style={{ left: "12%" }}>
                  <i />
                  <b>Point</b>
                </span>
                <span className="ev span on sw-accent" style={{ left: "48%", width: "18%" }}>
                  <b>Event</b>
                </span>
              </div>
            </div>
          </div>
        </div>
      </section>
      <Pane label="Inspector" side="end" width={300} collapsed={inspector} onCollapsedChange={setInspector}>
        <Inspector title={title}>
          <TextField label="Title" value={title} onChange={setTitle} />
          <ChipSet
            label="When"
            value={kind}
            options={[
              { id: "point", label: "Point" },
              { id: "span", label: "Span" },
            ]}
            onChange={setKind}
          />
          <div className="when-axes">
            <TextField label="Start" value={start} onChange={setStart} inputMode="numeric" />
            <TextField label="End" value={end} onChange={setEnd} inputMode="numeric" />
          </div>
          <details className="ins-sec" open>
            <summary>
              Chapters
              <ChevronIcon />
            </summary>
            <div className="ins-body">
              <InspectorLinks items={[]} />
            </div>
          </details>
          <ToggleField label="Show on map" pressed={onMap} onChange={setOnMap} />
        </Inspector>
      </Pane>
    </DeskChrome>
  );
}
