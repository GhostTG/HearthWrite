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
function PromptDoorArt() {
  return (
    <svg
      className="hw-weekly-prompt-panel__door"
      viewBox="0 0 320 400"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
      focusable="false"
      preserveAspectRatio="xMaxYMax meet"
    >
      {/* Sun — pinned high in the container (may kiss the top edge) */}
      <circle cx="258" cy="18" r="52" fill="rgba(252, 250, 247, 0.3)" />
      <circle cx="198" cy="8" r="3" fill="rgba(252, 250, 247, 0.5)" />
      <circle cx="304" cy="28" r="2.25" fill="rgba(252, 250, 247, 0.4)" />
      <path
        d="M292 4 l3.6 1.1 -2.6 2.8 0.15 3.7 -3.2 1.9 -3.2-1.9 0.15-3.7 -2.6-2.8 z"
        fill="rgba(252, 250, 247, 0.48)"
      />

      {/*
        Stair mass — orthographic poster blocks climbing to a landing.
        Landing top = y:268 (door threshold sits flush here).
        Shifted down so the sun reads clearly above the architecture.
      */}
      <path
        d="M0 400
           L0 352 L48 352
           L48 322 L100 322
           L100 296 L152 296
           L152 278 L198 278
           L198 268 L300 268
           L300 400 Z"
        fill="rgba(33, 27, 22, 0.38)"
      />

      {/* Per-step face bands — flat alternate tones, not gradients */}
      <rect x="198" y="268" width="102" height="28" fill="rgba(33, 27, 22, 0.2)" />
      <rect x="152" y="278" width="46" height="18" fill="rgba(252, 250, 247, 0.07)" />
      <rect x="100" y="296" width="52" height="26" fill="rgba(33, 27, 22, 0.16)" />
      <rect x="48" y="322" width="52" height="30" fill="rgba(252, 250, 247, 0.06)" />
      <rect x="0" y="352" width="48" height="48" fill="rgba(33, 27, 22, 0.14)" />
      <rect x="0" y="378" width="300" height="22" fill="rgba(33, 27, 22, 0.22)" />

      {/* Tread lips — crisp horizontal rules on each step */}
      <path
        d="M0 352 H48 M48 322 H100 M100 296 H152 M152 278 H198 M198 268 H300"
        fill="none"
        stroke="rgba(252, 250, 247, 0.42)"
        strokeWidth="2"
        strokeLinecap="square"
      />
      {/* Riser corners — short vertical ticks so steps read as structure */}
      <path
        d="M48 352 V322 M100 322 V296 M152 296 V278 M198 278 V268"
        fill="none"
        stroke="rgba(252, 250, 247, 0.28)"
        strokeWidth="2"
        strokeLinecap="square"
      />

      {/* Landing platform under the door */}
      <rect x="198" y="264" width="102" height="6" fill="rgba(252, 250, 247, 0.34)" />
      <rect x="202" y="266" width="94" height="2" fill="rgba(33, 27, 22, 0.25)" />

      {/* Door — seated on landing (threshold y=268) */}
      <path
        d="M218 268 V192 A34 34 0 0 1 286 192 V268 Z"
        fill="rgba(33, 27, 22, 0.58)"
      />
      <path
        d="M226 268 V198 A26 26 0 0 1 278 198 V268 Z"
        fill="rgba(20, 16, 13, 0.78)"
      />
      <path
        d="M226 268 V198 A26 26 0 0 1 278 198"
        fill="none"
        stroke="rgba(252, 250, 247, 0.38)"
        strokeWidth="1.75"
      />
      {/* Door panel line + knob */}
      <path
        d="M252 212 V252"
        fill="none"
        stroke="rgba(252, 250, 247, 0.2)"
        strokeWidth="1.25"
      />
      <circle cx="268" cy="232" r="2.75" fill="rgba(252, 250, 247, 0.55)" />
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
