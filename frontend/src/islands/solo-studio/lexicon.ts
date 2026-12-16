/* Procedural Literary Lexicon, Enforced Remix Rules, Crucible Cards & Cut Room Passages */

export interface LexiconAxis {
  axis: string;
  terms: string[];
}

export const DISTILLER_AXES: LexiconAxis[] = [
  {
    axis: "Presence",
    terms: ["Commanding", "Elusive", "Weathered", "Luminous", "Guarded", "Volatile", "Imposing", "Unassuming", "Restless", "Sovereign", "Hollow", "Magnetic", "Austere", "Feral", "Composed", "Spectral"],
  },
  {
    axis: "Undercurrent",
    terms: ["Quiet dread", "Buried devotion", "Restless ambition", "Old guilt", "Dry irony", "Defiant hope", "Simmering spite", "Tender grief", "Wary hunger", "Fatalism", "Fierce loyalty", "Hidden envy", "Cold clarity", "Merciful rage", "Longing", "Quiet pride"],
  },
  {
    axis: "Cadence",
    terms: ["Measured", "Clipped", "Languid", "Staccato", "Tidal", "Relentless", "Halting", "Surgical", "Breathless", "Ceremonial", "Brisk", "Unrushed", "Prowling", "Syncopated", "Heavy", "Fluid"],
  },
  {
    axis: "Fracture",
    terms: ["Split loyalty", "Unspoken debt", "Eroding trust", "Borrowed identity", "Fading authority", "Unfinished vow", "Secret mercy", "Stolen birthright", "Broken silence", "Blind devotion", "Costly truth", "False sanctuary", "Old betrayal", "Fractured pride", "Tainted legacy", "Failing nerve"],
  },
  {
    axis: "Atmosphere",
    terms: ["Salt & iron", "Candlelit hush", "Dust & parchment", "Rain-slick stone", "Kiln warmth", "Cold glass", "Cedar smoke", "Tarnished brass", "Wet wool", "Crushed herbs", "Ash & pine", "Stale ink", "Harbor fog", "Sun-baked clay", "Copper & frost", "Velvet gloom"],
  },
  {
    axis: "Anchor",
    terms: ["Kept promise", "Inherited key", "Marked map", "Single witness", "Unopened letter", "Tended hearth", "Chipped signet", "Folded ledger", "Borrowed coat", "Buried blade", "Faded ribbon", "Stolen compass", "Cracked locket", "Unpaid toll", "Last candle", "Shared scar"],
  },
  {
    axis: "Moral Gravity",
    terms: ["Mercifully Ruthless", "Duty-Bound", "Unforgiving", "Self-Deceiving", "Pragmatic", "Incorruptible", "Calculating", "Self-Sacrificing", "Opportunistic", "Steadfast", "Vindictive", "Penitent", "Detached", "Fiercely Just", "Compromised", "Unburdened"],
  },
  {
    axis: "Voice",
    terms: ["Barbed", "Velvet", "Blunt", "Ornate", "Conspiratorial", "Clinical", "Wry", "Formal", "Hushed", "Sharp-Edged", "Lyrical", "Evasive", "Direct", "Sardonic", "Warm", "Guarded"],
  },
  {
    axis: "Shadow",
    terms: ["Hoarded secrets", "Refusal to yield", "Fear of stillness", "Cruel honesty", "Need to be needed", "Quiet arrogance", "Addiction to control", "Fear of forgiveness", "Cold distance", "Reckless pride", "Borrowed courage", "Martyr complex", "Old resentment", "Suspicion", "Vanity", "Avoidance"],
  },
  {
    axis: "Posture",
    terms: ["Coiled", "Unbothered", "Watchful", "Braced", "Leaning in", "Closed off", "Rooted", "Poised", "Weary", "Defiant", "Alert", "Composed", "Restless", "Regal", "Cautious", "Open"],
  },
  {
    axis: "Currency",
    terms: ["Favors", "Silence", "Information", "Respect", "Time", "Bloodlines", "Precision", "Reputation", "Access", "Leverage", "Devotion", "Endurance", "Mercy", "Fear", "Wit", "Patience"],
  },
  {
    axis: "Threshold",
    terms: ["Point of no return", "Last warning", "First crack", "Quiet ultimatum", "Broken truce", "Open door", "Sealed vault", "Rising tide", "Turning blade", "Final toll", "Sudden thaw", "Falling mask", "Crossed line", "Burning bridge", "Dawn bell", "Empty chair"],
  },
];

export function dealFourTerms(axis: LexiconAxis, usedTerms: Set<string>): string[] {
  const available = axis.terms.filter((t) => !usedTerms.has(t));
  const pool = available.length >= 4 ? [...available] : [...axis.terms];
  for (let i = pool.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [pool[i], pool[j]] = [pool[j], pool[i]];
  }
  return pool.slice(0, 4);
}

/* ============================================================
   REMIX ROOM — ENFORCED CONSTRAINTS
============================================================ */

export interface RemixValidation {
  ok: boolean;
  wordCount: number;
  minWords: number;
  violations: string[];
}

export interface RemixConstraint {
  id: string;
  title: string;
  minWords: number;
  validate: (text: string) => RemixValidation;
}

function countWords(text: string): number {
  const trimmed = text.trim();
  if (!trimmed) return 0;
  return trimmed.split(/\s+/).length;
}

function splitSentences(text: string): string[] {
  return text
    .split(/[.!?]+/)
    .map((s) => s.trim())
    .filter((s) => s.length > 0);
}

export const REMIX_CONSTRAINTS: RemixConstraint[] = [
  {
    id: "no_was_were_max_14",
    title: 'Zero "Was / Were" · Max 14 Words per Sentence',
    minWords: 50,
    validate(text) {
      const wc = countWords(text);
      const violations: string[] = [];
      const wasMatches = text.match(/\b(was|were)\b/gi);
      if (wasMatches && wasMatches.length > 0) {
        violations.push(`Found ${wasMatches.length} forbidden "${wasMatches[0]}"`);
      }
      const longSentences = splitSentences(text).filter((s) => countWords(s) > 14);
      if (longSentences.length > 0) {
        violations.push(`${longSentences.length} sentence(s) exceed 14 words`);
      }
      return { ok: wc >= 50 && violations.length === 0, wordCount: wc, minWords: 50, violations };
    },
  },
  {
    id: "no_ly_adverbs",
    title: 'Zero "-ly" Adverbs · Minimum 60 Words',
    minWords: 60,
    validate(text) {
      const wc = countWords(text);
      const violations: string[] = [];
      const allow = new Set(["only", "early", "family", "holy", "daily", "reply", "apply", "fly", "rely", "ally", "belly", "chilly", "lily", "ugly", "likely"]);
      const matches = (text.match(/\b[a-z]{4,}ly\b/gi) ?? []).filter((w) => !allow.has(w.toLowerCase()));
      if (matches.length > 0) {
        violations.push(`Remove -ly adverb(s): ${matches.slice(0, 3).join(", ")}`);
      }
      return { ok: wc >= 60 && violations.length === 0, wordCount: wc, minWords: 60, violations };
    },
  },
  {
    id: "no_filter_verbs",
    title: 'Zero Filter Verbs ("saw / heard / felt / noticed / seemed")',
    minWords: 55,
    validate(text) {
      const wc = countWords(text);
      const violations: string[] = [];
      const matches = text.match(/\b(saw|heard|felt|noticed|seemed|realized|wondered)\b/gi);
      if (matches && matches.length > 0) {
        violations.push(`Cut filter verb(s): ${Array.from(new Set(matches.map((m) => m.toLowerCase()))).slice(0, 4).join(", ")}`);
      }
      return { ok: wc >= 55 && violations.length === 0, wordCount: wc, minWords: 55, violations };
    },
  },
  {
    id: "dialogue_only",
    title: "Dialogue Only — Every Line Inside Quotes",
    minWords: 45,
    validate(text) {
      const wc = countWords(text);
      const violations: string[] = [];
      const lines = text
        .split(/\n+/)
        .map((l) => l.trim())
        .filter(Boolean);
      const badLines = lines.filter((l) => !/^["“].*["”]$/.test(l));
      if (badLines.length > 0) {
        violations.push(`${badLines.length} line(s) outside quotation marks`);
      }
      return { ok: wc >= 45 && lines.length >= 2 && violations.length === 0, wordCount: wc, minWords: 45, violations };
    },
  },
  {
    id: "short_punchy_10",
    title: "Short Breath — Max 10 Words per Sentence",
    minWords: 50,
    validate(text) {
      const wc = countWords(text);
      const violations: string[] = [];
      const longS = splitSentences(text).filter((s) => countWords(s) > 10);
      if (longS.length > 0) {
        violations.push(`${longS.length} sentence(s) exceed 10 words`);
      }
      return { ok: wc >= 50 && violations.length === 0, wordCount: wc, minWords: 50, violations };
    },
  },
];

/* ============================================================
   CHARACTER CRUCIBLE — RANDOM PRESSURE CARDS
============================================================ */

export const CRUCIBLE_PRESSURES: Array<{ id: string; title: string; constraint: string }> = [
  { id: "stolen_proof", title: "An ally asks them to burn the only proof of someone else’s innocence.", constraint: "Show the decision purely through hands and posture — zero internal monologue." },
  { id: "wrong_name", title: "A stranger greets them warmly by a name they buried ten years ago.", constraint: "They must answer in under twenty words without breaking stride." },
  { id: "unpaid_favor", title: "Their rival arrives bleeding at their threshold and invokes an old debt.", constraint: "Include one ordinary household object that becomes a weapon or bargain." },
  { id: "public_lie", title: "A superior publicly credits them for a triumph they secretly sabotaged.", constraint: "Write the moment they accept or refuse while three witnesses watch." },
  { id: "missing_key", title: "They reach into their coat for a vital keepsake and find a folded note instead.", constraint: "No one else is in the room; build dread using sound and temperature." },
  { id: "forced_toast", title: "They must raise a glass to a treaty they know will ruin their home.", constraint: "Hide their true intention behind polite small talk." },
  { id: "locked_door", title: "Someone they love is on the other side of a door they must keep barred.", constraint: "Every sentence must stay under 14 words." },
  { id: "false_witness", title: "They overhear a child repeating a dangerous rumor they themselves started.", constraint: "End the scene on an unfinished gesture." },
];

/* ============================================================
   THE CUT ROOM — CURATED PASSAGES & TARGET CEILINGS
============================================================ */

export interface CutRoomPassage {
  id: string;
  title: string;
  targetWords: number;
  text: string;
}

export const CUT_ROOM_PASSAGES: CutRoomPassage[] = [
  {
    id: "harbor_ledger",
    title: "The Harbor Ledger",
    targetWords: 68,
    text: "In the dim and quiet back room of the old stone customs house, Julian sat slowly down at the heavy oak desk and began to very carefully inspect the damp, salt-stained shipping ledger that had just been delivered to him by the nervous young harbor courier. He felt a sudden, sharp chill run all the way down his spine as he realized that three entire crates of southern amber had been completely erased from the official manifest in fresh, still-wet black ink. Outside the narrow frosted window, the rain continued to fall steadily onto the slick cobblestones while the distant harbor bell rang out softly through the thick evening fog, warning every sailor that the night tide was already turning.",
  },
  {
    id: "glass_conservatory",
    title: "The Conservatory Key",
    targetWords: 64,
    text: "Elena walked very quietly along the narrow gravel path between the towering iron-framed glass walls of the neglected winter conservatory, trying her absolute best not to make a single crunching sound with the worn heels of her leather boots. She knew with complete certainty that her uncle was still awake somewhere inside the shadowed upper gallery, probably sorting through the locked cedar boxes of old estate deeds that he refused to let anyone else in the entire family touch. In her right pocket, her cold fingers tightened firmly around the small tarnished brass key she had quietly lifted from his coat earlier that very evening.",
  },
  {
    id: "clockmaker_bargain",
    title: "The Clockmaker’s Bargain",
    targetWords: 60,
    text: "Across the cluttered wooden workbench covered in tiny brass gears, fine steel springs, and smudged magnifying lenses, the old clockmaker leaned slowly forward and looked directly into Mara’s tired eyes without blinking once. He told her in a low, gravelly whisper that repairing the broken silver pocket watch would not cost her a single silver coin, because money was something he no longer had any real use for in this city. Instead, he wanted her to promise that she would deliver a single sealed wax envelope to the night watchman stationed at the northern bridge before the cathedral tower struck midnight.",
  },
];
