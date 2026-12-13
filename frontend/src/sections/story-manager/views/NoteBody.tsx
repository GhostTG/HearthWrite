import { useEffect } from "react";
import { EditorContent, useEditor } from "@tiptap/react";
import StarterKit from "@tiptap/starter-kit";
import { noteHtml } from "./noteHtml";
import "./story-pieces.css";

export type NoteFormat = "B" | "I" | "H2" | "List" | "Quote";

export default function NoteBody({ body, onChange, autoFocus, command }: {
  body: string;
  onChange: (html: string) => void;
  autoFocus?: boolean;
  command?: { format: NoteFormat };
}) {
  const editor = useEditor({
    extensions: [StarterKit.configure({ link: { openOnClick: false } })],
    content: noteHtml(body),
    autofocus: autoFocus,
    editorProps: { attributes: { role: "textbox", "aria-label": "Note body", "aria-multiline": "true" } },
    onUpdate: ({ editor }) => onChange(editor.isEmpty ? "" : editor.getHTML()),
  });
  useEffect(() => {
    const html = noteHtml(body);
    if (!editor || editor.getHTML() === body || editor.getHTML() === html || (editor.isEmpty && !body)) return;
    if (!editor.isFocused) editor.commands.setContent(html, { emitUpdate: false });
  }, [body, editor]);
  useEffect(() => {
    if (!editor || !command) return;
    const chain = editor.chain().focus();
    switch (command.format) {
      case "B": chain.toggleBold().run(); break;
      case "I": chain.toggleItalic().run(); break;
      case "H2": chain.toggleHeading({ level: 2 }).run(); break;
      case "List": chain.toggleBulletList().run(); break;
      case "Quote": chain.toggleBlockquote().run(); break;
    }
  }, [command, editor]);
  return <EditorContent editor={editor} className="hw-sm-note-prose" />;
}
