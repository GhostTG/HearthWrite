"""Drop --e7-* token fork; wire shared h3 imports."""
from pathlib import Path

p = Path(__file__).resolve().parents[1] / "frontend/src/sections/explore/shelf/explore-shelf.css"
text = p.read_text(encoding="utf-8")

header = """/* Explore shelf — layout/chrome only; shelf parts from shared H3 kit. */
@import "../../../shared/h3/h3-tokens.css";
@import "../../../shared/h3/h3-components.css";

html.hw-e7-explore[data-hw-palette],
html.hw-e7-explore[data-hw-palette] body.hw-explore-react-shell {
  background: var(--h3-bg) !important;
  background-image: none !important;
  color: var(--h3-text);
}
html.hw-e7-explore .hw-global-nav [data-hw-theme-mode] {
  display: none !important;
}

"""

# strip old intro through first .hw-explore-app rule
start = text.find(".hw-explore-app")
if start < 0:
    raise SystemExit("anchor missing")
text = text[start:]
text = text.replace("--e7-", "--h3-")
text = text.replace("var(--h3-shade-rgb)", "var(--hw-rp-shade-rgb)")
text = text.replace("var(--h3-lit)", "var(--hw-rp-lit)")

# remove duplicate shelf paint now in h3-components (covers, plank, overlay follow)
remove_blocks = [
    (".hw-e7-cov {", ".hw-e7-pin { display: none;"),
    (".hw-e7-plank {", ".hw-e7-cap { min-width: 0; }"),
]
for a, b in remove_blocks:
    i, j = text.find(a), text.find(b)
    if i >= 0 and j > i:
        text = text[:i] + text[j:]

# root shell uses shared .hw-h3 typography
text = text.replace(".hw-explore-app.hw-e7 {", ".hw-explore-app .hw-h3.hw-e7-page {")
text = text.replace(".hw-explore-app.hw-e7", ".hw-explore-app .hw-h3")

# 144px cloth covers in grid
needle = ".hw-e7-books, .hw-e7-caps {"
if needle in text:
    text = text.replace(
        needle,
        """.hw-e7-books, .hw-e7-caps {
  --grid-cov: 144px;
""",
        1,
    )
    text = text.replace(
        "grid-template-columns: repeat(var(--cols, 8), minmax(0, 1fr));",
        "grid-template-columns: repeat(var(--cols, 8), var(--grid-cov, 144px));",
        1,
    )

# primary search button tokenized
text = text.replace(
    """.hw-e7-btn--pri {
  height: 44px;
  padding: 0 24px;
  color: #fff;
  background: linear-gradient(180deg, var(--h3-b1), var(--h3-b2));
  box-shadow: 0 10px 18px -12px color-mix(in srgb, var(--h3-accent) 80%, transparent);
}""",
    """.hw-e7-btn--pri {
  height: var(--hw-btn-h-pri, 44px);
  padding: 0 var(--hw-btn-pad-x-pri, 24px);
  color: var(--hw-btn-pri-ink);
  background: var(--hw-btn-pri-fill);
  box-shadow: var(--hw-btn-pri-shadow);
  border-radius: var(--hw-btn-radius);
}""",
)

# quiet filter chips
text = text.replace(
    """.hw-e7-chip.is-on {
  color: var(--h3-text);
  background: color-mix(in srgb, var(--h3-text) 10%, transparent);
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--h3-accent) 55%, transparent);
}""",
    """.hw-e7-chip.is-on {
  color: var(--h3-text);
  background: color-mix(in srgb, var(--h3-accent) 14%, transparent);
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--h3-accent) 40%, transparent);
}""",
)

# grain/glow like home
text = text.replace(".hw-e7-glow {", ".hw-e7-page > .glow {")
text = text.replace(".hw-e7-grain {", ".hw-e7-page > .grain {")

p.write_text(header + text, encoding="utf-8")
print("wrote", p, "chars", len(header + text))