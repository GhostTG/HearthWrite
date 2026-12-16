import { useEffect, useRef, useState } from "react";

interface Particle {
  x: number;
  y: number;
  vx: number;
  vy: number;
  r: number;
  color: string;
  alpha: number;
  life: number;
  maxLife: number;
  trail: Array<[number, number]>;
}

export interface SprintResult {
  title: string;
  body: string;
  totalWords: number;
  durationSeconds: number;
  avgWpm: number;
  peakWpm: number;
  longestStreak: number;
  wpmSamples: Array<{ sec: number; wpm: number }>;
}

interface FlowSprintCanvasProps {
  durationMinutes: number;
  forwardOnly: boolean;
  onExit: () => void;
  onFinish: (result: SprintResult) => void;
}

const SPRAY_COLORS = ["#e87747", "#c17052", "#b85c3a", "#f0a27a", "#d45d31"];

function cursorFxEnabled(): boolean {
  const scope = document.documentElement.getAttribute("data-hw-cursor-fx") || "activities";
  return scope !== "off" && !window.matchMedia("(prefers-reduced-motion: reduce)").matches;
}

function countWords(text: string): number {
  const t = text.trim();
  return t ? t.split(/\s+/).length : 0;
}

function formatClock(secs: number): string {
  const s = Math.max(0, Math.floor(secs));
  return `${String(Math.floor(s / 60)).padStart(2, "0")}:${String(s % 60).padStart(2, "0")}`;
}

/**
 * Measure the exact (x, y) pixel position of the live textarea caret relative to the well container.
 */
function getCaretOffset(textarea: HTMLTextAreaElement, container: HTMLElement): { x: number; y: number; h: number } {
  const style = window.getComputedStyle(textarea);
  const mirror = document.createElement("div");
  const props = [
    "boxSizing",
    "width",
    "fontFamily",
    "fontSize",
    "fontWeight",
    "fontStyle",
    "letterSpacing",
    "lineHeight",
    "textTransform",
    "wordSpacing",
    "paddingTop",
    "paddingRight",
    "paddingBottom",
    "paddingLeft",
    "borderTopWidth",
    "borderRightWidth",
    "borderBottomWidth",
    "borderLeftWidth",
    "whiteSpace",
    "wordWrap",
    "overflowWrap",
  ] as const;

  mirror.style.position = "fixed";
  mirror.style.visibility = "hidden";
  mirror.style.top = "0";
  mirror.style.left = "-9999px";
  mirror.style.whiteSpace = "pre-wrap";
  mirror.style.wordWrap = "break-word";
  for (const p of props) {
    mirror.style[p] = style[p];
  }

  const selEnd = textarea.selectionEnd ?? textarea.value.length;
  mirror.textContent = textarea.value.slice(0, selEnd);
  const marker = document.createElement("span");
  marker.textContent = "\u200b";
  mirror.appendChild(marker);
  document.body.appendChild(mirror);

  const taRect = textarea.getBoundingClientRect();
  const cRect = container.getBoundingClientRect();
  const x = taRect.left - cRect.left + marker.offsetLeft - textarea.scrollLeft;
  const y = taRect.top - cRect.top + marker.offsetTop - textarea.scrollTop;
  const h = parseFloat(style.lineHeight) || 32;

  document.body.removeChild(mirror);
  return { x, y, h };
}

export function FlowSprintCanvas({ durationMinutes, forwardOnly, onExit, onFinish }: FlowSprintCanvasProps) {
  const totalSeconds = Math.max(60, durationMinutes * 60);
  const [title, setTitle] = useState("Untitled Sprint");
  const [text, setText] = useState("");
  const [secondsLeft, setSecondsLeft] = useState(totalSeconds);
  const [streak, setStreak] = useState(0);
  const [longestStreak, setLongestStreak] = useState(0);
  const [shakeClass, setShakeClass] = useState<"" | "is-jolt" | "is-impact">("");

  const wellRef = useRef<HTMLDivElement | null>(null);
  const textareaRef = useRef<HTMLTextAreaElement | null>(null);
  const canvasRef = useRef<HTMLCanvasElement | null>(null);
  const particlesRef = useRef<Particle[]>([]);
  const rafRef = useRef<number | null>(null);
  const startParticlesRef = useRef<(() => void) | null>(null);
  const lastWordTimeRef = useRef<number>(Date.now());
  const samplesRef = useRef<Array<{ sec: number; wpm: number }>>([{ sec: 0, wpm: 0 }]);
  const textRef = useRef("");
  const longestStreakRef = useRef(0);
  const elapsedRef = useRef(0);

  textRef.current = text;
  longestStreakRef.current = longestStreak;

  const words = countWords(text);
  const elapsed = Math.max(1, totalSeconds - secondsLeft);
  const liveWpm = words > 0 ? Math.round((words / elapsed) * 60) : 0;

  // Focus editor immediately on mount
  useEffect(() => {
    textareaRef.current?.focus();
  }, []);

  // Countdown + WPM sampling every 10s
  useEffect(() => {
    const id = window.setInterval(() => {
      setSecondsLeft((prev) => {
        const next = prev - 1;
        const el = totalSeconds - next;
        elapsedRef.current = el;
        if (el > 0 && (el % 10 === 0 || next <= 0)) {
          const w = countWords(textRef.current);
          const wpmNow = Math.round((w / Math.max(1, el)) * 60);
          samplesRef.current = [...samplesRef.current, { sec: el, wpm: wpmNow }];
        }
        // Reset active typing streak if idle > 5s
        if (Date.now() - lastWordTimeRef.current > 5000) {
          setStreak(0);
        }
        if (next <= 0) {
          window.clearInterval(id);
          finishNow(totalSeconds);
          return 0;
        }
        return next;
      });
    }, 1000);
    return () => window.clearInterval(id);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [totalSeconds]);

  // 60fps HTML5 Canvas live cursor paint-spray loop (zero static stains on page!)
  useEffect(() => {
    const canvas = canvasRef.current;
    const well = wellRef.current;
    if (!canvas || !well) return;

    const resize = () => {
      const rect = well.getBoundingClientRect();
      const dpr = Math.min(2, window.devicePixelRatio || 1);
      canvas.width = Math.max(1, Math.floor(rect.width * dpr));
      canvas.height = Math.max(1, Math.floor(rect.height * dpr));
      const ctx = canvas.getContext("2d");
      if (ctx) ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    };
    resize();
    window.addEventListener("resize", resize);

    const ctx = canvas.getContext("2d");
    const tick = () => {
      rafRef.current = null;
      if (ctx) {
        const rect = well.getBoundingClientRect();
        ctx.clearRect(0, 0, rect.width, rect.height);
        const alive: Particle[] = [];

        for (const p of particlesRef.current) {
          p.life += 1;
          if (p.life >= p.maxLife) continue;
          p.vx *= 0.89;
          p.vy = p.vy * 0.89 + 0.28; // natural gravity arc
          p.x += p.vx;
          p.y += p.vy;
          p.trail.push([p.x, p.y]);
          if (p.trail.length > 5) p.trail.shift();

          const t = 1 - p.life / p.maxLife;
          const curAlpha = p.alpha * t * t;

          // Tapered liquid whip tail flying away from cursor
          if (p.trail.length > 1) {
            const head = p.trail[0];
            ctx.save();
            ctx.strokeStyle = p.color;
            ctx.globalAlpha = curAlpha * 0.65;
            ctx.lineWidth = Math.max(0.7, p.r * 0.8 * t);
            ctx.lineCap = "round";
            ctx.beginPath();
            ctx.moveTo(head[0], head[1]);
            for (let i = 1; i < p.trail.length; i++) {
              ctx.lineTo(p.trail[i][0], p.trail[i][1]);
            }
            ctx.stroke();
            ctx.restore();
          }

          // Velocity-aligned teardrop paint droplet
          const ang = Math.atan2(p.vy, p.vx);
          const rad = Math.max(0.6, p.r * (0.45 + 0.55 * t));
          ctx.save();
          ctx.translate(p.x, p.y);
          ctx.rotate(ang);
          ctx.globalAlpha = curAlpha;
          ctx.fillStyle = p.color;
          ctx.beginPath();
          ctx.moveTo(rad * 1.6, 0);
          ctx.quadraticCurveTo(0, -rad * 0.9, -rad * 1.3, 0);
          ctx.quadraticCurveTo(0, rad * 0.9, rad * 1.6, 0);
          ctx.closePath();
          ctx.fill();
          ctx.restore();

          alive.push(p);
        }
        particlesRef.current = alive;
      }
      if (particlesRef.current.length > 0) startParticlesRef.current?.();
    };

    startParticlesRef.current = () => {
      if (ctx && rafRef.current === null) rafRef.current = window.requestAnimationFrame(tick);
    };
    const motion = window.matchMedia("(prefers-reduced-motion: reduce)");
    const clearParticles = () => {
      particlesRef.current = [];
      if (rafRef.current !== null) window.cancelAnimationFrame(rafRef.current);
      rafRef.current = null;
      const rect = well.getBoundingClientRect();
      ctx?.clearRect(0, 0, rect.width, rect.height);
    };
    const syncCursorFx = () => {
      if (cursorFxEnabled()) return;
      clearParticles();
      setShakeClass("");
    };
    window.addEventListener("hw:cursor-fx-change", syncCursorFx);
    motion.addEventListener("change", syncCursorFx);
    return () => {
      window.removeEventListener("resize", resize);
      window.removeEventListener("hw:cursor-fx-change", syncCursorFx);
      motion.removeEventListener("change", syncCursorFx);
      startParticlesRef.current = null;
      clearParticles();
    };
  }, []);

  function emitFromCursor(kind: "word" | "sentence" | "milestone") {
    if (!cursorFxEnabled() || !startParticlesRef.current) return;
    const ta = textareaRef.current;
    const well = wellRef.current;
    if (!ta || !well) return;
    const { x, y, h } = getCaretOffset(ta, well);
    const count = kind === "milestone" ? 40 : kind === "sentence" ? 26 : 8;
    const speedScale = kind === "milestone" ? 1.35 : kind === "sentence" ? 1.1 : 0.72;

    for (let i = 0; i < count; i++) {
      const startY = y + Math.random() * (h * 0.75);
      const angle = (Math.random() - 0.5) * Math.PI * (kind === "word" ? 0.85 : 1.25) - 0.2;
      const speed = (2.4 + Math.pow(Math.random(), 0.7) * 7.8) * speedScale;
      particlesRef.current.push({
        x,
        y: startY,
        vx: Math.cos(angle) * speed,
        vy: Math.sin(angle) * speed - 1.3,
        r: (kind === "word" ? 1.1 : 1.5) + Math.pow(Math.random(), 1.7) * (kind === "word" ? 2.1 : 3.4),
        color: SPRAY_COLORS[Math.floor(Math.random() * SPRAY_COLORS.length)],
        alpha: 0.75 + Math.random() * 0.25,
        life: 0,
        maxLife: Math.floor((kind === "word" ? 18 : 30) + Math.random() * 14),
        trail: [[x, startY]],
      });
    }
    startParticlesRef.current();
  }

  function triggerShake(level: "is-jolt" | "is-impact") {
    if (!cursorFxEnabled()) return;
    setShakeClass("");
    window.requestAnimationFrame(() => {
      if (cursorFxEnabled()) setShakeClass(level);
    });
  }

  function finishNow(usedSeconds?: number) {
    const dur = Math.max(1, usedSeconds ?? elapsedRef.current);
    const finalWords = countWords(textRef.current);
    const avgWpm = finalWords > 0 ? Math.round((finalWords / dur) * 60) : 0;
    const finalSamples = [
      ...samplesRef.current,
      { sec: dur, wpm: avgWpm },
    ];
    const peakWpm = finalSamples.reduce((m, s) => Math.max(m, s.wpm), avgWpm);
    onFinish({
      title: title.trim() || "Untitled Sprint",
      body: textRef.current,
      totalWords: finalWords,
      durationSeconds: dur,
      avgWpm,
      peakWpm,
      longestStreak: longestStreakRef.current,
      wpmSamples: finalSamples,
    });
  }

  function handleKeyDown(e: React.KeyboardEvent<HTMLTextAreaElement>) {
    if (forwardOnly && (e.key === "Backspace" || e.key === "Delete")) {
      e.preventDefault();
    }
  }

  function handleChange(nextVal: string) {
    const added = nextVal.length > text.length ? nextVal.slice(text.length) : "";
    setText(nextVal);

    if (added.length > 0) {
      const lastChar = added[added.length - 1];
      if (lastChar === "." || lastChar === "!" || lastChar === "?") {
        lastWordTimeRef.current = Date.now();
        setStreak((prev) => {
          const n = prev + 1;
          setLongestStreak((b) => Math.max(b, n));
          emitFromCursor(n > 0 && n % 25 === 0 ? "milestone" : "sentence");
          return n;
        });
        triggerShake("is-impact");
      } else if (lastChar === " " || lastChar === "\n") {
        lastWordTimeRef.current = Date.now();
        setStreak((prev) => {
          const n = prev + 1;
          setLongestStreak((b) => Math.max(b, n));
          if (n > 0 && n % 25 === 0) {
            emitFromCursor("milestone");
            triggerShake("is-impact");
          } else {
            emitFromCursor("word");
            triggerShake("is-jolt");
          }
          return n;
        });
      }
    }
  }

  const pct = Math.min(100, Math.round(((totalSeconds - secondsLeft) / totalSeconds) * 100));

  return (
    <section className="hw-ss-sprint" aria-label="Flow Sprint">
      <div className="hw-ss-sprint__progress">
        <div className="hw-ss-sprint__progress-fill" style={{ width: `${pct}%` }} />
      </div>

      <header className="hw-ss-sprint__hudbar">
        <div className="hw-ss-sprint__left">
          <button type="button" className="hw-ss__btn-clay" onClick={() => finishNow()}>
            ← Finish
          </button>
          <span className="hw-ss-sprint__brand">Flow Sprint</span>
        </div>

        {/* Sleek minimal typographic HUD — zero boxy pills, zero Forward-Only badge */}
        <div className="hw-ss-sprint__stats">
          <span className="hw-ss-sprint__stat">
            <b>{words}</b> <em>words</em>
          </span>
          <span className="hw-ss-sprint__sep" />
          <span className="hw-ss-sprint__stat">
            <b>{liveWpm}</b> <em>wpm</em>
          </span>
          <span className="hw-ss-sprint__sep" />
          <span className="hw-ss-sprint__stat is-accent">
            <b>{streak}</b> <em>streak</em>
          </span>
          <span className="hw-ss-sprint__sep" />
          <span className="hw-ss-sprint__clock">{formatClock(secondsLeft)}</span>
          <button type="button" className="hw-ss__btn-clay" onClick={onExit}>
            Exit
          </button>
        </div>
      </header>

      <div
        ref={wellRef}
        className={`hw-ss-sprint__well ${shakeClass}`}
        onAnimationEnd={() => setShakeClass("")}
      >
        <input
          type="text"
          className="hw-ss-sprint__title"
          value={title}
          onChange={(e) => setTitle(e.target.value)}
          placeholder="Untitled Sprint"
          aria-label="Sprint title"
        />
        <textarea
          ref={textareaRef}
          className="hw-ss-sprint__editor"
          data-hw-sprint-own-fx="1"
          value={text}
          onKeyDown={handleKeyDown}
          onChange={(e) => handleChange(e.target.value)}
          placeholder="Begin writing…"
          spellCheck
        />
        <canvas ref={canvasRef} className="hw-ss-sprint__canvas" aria-hidden="true" />
      </div>
    </section>
  );
}
