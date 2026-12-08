import { useEffect } from "react";

export function CommunityImageField({
  label,
  hint,
  file,
  onFile,
  disabled,
  square = false,
  existingUrl = "",
}: {
  label: string;
  hint: string;
  file: File | null;
  onFile: (file: File | null) => void;
  disabled?: boolean;
  square?: boolean;
  existingUrl?: string;
}) {
  const preview = file ? URL.createObjectURL(file) : existingUrl;
  useEffect(() => {
    if (!file) return undefined;
    const url = preview;
    return () => {
      URL.revokeObjectURL(url);
    };
  }, [file, preview]);

  return (
    <label className="hw-communities-app__field">
      <span>{label}</span>
      {preview ? (
        <img
          src={preview}
          alt=""
          className={`hw-communities-app__media-preview${square ? " hw-communities-app__media-preview--icon" : ""}`}
        />
      ) : null}
      <input
        type="file"
        accept="image/jpeg,image/png,image/webp,image/gif"
        disabled={disabled}
        onChange={(e) => onFile(e.target.files?.[0] ?? null)}
      />
      <small className="hw-communities-app__field-hint">{hint}</small>
    </label>
  );
}
