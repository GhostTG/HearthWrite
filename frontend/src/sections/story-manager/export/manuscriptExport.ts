import { MANUSCRIPT_EXPORT_COLORS } from "../../../tokens/palettes/manuscriptExport";
export type ExportChapter = {
  id: number;
  title: string;
  status: string;
  html: string;
  word_count: number;
};

export type ExportDocument = {
  title: string;
  author: string;
  synopsis: string;
  chapters: ExportChapter[];
};

export type ExportFormat = "md" | "txt" | "html";

function decodeEntities(value: string): string {
  return value
    .replace(/&nbsp;/gi, " ")
    .replace(/&amp;/gi, "&")
    .replace(/&lt;/gi, "<")
    .replace(/&gt;/gi, ">")
    .replace(/&quot;/gi, "\"")
    .replace(/&#39;/gi, "'");
}

function escapeHtml(value: string): string {
  return value
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");
}

export function htmlToMarkdown(html: string): string {
  const md = (html || "")
    .replace(
      /<aside\b[^>]*data-hw-callout="([^"]+)"[^>]*>([\s\S]*?)<\/aside>/gi,
      (_, tone: string, inner: string) => {
        const body = htmlToMarkdown(inner)
          .split("\n")
          .map((line) => (line ? `> ${line}` : ">"))
          .join("\n");
        return `\n\n> **[${tone.toUpperCase()}]**\n${body}\n\n`;
      },
    )
    .replace(
      /<details\b[^>]*class="[^"]*hw-chapter-spoiler[^"]*"[^>]*>([\s\S]*?)<\/details>/gi,
      (_, inner: string) => {
        const sumMatch = inner.match(/<summary[^>]*>([\s\S]*?)<\/summary>/i);
        const label = sumMatch ? decodeEntities(sumMatch[1].replace(/<[^>]+>/g, "")).trim() || "Spoiler" : "Spoiler";
        const rest = inner.replace(/<summary[^>]*>[\s\S]*?<\/summary>/i, "");
        const body = htmlToMarkdown(rest)
          .split("\n")
          .map((line) => (line ? `> ${line}` : ">"))
          .join("\n");
        return `\n\n> **Spoiler — ${label}**\n${body}\n\n`;
      },
    )
    .replace(/<hr[^>]*>/gi, "\n\n***\n\n")
    .replace(/<h2[^>]*>([\s\S]*?)<\/h2>/gi, "\n\n## $1\n\n")
    .replace(/<h3[^>]*>([\s\S]*?)<\/h3>/gi, "\n\n### $1\n\n")
    .replace(/<(strong|b)[^>]*>([\s\S]*?)<\/\1>/gi, "**$2**")
    .replace(/<(em|i)[^>]*>([\s\S]*?)<\/\1>/gi, "*$2*")
    .replace(/<blockquote[^>]*>([\s\S]*?)<\/blockquote>/gi, (_, inner: string) => `\n\n> ${inner.trim()}\n\n`)
    .replace(/<li[^>]*>([\s\S]*?)<\/li>/gi, "\n- $1")
    .replace(/<\/p>/gi, "\n\n")
    .replace(/<br\s*\/?>/gi, "\n")
    .replace(/<[^>]+>/g, "");
  return decodeEntities(md)
    .replace(/[ \t]+\n/g, "\n")
    .replace(/\n{3,}/g, "\n\n")
    .trim();
}

export function htmlToPlain(html: string): string {
  const txt = (html || "")
    .replace(
      /<aside\b[^>]*data-hw-callout="([^"]+)"[^>]*>([\s\S]*?)<\/aside>/gi,
      (_, tone: string, inner: string) => `\n\n[${tone.toUpperCase()}]\n${htmlToPlain(inner)}\n[/${tone.toUpperCase()}]\n\n`,
    )
    .replace(
      /<details\b[^>]*class="[^"]*hw-chapter-spoiler[^"]*"[^>]*>([\s\S]*?)<\/details>/gi,
      (_, inner: string) => {
        const sumMatch = inner.match(/<summary[^>]*>([\s\S]*?)<\/summary>/i);
        const label = sumMatch ? decodeEntities(sumMatch[1].replace(/<[^>]+>/g, "")).trim() || "Spoiler" : "Spoiler";
        const rest = inner.replace(/<summary[^>]*>[\s\S]*?<\/summary>/i, "");
        return `\n\n[SPOILER: ${label}]\n${htmlToPlain(rest)}\n[/SPOILER]\n\n`;
      },
    )
    .replace(/<hr[^>]*>/gi, "\n\n* * *\n\n")
    .replace(/<\/(p|div|h[1-6]|li|blockquote|aside|details|summary)>/gi, "\n\n")
    .replace(/<br\s*\/?>/gi, "\n")
    .replace(/<[^>]+>/g, "");
  return decodeEntities(txt)
    .replace(/[ \t]+\n/g, "\n")
    .replace(/\n{3,}/g, "\n\n")
    .trim();
}

export function compileManuscript(doc: ExportDocument, format: ExportFormat, includeTitlePage = true): string {
  const title = doc.title || "Untitled Story";
  if (format === "md") {
    const parts: string[] = [];
    if (includeTitlePage) {
      parts.push(`# ${title}`);
      if (doc.author) parts.push(`*by ${doc.author}*`);
      if (doc.synopsis) parts.push(doc.synopsis);
      parts.push("---");
    }
    doc.chapters.forEach((ch, idx) => {
      parts.push(`## ${ch.title || `Chapter ${idx + 1}`}`);
      parts.push(htmlToMarkdown(ch.html));
    });
    return parts.filter(Boolean).join("\n\n") + "\n";
  }

  if (format === "txt") {
    const parts: string[] = [];
    if (includeTitlePage) {
      parts.push(title.toUpperCase());
      if (doc.author) parts.push(`by ${doc.author}`);
      if (doc.synopsis) parts.push(doc.synopsis);
      parts.push("========================================");
    }
    doc.chapters.forEach((ch, idx) => {
      parts.push(`${ch.title || `Chapter ${idx + 1}`}\n`);
      parts.push(htmlToPlain(ch.html));
    });
    return parts.filter(Boolean).join("\n\n") + "\n";
  }

  const chapterBlocks = doc.chapters.map((ch, idx) =>
    `<section class="chapter"><h2>${escapeHtml(ch.title || `Chapter ${idx + 1}`)}</h2>${ch.html || ""}</section>`,
  ).join("\n");
  const header = includeTitlePage
    ? `<header class="title-page"><h1>${escapeHtml(title)}</h1>${doc.author ? `<p class="byline">by ${escapeHtml(doc.author)}</p>` : ""}${doc.synopsis ? `<p class="synopsis">${escapeHtml(doc.synopsis)}</p>` : ""}</header>`
    : "";
  return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8" />
<title>${escapeHtml(title)}</title>
<style>
  body { max-width: 42rem; margin: 3rem auto; padding: 0 1.5rem; font: 18px/1.75 Georgia, serif; color: ${MANUSCRIPT_EXPORT_COLORS.body}; }
  .title-page { margin-bottom: 4rem; padding-bottom: 2rem; border-bottom: 1px solid ${MANUSCRIPT_EXPORT_COLORS.titleDivider}; }
  .byline { font-style: italic; color: ${MANUSCRIPT_EXPORT_COLORS.byline}; }
  .chapter { page-break-before: always; margin-top: 3rem; }
  hr { border: 0; text-align: center; margin: 2rem 0; }
  hr::after { content: "* * *"; color: ${MANUSCRIPT_EXPORT_COLORS.sceneBreak}; }
  aside.hw-chapter-callout, details.hw-chapter-spoiler { margin: 1.5rem 0; padding: 1rem 1.25rem; border-left: 3px solid ${MANUSCRIPT_EXPORT_COLORS.titleDivider}; }
  details.hw-chapter-spoiler summary { font-weight: 600; cursor: pointer; }
</style>
</head>
<body>
${header}
${chapterBlocks}
</body>
</html>`;
}

export function safeFilename(title: string, ext: ExportFormat): string {
  const slug = (title || "manuscript")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "")
    .slice(0, 64);
  return `${slug || "manuscript"}.${ext}`;
}
