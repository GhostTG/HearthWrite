import { ATLAS_PIN_COLORS } from "../../../../tokens/palettes/atlas";
import { useCallback, useEffect, useRef, useState, type PointerEvent } from "react";
import { hexToHsv, hsvToHex, validHexColor } from "./atlasMeasure";

const HUE_SPECTRUM = "linear-gradient(to right, hsl(0 100% 50%), hsl(60 100% 50%), hsl(120 100% 50%), hsl(180 100% 50%), hsl(240 100% 50%), hsl(300 100% 50%), hsl(360 100% 50%))";
const SV_OVERLAY = "linear-gradient(to top, hsl(0 0% 0%), transparent), linear-gradient(to right, hsl(0 0% 100%), transparent)";
const COLOR_DEBOUNCE_MS = 250;

export function ColorWheelPicker({
  value,
  presets,
  onChange,
  onSavePreset,
  onReset,
}: {
  value: string;
  presets: string[];
  onChange: (hex: string) => void;
  onSavePreset?: (hex: string) => void;
  onReset?: () => void;
}) {
  const resolved = validHexColor(value) || ATLAS_PIN_COLORS.normal;
  const [hsv, setHsv] = useState<[number, number, number]>(() => hexToHsv(resolved));
  const [hexDraft, setHexDraft] = useState(resolved);
  const [lastProp, setLastProp] = useState(resolved);
  const [editing, setEditing] = useState(false);
  const padRef = useRef<HTMLDivElement>(null);
  const onChangeRef = useRef(onChange);
  const timerRef = useRef<number>(0);
  const pendingHexRef = useRef<string | null>(null);
  const draggingRef = useRef(false);

  useEffect(() => {
    onChangeRef.current = onChange;
  });

  const flushPending = useCallback(() => {
    if (timerRef.current) {
      window.clearTimeout(timerRef.current);
      timerRef.current = 0;
    }
    const next = pendingHexRef.current;
    pendingHexRef.current = null;
    if (!draggingRef.current) setEditing(false);
    if (next !== null) {
      onChangeRef.current(next);
    }
  }, []);

  const scheduleChange = useCallback((hex: string) => {
    setEditing(true);
    pendingHexRef.current = hex;
    if (timerRef.current) window.clearTimeout(timerRef.current);
    timerRef.current = window.setTimeout(() => {
      timerRef.current = 0;
      const queued = pendingHexRef.current;
      pendingHexRef.current = null;
      if (!draggingRef.current) setEditing(false);
      if (queued !== null) {
        onChangeRef.current(queued);
      }
    }, COLOR_DEBOUNCE_MS);
  }, []);

  const commitImmediate = useCallback((hex: string) => {
    if (timerRef.current) {
      window.clearTimeout(timerRef.current);
      timerRef.current = 0;
    }
    pendingHexRef.current = null;
    setEditing(false);
    onChangeRef.current(hex);
  }, []);

  useEffect(() => () => {
    if (timerRef.current) {
      window.clearTimeout(timerRef.current);
      timerRef.current = 0;
    }
    const queued = pendingHexRef.current;
    if (queued !== null) {
      pendingHexRef.current = null;
      onChangeRef.current(queued);
    }
  }, []);

  if (resolved !== lastProp) {
    setLastProp(resolved);
    if (!editing) {
      setHsv(hexToHsv(resolved));
      setHexDraft(resolved);
    }
  }

  const [h, s, v] = hsv;
  const activeHex = hsvToHex(h, s, v);

  function pickPad(clientX: number, clientY: number) {
    const rect = padRef.current?.getBoundingClientRect();
    if (!rect?.width || !rect.height) return;
    const nextS = Math.max(0, Math.min(1, (clientX - rect.left) / rect.width));
    const nextV = Math.max(0, Math.min(1, 1 - (clientY - rect.top) / rect.height));
    const nextHex = hsvToHex(h, nextS, nextV);
    setHsv([h, nextS, nextV]);
    setHexDraft(nextHex);
    scheduleChange(nextHex);
  }

  function onPadDown(event: PointerEvent<HTMLDivElement>) {
    if (event.button !== 0) return;
    draggingRef.current = true;
    event.currentTarget.setPointerCapture(event.pointerId);
    pickPad(event.clientX, event.clientY);
  }

  function onPadMove(event: PointerEvent<HTMLDivElement>) {
    if (!event.currentTarget.hasPointerCapture(event.pointerId)) return;
    pickPad(event.clientX, event.clientY);
  }

  function onPadUp() {
    if (!draggingRef.current) return;
    draggingRef.current = false;
    flushPending();
  }

  function onHueChange(nextH: number) {
    const nextHex = hsvToHex(nextH, s, v);
    setHsv([nextH, s, v]);
    setHexDraft(nextHex);
    scheduleChange(nextHex);
  }

  function onHexInput(raw: string) {
    setHexDraft(raw);
    const cleaned = validHexColor(raw.startsWith("#") ? raw : `#${raw}`);
    if (cleaned) {
      setHsv(hexToHsv(cleaned));
      scheduleChange(cleaned);
    }
  }

  return (
    <div className="atlas-cp" role="group" aria-label="Custom colour picker">
      <div
        ref={padRef}
        className="atlas-cp-pad"
        role="application"
        aria-label="Saturation and brightness"
        style={{
          backgroundImage: SV_OVERLAY,
          backgroundColor: `hsl(${h} 100% 50%)`,
        }}
        onPointerDown={onPadDown}
        onPointerMove={onPadMove}
        onPointerUp={onPadUp}
        onPointerCancel={onPadUp}
        onLostPointerCapture={onPadUp}
      >
        <span
          className="atlas-cp-thumb"
          style={{
            left: `${Math.round(s * 100)}%`,
            top: `${Math.round((1 - v) * 100)}%`,
            backgroundColor: activeHex,
          }}
        />
      </div>
      <input
        type="range"
        className="atlas-cp-hue"
        aria-label="Hue"
        min={0}
        max={360}
        value={h}
        style={{ background: HUE_SPECTRUM }}
        onChange={(event) => onHueChange(Number(event.target.value))}
        onPointerUp={flushPending}
        onBlur={flushPending}
      />
      <div className="atlas-cp-row">
        <span className="atlas-cp-chip" style={{ backgroundColor: activeHex }} aria-hidden="true" />
        <input
          type="text"
          className="atlas-cp-hex"
          aria-label="Hex colour"
          maxLength={7}
          value={hexDraft}
          onChange={(event) => onHexInput(event.target.value)}
          onBlur={flushPending}
        />
        {onSavePreset && validHexColor(value) ? (
          <button type="button" className="hw-sm-btn" onClick={() => { flushPending(); onSavePreset(activeHex); }}>Save</button>
        ) : null}
        {onReset && validHexColor(value) ? (
          <button type="button" className="hw-sm-btn" onClick={() => {
            if (timerRef.current) { window.clearTimeout(timerRef.current); timerRef.current = 0; }
            pendingHexRef.current = null;
            setEditing(false);
            onReset();
          }}>Reset</button>
        ) : null}
      </div>
      {presets.length > 0 ? (
        <div className="atlas-pin-presets" role="group" aria-label="Saved colour presets">
          {presets.map((hex) => (
            <button
              key={hex}
              type="button"
              className={`atlas-preset-dot${hex.toLowerCase() === activeHex.toLowerCase() ? " is-active" : ""}`}
              aria-label={`Use preset ${hex}`}
              style={{ backgroundColor: hex }}
              onClick={() => {
                setHsv(hexToHsv(hex));
                setHexDraft(hex);
                commitImmediate(hex);
              }}
            />
          ))}
        </div>
      ) : null}
    </div>
  );
}
