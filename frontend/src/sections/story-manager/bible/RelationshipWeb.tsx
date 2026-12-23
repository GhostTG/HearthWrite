import { useMemo, useRef, useState, type PointerEvent } from "react";
import { useDesk } from "../deskContext";
import { kindLabel } from "../format";
import { buildRelationshipGraph } from "./bibleGraph";
import "./bible-tools.css";

export function RelationshipWeb({ onOpenEntity }: { onOpenEntity: (kind: string, id: number) => void }) {
  const desk = useDesk();
  const { entities, links } = desk.payload;
  const [typeFilter, setTypeFilter] = useState("all");
  const [selectedId, setSelectedId] = useState<number>(0);
  const [fromId, setFromId] = useState<number>(0);
  const [toId, setToId] = useState<number>(0);
  const [role, setRole] = useState("");
  const [busy, setBusy] = useState(false);
  const [offsets, setOffsets] = useState<Record<number, { x: number; y: number }>>({});
  const svgRef = useRef<SVGSVGElement>(null);
  const dragRef = useRef<{ id: number; pointerId: number; dx: number; dy: number } | null>(null);

  const graph = useMemo(() => buildRelationshipGraph(entities, links, typeFilter), [entities, links, typeFilter]);
  const positionedNodes = useMemo(
    () => graph.nodes.map((n) => (offsets[n.entity.id] ? { ...n, x: offsets[n.entity.id].x, y: offsets[n.entity.id].y } : n)),
    [graph.nodes, offsets],
  );
  const nodeMap = useMemo(() => new Map(positionedNodes.map((n) => [n.entity.id, n])), [positionedNodes]);
  const selectedNode = selectedId ? nodeMap.get(selectedId) ?? null : null;

  function toSvgPoint(clientX: number, clientY: number) {
    const svg = svgRef.current;
    if (!svg) return null;
    const ctm = svg.getScreenCTM();
    if (ctm) {
      const pt = new DOMPoint(clientX, clientY).matrixTransform(ctm.inverse());
      return { x: pt.x, y: pt.y };
    }
    const rect = svg.getBoundingClientRect();
    if (!rect.width || !rect.height) return null;
    const scale = Math.min(rect.width / 720, rect.height / 460);
    const ox = rect.left + (rect.width - 720 * scale) / 2;
    const oy = rect.top + (rect.height - 460 * scale) / 2;
    return { x: (clientX - ox) / scale, y: (clientY - oy) / scale };
  }

  function startDrag(event: PointerEvent<SVGGElement>, id: number) {
    if (event.button !== 0) return;
    event.stopPropagation();
    setSelectedId(id);
    const node = nodeMap.get(id);
    const startPt = toSvgPoint(event.clientX, event.clientY);
    const dx = node && startPt ? node.x - startPt.x : 0;
    const dy = node && startPt ? node.y - startPt.y : 0;
    dragRef.current = { id, pointerId: event.pointerId, dx, dy };
    event.currentTarget.setPointerCapture(event.pointerId);
  }

  function moveDrag(event: PointerEvent<SVGGElement>) {
    const current = dragRef.current;
    if (!current || current.pointerId !== event.pointerId) return;
    const pt = toSvgPoint(event.clientX, event.clientY);
    if (!pt) return;
    const x = Math.max(36, Math.min(684, pt.x + current.dx));
    const y = Math.max(36, Math.min(424, pt.y + current.dy));
    setOffsets((prev) => ({ ...prev, [current.id]: { x, y } }));
  }

  function endDrag(event: PointerEvent<SVGGElement>) {
    if (dragRef.current?.pointerId === event.pointerId) dragRef.current = null;
  }

  async function addLink() {
    if (!fromId || !toId || fromId === toId || !role.trim() || busy) return;
    setBusy(true);
    try {
      await desk.linkPair("entity", fromId, "entity", toId, role.trim());
      setRole("");
    } catch (err) {
      desk.fail(err);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="hw-sm-web" aria-label="Relationship web">
      <div className="hw-sm-web-bar">
        <div className="seg" role="group" aria-label="Filter graph by type">
          {([
            ["all", "All"],
            ["character", "Characters"],
            ["location", "Places"],
            ["plot_thread", "Threads"],
            ["world_entry", "World"],
          ] as const).map(([id, label]) => (
            <button key={id} type="button" className={typeFilter === id ? "on" : undefined} aria-pressed={typeFilter === id} onClick={() => setTypeFilter(id)}>
              {label}
            </button>
          ))}
        </div>
        {graph.nodes.length >= 2 && (
          <form
            className="hw-sm-web-form"
            onSubmit={(event) => {
              event.preventDefault();
              void addLink();
            }}
          >
            <select aria-label="From entry" value={fromId || ""} onChange={(e) => setFromId(Number(e.target.value))}>
              <option value="" disabled>From…</option>
              {graph.nodes.map((n) => <option key={n.entity.id} value={n.entity.id}>{n.entity.name}</option>)}
            </select>
            <input aria-label="Relationship role" placeholder="Relationship" maxLength={32} value={role} onChange={(e) => setRole(e.target.value)} />
            <select aria-label="To entry" value={toId || ""} onChange={(e) => setToId(Number(e.target.value))}>
              <option value="" disabled>To…</option>
              {graph.nodes.map((n) => <option key={n.entity.id} value={n.entity.id}>{n.entity.name}</option>)}
            </select>
            <button type="submit" className="hw-sm-btn" disabled={busy || !fromId || !toId || fromId === toId || !role.trim()}>
              Connect
            </button>
          </form>
        )}
      </div>

      <div className="hw-sm-web-stage">
        {graph.nodes.length === 0 ? (
          <p className="hw-sm-meta">Add Characters, Places, or Threads to map their relationships.</p>
        ) : (
          <svg ref={svgRef} className="hw-sm-web-svg" viewBox="0 0 720 460" role="img" aria-label="Story relationship web">
            {graph.edges.map((edge) => {
              const a = nodeMap.get(edge.from);
              const b = nodeMap.get(edge.to);
              if (!a || !b) return null;
              const hot = selectedId === edge.from || selectedId === edge.to;
              const mx = (a.x + b.x) / 2;
              const my = (a.y + b.y) / 2;
              return (
                <g key={edge.id} className={hot ? "hw-sm-web-edge is-hot" : "hw-sm-web-edge"}>
                  <line x1={a.x} y1={a.y} x2={b.x} y2={b.y} />
                  <text x={mx} y={my - 5} textAnchor="middle">{edge.role}</text>
                </g>
              );
            })}
            {positionedNodes.map((node) => {
              const isSelected = selectedId === node.entity.id;
              return (
                <g
                  key={node.entity.id}
                  className={`hw-sm-web-node is-${node.entity.entity_type}${isSelected ? " is-selected" : ""}`}
                  transform={`translate(${node.x}, ${node.y})`}
                  tabIndex={0}
                  role="button"
                  aria-label={node.entity.name}
                  onPointerDown={(e) => startDrag(e, node.entity.id)}
                  onPointerMove={moveDrag}
                  onPointerUp={endDrag}
                  onPointerCancel={endDrag}
                  onKeyDown={(e) => {
                    if (e.key === "Enter" || e.key === " ") {
                      e.preventDefault();
                      setSelectedId(node.entity.id);
                    }
                  }}
                >
                  <circle r={isSelected ? 22 : 18} />
                  <text className="hw-sm-web-initial" dy="4" textAnchor="middle">
                    {(node.entity.name || "?").slice(0, 2).toUpperCase()}
                  </text>
                  <text className="hw-sm-web-label" dy="33" textAnchor="middle">
                    {node.entity.name}
                  </text>
                </g>
              );
            })}
          </svg>
        )}

        {selectedNode && (
          <aside className="hw-sm-web-card" aria-label="Selected entry">
            <div>
              <strong>{selectedNode.entity.name}</strong>
              <small>{selectedNode.entity.entity_type === "location" ? "Place" : kindLabel(selectedNode.entity.entity_type)} · {selectedNode.degree} {selectedNode.degree === 1 ? "connection" : "connections"}</small>
              {selectedNode.entity.summary && <p>{selectedNode.entity.summary}</p>}
            </div>
            <button
              type="button"
              className="hw-sm-btn"
              onClick={() => onOpenEntity(selectedNode.entity.entity_type, selectedNode.entity.id)}
            >
              Open dossier
            </button>
          </aside>
        )}
      </div>
    </section>
  );
}
