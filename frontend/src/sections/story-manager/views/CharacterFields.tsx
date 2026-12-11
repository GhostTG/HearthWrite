type CharacterFieldsProps = {
  attrs: Record<string, string>;
  onChange: (attrs: Record<string, string>) => void;
};

const fields = [
  { key: "role", label: "Role in story" },
  { key: "pronouns", label: "Pronouns" },
  { key: "age", label: "Age or life stage" },
  { key: "occupation", label: "Occupation" },
  { key: "appearance", label: "Appearance" },
  { key: "personality", label: "Personality" },
  { key: "motivation", label: "Motivation" },
] as const;

export function CharacterFields({ attrs, onChange }: CharacterFieldsProps) {
  return (
    <fieldset className="hw-sm-character-fields">
      <legend>Identity and details <span className="hw-sm-meta">(optional)</span></legend>
      {fields.map(({ key, label }) => (
        <label className="hw-sm-field" key={key}>
          <span>{label}</span>
          <input value={attrs[key] || ""} onChange={(event) => onChange({ ...attrs, [key]: event.target.value })} />
        </label>
      ))}
    </fieldset>
  );
}
