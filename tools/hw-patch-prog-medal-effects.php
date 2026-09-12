<?php
$path = dirname(__DIR__) . '/wp-content/themes/kadence-child/CSS/HearthWriteProgression.css';
$css = file_get_contents($path);
$start = strpos($css, '/* Circular seal face */');
$end = strpos($css, '@media (prefers-reduced-motion: reduce)');
if ($start === false || $end === false) {
    fwrite(STDERR, "markers not found\n");
    exit(1);
}

$new = <<<'CSS'
/* Circular seal face — shine clipped to medal disc only */
.hw-prog-medal__seal-wrap {
  position: relative;
  width: 76px;
  height: 76px;
  margin-bottom: 0.5rem;
  display: grid;
  place-items: center;
}

.hw-prog-medal__seal,
.hw-prog-medal__hex {
  position: relative;
  z-index: 2;
  width: 76px;
  height: 76px;
  display: grid;
  place-items: center;
  margin: 0;
  border-radius: 50%;
  overflow: hidden;
  isolation: isolate;
  background: radial-gradient(circle at 35% 28%, rgba(48, 34, 24, 0.98), rgba(12, 8, 6, 0.98) 70%);
  box-shadow:
    inset 0 1px 0 rgba(255, 244, 232, 0.1),
    0 0 0 2px rgba(232, 196, 150, 0.14);
  transition: transform 0.28s ease, box-shadow 0.28s ease, filter 0.28s ease;
}

.hw-prog-medal__ring,
.hw-prog-medal__core,
.hw-prog-medal__shine,
.hw-prog-medal__aura,
.hw-prog-medal__blaze,
.hw-prog-medal__flame,
.hw-prog-medal__bolt {
  pointer-events: none;
}

.hw-prog-medal__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  box-shadow: inset 0 0 0 5px rgba(180, 140, 90, 0.45);
  z-index: 1;
}

.hw-prog-medal__core {
  position: relative;
  z-index: 2;
  display: grid;
  place-items: center;
  width: 100%;
  height: 100%;
}

.hw-prog-medal__shine {
  position: absolute;
  top: -20%;
  left: -40%;
  width: 55%;
  height: 140%;
  z-index: 3;
  background: linear-gradient(
    90deg,
    transparent 0%,
    rgba(255, 244, 232, 0) 30%,
    rgba(255, 244, 232, 0.65) 50%,
    rgba(255, 244, 232, 0) 70%,
    transparent 100%
  );
  transform: translateX(-30%) rotate(18deg);
  opacity: 0;
}

.hw-prog-medal__aura {
  position: absolute;
  inset: -18%;
  border-radius: 50%;
  z-index: 0;
  opacity: 0;
  background: radial-gradient(circle, rgba(232, 160, 90, 0.35), transparent 68%);
  filter: blur(2px);
}

.hw-prog-medal.is-earned:hover .hw-prog-medal__seal,
.hw-prog-medal.is-earned:hover .hw-prog-medal__hex {
  transform: scale(1.05);
}

.hw-prog-medal.is-earned:hover .hw-prog-medal__shine {
  opacity: 1;
  animation: hw-prog-shine-sweep 0.85s ease forwards;
}

.hw-prog-medal--bronze .hw-prog-medal__seal,
.hw-prog-medal--bronze .hw-prog-medal__hex {
  color: #d4a574;
  box-shadow:
    inset 0 1px 0 rgba(255, 220, 180, 0.12),
    0 0 0 2px rgba(160, 90, 50, 0.55),
    0 4px 14px rgba(0, 0, 0, 0.35);
}

.hw-prog-medal--bronze .hw-prog-medal__ring {
  box-shadow: inset 0 0 0 5px rgba(160, 90, 50, 0.7);
}

.hw-prog-medal--bronze.is-earned:hover .hw-prog-medal__seal,
.hw-prog-medal--bronze.is-earned:hover .hw-prog-medal__hex {
  box-shadow:
    inset 0 1px 0 rgba(255, 220, 180, 0.18),
    0 0 0 2px rgba(180, 110, 60, 0.75),
    0 0 16px rgba(160, 90, 50, 0.28);
}

.hw-prog-medal--silver .hw-prog-medal__seal,
.hw-prog-medal--silver .hw-prog-medal__hex {
  color: #c8d0dc;
  box-shadow:
    inset 0 1px 0 rgba(240, 248, 255, 0.16),
    0 0 0 2px rgba(150, 165, 185, 0.55),
    0 4px 16px rgba(0, 0, 0, 0.35);
}

.hw-prog-medal--silver .hw-prog-medal__ring {
  box-shadow: inset 0 0 0 5px rgba(150, 165, 185, 0.75);
}

.hw-prog-medal--silver .hw-prog-medal__aura {
  opacity: 0.25;
  background: radial-gradient(circle, rgba(200, 210, 230, 0.28), transparent 68%);
}

.hw-prog-medal--silver.is-earned:hover .hw-prog-medal__seal,
.hw-prog-medal--silver.is-earned:hover .hw-prog-medal__hex {
  box-shadow:
    inset 0 1px 0 rgba(255, 255, 255, 0.22),
    0 0 0 2px rgba(200, 215, 235, 0.85),
    0 0 22px rgba(180, 200, 230, 0.35);
}

.hw-prog-medal--silver.is-earned:hover .hw-prog-medal__shine {
  animation-duration: 0.7s;
}

.hw-prog-medal--gold .hw-prog-medal__seal,
.hw-prog-medal--gold .hw-prog-medal__hex {
  color: #f0c14b;
  box-shadow:
    inset 0 1px 0 rgba(255, 236, 180, 0.2),
    0 0 0 2px rgba(212, 163, 90, 0.7),
    0 0 14px rgba(212, 163, 90, 0.22),
    0 6px 18px rgba(0, 0, 0, 0.38);
}

.hw-prog-medal--gold .hw-prog-medal__ring {
  box-shadow: inset 0 0 0 5px rgba(212, 163, 90, 0.85);
}

.hw-prog-medal--gold .hw-prog-medal__aura {
  opacity: 0.45;
  animation: hw-prog-aura-breathe 3.2s ease-in-out infinite;
}

.hw-prog-medal--gold.is-earned:hover .hw-prog-medal__seal,
.hw-prog-medal--gold.is-earned:hover .hw-prog-medal__hex {
  transform: scale(1.07) rotate(-2deg);
  box-shadow:
    inset 0 1px 0 rgba(255, 244, 200, 0.28),
    0 0 0 2px rgba(240, 193, 75, 0.95),
    0 0 28px rgba(212, 163, 90, 0.45);
}

.hw-prog-medal--gold.is-earned:hover .hw-prog-medal__aura {
  opacity: 0.75;
  animation: none;
}

.hw-prog-medal--ember .hw-prog-medal__seal,
.hw-prog-medal--ember .hw-prog-medal__hex {
  color: #ffb070;
  box-shadow:
    inset 0 1px 0 rgba(255, 200, 140, 0.22),
    0 0 0 2px rgba(249, 115, 22, 0.75),
    0 0 20px rgba(249, 115, 22, 0.35),
    0 8px 22px rgba(0, 0, 0, 0.4);
}

.hw-prog-medal--ember .hw-prog-medal__ring {
  box-shadow:
    inset 0 0 0 5px rgba(249, 115, 22, 0.9),
    inset 0 0 12px rgba(249, 115, 22, 0.2);
  animation: hw-prog-ember-ring 2.6s ease-in-out infinite;
}

.hw-prog-medal--ember .hw-prog-medal__aura {
  opacity: 0.7;
  background: radial-gradient(circle, rgba(249, 115, 22, 0.5), rgba(196, 90, 40, 0.15) 45%, transparent 70%);
  animation: hw-prog-aura-breathe 2.4s ease-in-out infinite;
}

.hw-prog-medal__blaze {
  position: absolute;
  inset: -28% -18% -8%;
  z-index: 1;
  opacity: 0.85;
}

.hw-prog-medal__flame {
  position: absolute;
  bottom: 18%;
  width: 14px;
  height: 22px;
  border-radius: 50% 50% 40% 40%;
  background: linear-gradient(180deg, #ffd090 0%, #f97316 45%, rgba(180, 40, 10, 0) 100%);
  filter: blur(0.4px);
  opacity: 0.55;
  transform-origin: 50% 100%;
  animation: hw-prog-flame-flicker 0.9s ease-in-out infinite;
}

.hw-prog-medal__flame--a { left: 18%; height: 26px; }
.hw-prog-medal__flame--b { left: 44%; width: 16px; height: 30px; opacity: 0.7; animation-delay: 0.18s; animation-duration: 0.75s; }
.hw-prog-medal__flame--c { right: 16%; left: auto; height: 24px; animation-delay: 0.35s; animation-duration: 1.05s; }

.hw-prog-medal__bolt {
  position: absolute;
  top: 4%;
  left: 52%;
  width: 10px;
  height: 28px;
  opacity: 0;
  clip-path: polygon(45% 0%, 70% 0%, 48% 38%, 78% 38%, 28% 100%, 38% 52%, 12% 52%);
  background: linear-gradient(180deg, #fff8e8 0%, #ffe08a 40%, #f97316 100%);
  filter: drop-shadow(0 0 4px rgba(255, 220, 140, 0.9));
  transform: translateX(-50%) scale(0.7);
}

.hw-prog-medal--ember.is-earned:hover .hw-prog-medal__seal,
.hw-prog-medal--ember.is-earned:hover .hw-prog-medal__hex {
  transform: scale(1.09);
  box-shadow:
    inset 0 1px 0 rgba(255, 220, 180, 0.3),
    0 0 0 3px rgba(255, 160, 80, 0.95),
    0 0 36px rgba(249, 115, 22, 0.55),
    0 0 60px rgba(196, 90, 40, 0.25);
}

.hw-prog-medal--ember.is-earned:hover .hw-prog-medal__shine {
  animation: hw-prog-shine-sweep 0.55s ease forwards;
}

.hw-prog-medal--ember.is-earned:hover .hw-prog-medal__aura {
  opacity: 1;
  animation: hw-prog-aura-flare 0.9s ease;
}

.hw-prog-medal--ember.is-earned:hover .hw-prog-medal__flame {
  opacity: 1;
  height: 36px;
  animation-duration: 0.45s;
  filter: blur(0.2px) drop-shadow(0 0 6px rgba(249, 115, 22, 0.8));
}

.hw-prog-medal--ember.is-earned:hover .hw-prog-medal__bolt {
  animation: hw-prog-lightning-strike 0.7s ease-out;
}

.hw-prog-medal.is-locked .hw-prog-medal__seal,
.hw-prog-medal.is-locked .hw-prog-medal__hex {
  color: rgba(232, 196, 150, 0.35);
  background: radial-gradient(circle at 40% 30%, rgba(32, 24, 18, 0.9), rgba(12, 8, 6, 0.96));
  box-shadow:
    inset 0 1px 0 rgba(255, 244, 232, 0.04),
    0 0 0 2px rgba(74, 63, 54, 0.55);
}

.hw-prog-medal.is-locked .hw-prog-medal__ring {
  box-shadow: inset 0 0 0 5px rgba(74, 63, 54, 0.65);
}

.hw-prog-medal.is-locked .hw-prog-medal__shine,
.hw-prog-medal.is-locked .hw-prog-medal__aura,
.hw-prog-medal.is-locked .hw-prog-medal__blaze {
  display: none;
}

.hw-prog-medal.is-progress .hw-prog-medal__seal,
.hw-prog-medal.is-progress .hw-prog-medal__hex {
  color: rgba(232, 196, 150, 0.55);
}

@keyframes hw-prog-shine-sweep {
  0% { opacity: 0; transform: translateX(-40%) rotate(18deg); }
  12% { opacity: 1; }
  100% { opacity: 0; transform: translateX(220%) rotate(18deg); }
}

@keyframes hw-prog-aura-breathe {
  0%, 100% { transform: scale(0.92); opacity: 0.35; }
  50% { transform: scale(1.08); opacity: 0.7; }
}

@keyframes hw-prog-aura-flare {
  0% { transform: scale(0.9); opacity: 0.5; }
  40% { transform: scale(1.25); opacity: 1; }
  100% { transform: scale(1.05); opacity: 0.65; }
}

@keyframes hw-prog-ember-ring {
  0%, 100% {
    box-shadow:
      inset 0 0 0 5px rgba(249, 115, 22, 0.85),
      inset 0 0 10px rgba(249, 115, 22, 0.15);
  }
  50% {
    box-shadow:
      inset 0 0 0 5px rgba(255, 176, 112, 1),
      inset 0 0 18px rgba(249, 115, 22, 0.35);
  }
}

@keyframes hw-prog-flame-flicker {
  0%, 100% { transform: scaleY(1) scaleX(1) translateY(0); opacity: 0.5; }
  35% { transform: scaleY(1.18) scaleX(0.88) translateY(-2px); opacity: 0.85; }
  70% { transform: scaleY(0.92) scaleX(1.08) translateY(1px); opacity: 0.6; }
}

@keyframes hw-prog-lightning-strike {
  0% { opacity: 0; transform: translateX(-50%) scale(0.4) translateY(-8px); }
  12% {
    opacity: 1;
    transform: translateX(-50%) scale(1.05) translateY(0);
    filter: drop-shadow(0 0 8px #fff) drop-shadow(0 0 14px #f97316);
  }
  28% { opacity: 0.15; }
  40% { opacity: 1; filter: drop-shadow(0 0 10px #ffe08a); }
  100% { opacity: 0; transform: translateX(-50%) scale(0.85) translateY(4px); }
}

CSS;

$css = substr($css, 0, $start) . $new . substr($css, $end);

$css = str_replace(
    "  .hw-prog-medal__aura,\n  .hw-prog-medal__ring {",
    "  .hw-prog-medal__aura,\n  .hw-prog-medal__ring,\n  .hw-prog-medal__blaze,\n  .hw-prog-medal__flame,\n  .hw-prog-medal__bolt {",
    $css
);

$css = str_replace(
    ".hw-prog-medal--compact .hw-prog-medal__seal,\n.hw-prog-medal--compact .hw-prog-medal__hex {\n  width: 64px;\n  height: 64px;\n  margin-bottom: 0.35rem;\n}",
    ".hw-prog-medal--compact .hw-prog-medal__seal-wrap {\n  width: 64px;\n  height: 64px;\n  margin-bottom: 0.35rem;\n}\n\n.hw-prog-medal--compact .hw-prog-medal__seal,\n.hw-prog-medal--compact .hw-prog-medal__hex {\n  width: 64px;\n  height: 64px;\n  margin-bottom: 0;\n}",
    $css
);

file_put_contents($path, $css);
echo "Updated {$path}\n";
