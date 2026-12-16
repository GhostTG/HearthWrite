import { ATLAS_PIN_COLORS } from "../../../../tokens/palettes/atlas";
import { useRef, useState, type PointerEvent } from "react";
import { hexToHsv, hsvToHex, validHexColor } from "./atlasMeasure";

const HUE_SPECTRUM = "linear-gradient(to right, hsl(0 100% 50%), hsl(60 100% 50%), hsl(120 100% 50%), hsl(180 100% 50%), hsl(240 100% 50%), hsl(300 100% 50%), hsl(360 100% 50%))";
const SV_OVERLAY = "linear-gradient(to top, hsl(0 0% 0%), transparent), linear-gradient(to right, hsl(0 0% 100%), transparent)";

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
  const padRef = useRef<HTMLDivElement>(null);

  if (resolved !== lastProp) {
    setLastProp(resolved);
    setHsv(hexToHsv(resolved));
    setHexDraft(resolved);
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
    onChange(nextHex);
  }

  function onPadDown(event: PointerEvent<HTMLDivElement>) {
    if (event.button !== 0) return;
    event.currentTarget.setPointerCapture(event.pointerId);
    pickPad(event.clientX, event.clientY);
  }

  function onPadMove(event: PointerEvent<HTMLDivElement>) {
    if (!event.currentTarget.hasPointerCapture(event.pointerId)) return;
    pickPad(event.clientX, event.clientY);
  }

  function onHueChange(nextH: number) {
    const nextHex = hsvToHex(nextH, s, v);
    setHsv([nextH, s, v]);
    setHexDraft(nextHex);
    onChange(nextHex);
  }

  function onHexInput(raw: string) {
    setHexDraft(raw);
    const cleaned = validHexColor(raw.startsWith("#") ? raw : `#${raw}`);
    if (cleaned) {
      setHsv(hexToHsv(cleaned));
      onChange(cleaned);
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
        />
        {onSavePreset && validHexColor(value) ? (
          <button type="button" className="hw-sm-btn" onClick={() => onSavePreset(activeHex)}>Save</button>
        ) : null}
        {onReset && validHexColor(value) ? (
          <button type="button" className="hw-sm-btn" onClick={onReset}>Reset</button>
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
              onClick={() => onChange(hex)}
            />
          ))}
        </div>
      ) : null}
    </div>
  );
}
