import type { ReaderThemeId } from "../../tokens/readerThemeSwatches";

export function currentTheme(): ReaderThemeId {
  const t = document.documentElement.getAttribute("data-hw-palette");
  return t === "ember" || t === "light" || t === "sepia" ? t : "dark";
}

export function applyTheme(t: ReaderThemeId): void {
  const html = document.documentElement;
  html.setAttribute("data-hw-palette", t);
  html.setAttribute("data-hw-scheme", t === "light" || t === "sepia" ? "light" : "dark");
  try {
    window.localStorage.setItem(
      "hw:readerTheme",
      t === "ember" ? "hw-reader-theme-ember" : t === "light" || t === "sepia" ? "hw-reader-theme-light" : "",
    );
    const raw = window.localStorage.getItem("hw:roomReader:v1");
    const st = (raw ? JSON.parse(raw) : {}) || {};
    st.paper = t === "sepia" ? "sepia" : "";
    window.localStorage.setItem("hw:roomReader:v1", JSON.stringify(st));
  } catch {
    /* storage blocked */
  }
}