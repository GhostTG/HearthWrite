// svgo config for HearthWrite room assets.  Filters/ids/CSS-var colours MUST survive.
export default {
  multipass: true,
  plugins: [
    { name: 'preset-default', params: { overrides: {
      cleanupIds: false,          // hw-f-* / hw-g-* / scene gradient ids are referenced across inline <svg>s
      removeHiddenElems: false,   // hw-defs sprite is width=0 height=0 on purpose
      removeUselessDefs: false,
      removeViewBox: false,
      convertColors: false,       // keep var(--hw-*) and color-mix(...) untouched
      mergePaths: false,          // never merge across blend-mode / filter groups
      collapseGroups: false,
      removeUnknownsAndDefaults: false
    } } }
  ]
};
