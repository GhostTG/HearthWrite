import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import type { PromptDTO } from "../../types/home";
import "./weekly-prompt-panel.css";

type WeeklyPromptPanelProps = {
  prompt: PromptDTO;
};

/**
 * Flat 2D poster art — sun above architecture, door seated on a clear landing,
 * steps as crisp graphic blocks (no soft shade / faux-3D).
 */
/** Shared poster art — also used by Evening Desk weekly prompt. */
export function PromptDoorArt() {
  return (
    <svg
      className="hw-weekly-prompt-panel__door"
      viewBox="0 0 262 348"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
      focusable="false"
      preserveAspectRatio="xMaxYMax meet"
      shapeRendering="geometricPrecision"
    >
      {/* Theme tokens — ink/text-rgb adapt per pack; no peach cream plate. */}
      <circle cx="210" cy="48" r="52" fill="var(--hw-cta-ink)" opacity="0.28" />
      <circle cx="148" cy="28" r="3" fill="var(--hw-cta-ink)" opacity="0.5" />
      <circle cx="252" cy="62" r="2" fill="var(--hw-cta-ink)" opacity="0.4" />
      <path
        d="M242 22 l3 1 -2 3 0 3 -3 2 -3-2 0-3 -2-3 z"
        fill="var(--hw-cta-ink)"
        opacity="0.48"
      />

      <path
        d="M10 348
           L10 292 L52 292
           L52 260 L96 260
           L96 232 L140 232
           L140 212 L182 212
           L182 196 L262 196
           L262 348 Z"
        fill="rgba(var(--hw-text-rgb), 0.38)"
      />

      <rect x="182" y="196" width="80" height="22" fill="rgba(var(--hw-text-rgb), 0.2)" />
      <rect x="140" y="212" width="42" height="20" fill="var(--hw-cta-ink)" opacity="0.07" />
      <rect x="96" y="232" width="44" height="28" fill="rgba(var(--hw-text-rgb), 0.16)" />
      <rect x="52" y="260" width="44" height="32" fill="var(--hw-cta-ink)" opacity="0.06" />
      <rect x="10" y="292" width="42" height="56" fill="rgba(var(--hw-text-rgb), 0.14)" />
      <rect x="10" y="332" width="252" height="16" fill="rgba(var(--hw-text-rgb), 0.22)" />

      <path
        d="M10 292 H52 M52 260 H96 M96 232 H140 M140 212 H182 M182 196 H262"
        fill="none"
        stroke="var(--hw-cta-ink)"
        strokeOpacity="0.42"
        strokeWidth="2"
        strokeLinecap="square"
      />
      <path
        d="M52 292 V260 M96 260 V232 M140 232 V212 M182 212 V196"
        fill="none"
        stroke="var(--hw-cta-ink)"
        strokeOpacity="0.28"
        strokeWidth="2"
        strokeLinecap="square"
      />

      <rect x="182" y="192" width="80" height="5" fill="var(--hw-cta-ink)" opacity="0.34" />
      <rect x="186" y="194" width="72" height="2" fill="rgba(var(--hw-text-rgb), 0.25)" />

      <path
        d="M198 196 V108 A30 30 0 0 1 258 108 V196 Z"
        fill="rgba(var(--hw-text-rgb), 0.58)"
      />
      <path
        d="M206 196 V116 A22 22 0 0 1 250 116 V196 Z"
        fill="rgba(var(--hw-text-rgb), 0.78)"
      />
      <path
        d="M206 196 V116 A22 22 0 0 1 250 116"
        fill="none"
        stroke="var(--hw-cta-ink)"
        strokeOpacity="0.38"
        strokeWidth="2"
      />
      <path
        d="M228 132 V168"
        fill="none"
        stroke="var(--hw-cta-ink)"
        strokeOpacity="0.2"
        strokeWidth="1"
      />
      <circle cx="240" cy="148" r="2" fill="var(--hw-cta-ink)" opacity="0.55" />
    </svg>
  );
}

function PromptPanelAccents() {
  return (
    <div className="hw-weekly-prompt-panel__accents" aria-hidden="true">
      <span className="hw-weekly-prompt-panel__corner hw-weekly-prompt-panel__corner--tl" />
      <span className="hw-weekly-prompt-panel__corner hw-weekly-prompt-panel__corner--tr" />
      <span className="hw-weekly-prompt-panel__corner hw-weekly-prompt-panel__corner--bl" />
      <span className="hw-weekly-prompt-panel__corner hw-weekly-prompt-panel__corner--br" />
      <span className="hw-weekly-prompt-panel__dash hw-weekly-prompt-panel__dash--left" />
      <span className="hw-weekly-prompt-panel__dash hw-weekly-prompt-panel__dash--right" />
      <span className="hw-weekly-prompt-panel__dot hw-weekly-prompt-panel__dot--a" />
      <span className="hw-weekly-prompt-panel__dot hw-weekly-prompt-panel__dot--b" />
      <span className="hw-weekly-prompt-panel__dot hw-weekly-prompt-panel__dot--c" />
    </div>
  );
}

export function WeeklyPromptPanel({ prompt }: WeeklyPromptPanelProps) {
  if (!prompt) return null;

  const title = prompt.title || "This week’s invitation";
  const href = prompt.url || "/writing-arena/";
  const excerpt =
    prompt.excerpt || "Write a chapter inspired by the prompt and share it with the community.";

  return (
    <section data-hw-section="home.prompt" className="hw-weekly-prompt-panel" aria-label="Weekly prompt">
      <PromptPanelAccents />
      <div className="hw-weekly-prompt-panel__art" aria-hidden="true">
        <PromptDoorArt />
      </div>
      <div className="hw-weekly-prompt-panel__copy">
        <div className="hw-weekly-prompt-panel__eyebrow-row">
          <span className="hw-weekly-prompt-panel__badge" aria-hidden="true">
            <svg viewBox="0 0 24 24" className="hw-weekly-prompt-panel__badge-icon" focusable="false">
              <path
                d="M6.5 19.5c2.2-1.1 4.6-4.2 6.8-8.4 1.5-2.8 2.5-5.2 3.2-7.1.2-.5.8-.6 1.1-.2.8 1.1 1.6 3.2 1.4 5.2-.3 2.6-1.8 4.8-4 6.2 1.6.2 3 .9 3.8 2.1.3.4 0 1-.5 1-.9 0-2.2-.4-3.4-1.1-1.4.9-3 1.5-4.6 1.5-.8 0-1.5-.1-2-.3-.5-.2-.7-.8-.3-1.2.4-.5 1.1-1 1.9-1.4z"
                fill="currentColor"
              />
            </svg>
          </span>
          <Text variant="label" as="p" className="hw-weekly-prompt-panel__eyebrow">
            Weekly Prompt
          </Text>
        </div>
        <Text variant="title" as="h2" className="hw-weekly-prompt-panel__title">
          {title}
        </Text>
        <span className="hw-weekly-prompt-panel__rule" aria-hidden="true" />
        <Text variant="body" as="p" className="hw-weekly-prompt-panel__excerpt">
          {excerpt}
        </Text>
        <Button href={href} variant="ghost" size="lg" className="hw-weekly-prompt-panel__cta">
          Submit your story
          <Icon name="chevron" />
        </Button>
        <Text variant="meta" as="p" className="hw-weekly-prompt-panel__footer">
          New prompt every Monday.
        </Text>
      </div>
    </section>
  );
}
