from pathlib import Path

src = Path("frontend/src/sections/home/h3/home-h3.css.bak")
if not src.exists():
    src = Path("frontend/src/sections/home/h3/home-h3.css")
    src.write_text(src.read_text(encoding="utf-8"), encoding="utf-8")
    bak = Path("frontend/src/sections/home/h3/home-h3.css.bak")
    if not bak.exists():
        import shutil

        shutil.copy(src, bak)
    src = bak

lines = src.read_text(encoding="utf-8").splitlines(keepends=True)
home_only = set(range(53, 107))
token_block = lines[7:52]

tokens_out = "/* H3 kit: --h3-* aliases of reader palette (--hw-rp-*). */\n" + "".join(token_block)
tokens_out += """
html[data-hw-palette="ember"],
html[data-hw-palette="light"],
html[data-hw-palette="sepia"],
html[data-hw-palette="dark"] {
  --h3-shade-rgb: var(--hw-rp-shade-rgb);
  --h3-lit: var(--hw-rp-lit);
}
"""

components = ["/* H3 shared components (shelf, controls, spines). */\n"]
for i, line in enumerate(lines):
    if i < 7:
        continue
    if 7 <= i < 52:
        continue
    if i in home_only:
        continue
    components.append(line)

comp_text = "".join(components)
repl = [
    (
        "color:#fff;background:linear-gradient(180deg,var(--h3-b1),var(--h3-b2))",
        "color:var(--hw-btn-pri-ink);background:var(--hw-btn-pri-fill)",
    ),
    (
        "box-shadow:0 8px 20px -10px color-mix(in srgb,var(--h3-accent) 80%,transparent),inset 0 1px 0 rgba(255,255,255,.18)",
        "box-shadow:var(--hw-btn-pri-shadow)",
    ),
    (
        "height:42px;padding:0 18px;border-radius:999px",
        "height:var(--hw-btn-h);padding:0 var(--hw-btn-pad-x);border-radius:var(--hw-btn-radius)",
    ),
    ("height:48px;padding:0 26px", "height:var(--hw-btn-h-pri);padding:0 var(--hw-btn-pad-x-pri)"),
    ("color:#fff4e8", "color:var(--hw-rp-ov-text)"),
    ("background:#3a2a20", "background:var(--hw-rp-cover-blank)"),
    ("border-radius:2px 4px 4px 2px", "border-radius:var(--hw-r-cover)"),
    (
        "color:#fff;background:linear-gradient(180deg,#c17052,#b85c3a)",
        "color:var(--hw-rp-on-accent);background:linear-gradient(180deg,var(--hw-rp-ov-cta-1),var(--hw-rp-ov-cta-2))",
    ),
    ("box-shadow: 0 0 0 1.5px #fff", "box-shadow: 0 0 0 1.5px var(--hw-rp-theme-dot-ring)"),
    ("box-shadow: 0 0 0 1.5px #fff;", "box-shadow: 0 0 0 1.5px var(--hw-rp-theme-dot-ring);"),
    (".hw-h3 .ini", ".hw-h3 .ini"),
]
for a, b in repl:
    comp_text = comp_text.replace(a, b)
comp_text = comp_text.replace(
    "color:#fff;background:linear-gradient(160deg,var(--h3-b1),var(--h3-b2))",
    "color:var(--hw-rp-on-accent);background:linear-gradient(160deg,var(--h3-b1),var(--h3-b2))",
)
comp_text = comp_text.replace("color: #fff4e8;", "color: var(--hw-rp-ov-text);")

Path("frontend/src/shared/h3/h3-tokens.css").write_text(tokens_out, encoding="utf-8")
Path("frontend/src/shared/h3/h3-components.css").write_text(comp_text, encoding="utf-8")

home_layout = "".join(lines[53:107]) + "".join(lines[656:745])
home_out = """/* H3 Home + Collections shell: nav chrome and hero layout overrides. */
@import "../../../shared/h3/h3-tokens.css";
@import "../../../shared/h3/h3-components.css";
""" + home_layout
Path("frontend/src/sections/home/h3/home-h3.css").write_text(home_out, encoding="utf-8")
print("done")