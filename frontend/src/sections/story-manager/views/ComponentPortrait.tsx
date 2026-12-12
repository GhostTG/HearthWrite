import { useEffect, useState } from "react";

export function ComponentPortrait({ name, url, file, onFile }: {
  name: string;
  url?: string;
  file?: File;
  onFile: (file: File) => void;
}) {
  const [preview, setPreview] = useState("");
  useEffect(() => () => {
    if (preview) URL.revokeObjectURL(preview);
  }, [preview]);
  const image = (file && preview) || url;
  const initials = name.trim().split(/\s+/).slice(0, 2).map((part) => Array.from(part)[0]).join("").toLocaleUpperCase();
  return (
    <label className="hw-sm-component-portrait">
      {image ? <img src={image} alt="" /> : <b aria-hidden="true">{initials || "+"}</b>}
      <span>{image ? "Replace portrait" : "Portrait"}</span>
      <input type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => {
        const selected = event.target.files?.[0];
        if (selected) {
          setPreview(URL.createObjectURL(selected));
          onFile(selected);
        }
      }} />
    </label>
  );
}
