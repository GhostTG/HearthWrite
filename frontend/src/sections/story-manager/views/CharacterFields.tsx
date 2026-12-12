type CharacterFieldsProps = {
  attrs: Record<string, string>;
  onChange: (attrs: Record<string, string>) => void;
  compact?: boolean;
};

const fields = [
  { key: "role", label: "Role in story" },
  { key: "pronouns", label: "Pronouns" },
  { key: "age", label: "Age or life stage" },
  { key: "occupation", label: "Occupation" },
  { key: "appearance", label: "Appearance" },
  { key: "personality", label: "Personality" },
  { key: "motivation", label: "Core motivation" },
] as const;

export function CharacterFields({ attrs, onChange, compact = false }: CharacterFieldsProps) {
  return (
    <fieldset className="hw-sm-character-fields">
      {!compact && <legend>Identity &amp; traits</legend>}
      {fields.map(({ key, label }, index) => (
        <label className={`hw-sm-field${index >= 4 ? " hw-sm-character-long" : ""}`} key={key}>
          <span>{label}</span>
          {index >= 4
            ? <textarea rows={2} value={attrs[key] || ""} onChange={(event) => onChange({ ...attrs, [key]: event.target.value })} />
            : <input value={attrs[key] || ""} onChange={(event) => onChange({ ...attrs, [key]: event.target.value })} />}
        </label>
      ))}
    </fieldset>
  );
}
