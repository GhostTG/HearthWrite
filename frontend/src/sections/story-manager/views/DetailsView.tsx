import { useMemo, useState } from "react";
import { publicationLabel } from "../format";
import type { StoryDetails } from "../types";

type DetailsViewProps = {
  details: StoryDetails;
  publicUrl: string;
  onGenerateCover?: (palette: string) => void;
  onSave: (fields: {
    title: string;
    synopsis: string;
    storyStatus: string;
    contentRating: string;
    warnings: string[];
    genreIds: number[];
    tagIds: number[];
    publication: string;
    confirmPublication: boolean;
    cover: File | null;
    removeCover: boolean;
  }) => void;
};

type PickerChoice = {
  id: string;
  name: string;
  group?: string;
};

type GroupRule = {
  label: string;
  match: RegExp;
};

const GENRE_GROUP_RULES: GroupRule[] = [
  { label: "Fantasy & Magic", match: /fantasy|magic|arcane|myth|fairy|fae|urban|isekai|portal|sword|sorcery|dark fantasy|epic|wuxia|xianxia/i },
  { label: "Sci-Fi & Speculative", match: /sci-?fi|science|cyber|space|mech|post-?apoc|dystop|utop|time|steampunk|solarpunk|alien|future|speculative/i },
  { label: "Progression & GameLit", match: /litrpg|gamelit|progression|cultivat|dungeon|system|tower|level/i },
  { label: "Mystery, Thriller & Horror", match: /mystery|thriller|horror|crime|detective|suspense|noir|gothic|supernatural|paranormal|occult|psycholog/i },
  { label: "Romance & Drama", match: /romance|drama|tragedy|melodrama|relationship|love|harem|yaoi|yuri|bl|gl/i },
  { label: "Action, Adventure & Historical", match: /action|adventure|histor|war|military|pirate|western|martial|survival|comedy|satire|slice of life|cozy|literary|contemporary|school|academy/i },
];

const TAG_GROUP_RULES: GroupRule[] = [
  { label: "Protagonist & Cast", match: /lead|protagonist|mc|hero|anti-?hero|villain|ensemble|found family|mentor|orphan|royal|noble|assassin|mage|knight|monster|non-?human|reincarn|transmigr/i },
  { label: "Magic, Power & Systems", match: /magic|power|system|level|stat|skill|craft|alchem|enchant|cultivat|rune|spell|dungeon|mana|summon|necroman|dragon|class|build|op|weak to strong/i },
  { label: "World & Setting", match: /academy|school|kingdom|empire|city|world|realm|island|space|ship|medieval|victorian|modern|apocal|frontier|guild|tavern|forest|ocean|sea|underground/i },
  { label: "Plot & Pacing", match: /slow burn|fast|mystery|conspiracy|revenge|survival|heist|tournament|war|politic|intrigue|quest|journey|time loop|regression|kingdom building|slice of life|mystery/i },
  { label: "Tone & Themes", match: /cozy|dark|grim|humor|comedy|wholesome|angst|hopeful|bittersweet|philosoph|psycholog|satire|gritty|atmospher|lyrical|fluff|tragic/i },
  { label: "Relationships", match: /romance|friends|enemies|lovers|rivals|family|sibling|found family|platonic|lgbt|queer|queernorm|slowburn|triangle/i },
];

function classifyChoice(name: string, rules: GroupRule[], fallback: string): string {
  for (const rule of rules) {
    if (rule.match.test(name)) return rule.label;
  }
  return fallback;
}

export function DetailsView({ details, publicUrl, onGenerateCover, onSave }: DetailsViewProps) {
  const [title, setTitle] = useState(details.title);
  const [synopsis, setSynopsis] = useState(details.synopsis);
  const [storyStatus, setStoryStatus] = useState(details.story_status);
  const [rating, setRating] = useState(details.content_rating);
  const [warnings, setWarnings] = useState(details.content_warnings);
  const [genres, setGenres] = useState(details.genres.map((term) => term.id));
  const [tags, setTags] = useState(details.tags.map((term) => term.id));
  const [publication, setPublication] = useState(details.publication);
  const [cover, setCover] = useState<File | null>(null);
  const [removeCover, setRemoveCover] = useState(false);
  const [preview, setPreview] = useState(details.cover_url);
  const [customWarning, setCustomWarning] = useState("");
  const [coverPalette, setCoverPalette] = useState("walnut");

  const [prevDetails, setPrevDetails] = useState(details);
  if (details !== prevDetails) {
    setPrevDetails(details);
    setTitle(details.title);
    setSynopsis(details.synopsis);
    setStoryStatus(details.story_status);
    setRating(details.content_rating);
    setWarnings(details.content_warnings);
    setGenres(details.genres.map((term) => term.id));
    setTags(details.tags.map((term) => term.id));
    setPublication(details.publication);
    setPreview(details.cover_url);
    setCover(null);
    setRemoveCover(false);
  }

  const genreChoices = useMemo<PickerChoice[]>(() => {
    const source = details.genre_options.length ? details.genre_options : details.genres;
    return source.map((term) => ({
      id: String(term.id),
      name: term.name,
      group: classifyChoice(term.name, GENRE_GROUP_RULES, "More genres"),
    }));
  }, [details.genre_options, details.genres]);

  const tagChoices = useMemo<PickerChoice[]>(() => {
    const source = details.tag_options.length ? details.tag_options : details.tags;
    return source.map((term) => ({
      id: String(term.id),
      name: term.name,
      group: classifyChoice(term.name, TAG_GROUP_RULES, "General tags"),
    }));
  }, [details.tag_options, details.tags]);

  const warningChoices = useMemo<PickerChoice[]>(() => [
    ...details.warning_presets.map((preset) => ({ id: preset, name: preset })),
    ...warnings
      .filter((warning) => !details.warning_presets.includes(warning))
      .map((warning) => ({ id: warning, name: warning })),
  ], [details.warning_presets, warnings]);

  return (
    <form
      className="hw-sm-details"
      onSubmit={(event) => {
        event.preventDefault();
        const confirmPublication = publication !== details.publication
          ? window.confirm(`Change publication from ${publicationLabel(details.publication)} to ${publicationLabel(publication)}?`)
          : false;
        if (publication !== details.publication && !confirmPublication) return;
        onSave({
          title,
          synopsis,
          storyStatus,
          contentRating: rating,
          warnings,
          genreIds: genres,
          tagIds: tags,
          publication,
          confirmPublication,
          cover,
          removeCover,
        });
      }}
    >
      <section>
        <h2>Story identity</h2>
        <label className="hw-sm-cover-field">
          {preview && !removeCover ? <img src={preview} alt="" /> : <span>Add a cover</span>}
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp"
            aria-label="Replace cover"
            onChange={(event) => {
              const file = event.target.files?.[0] || null;
              setCover(file);
              setRemoveCover(false);
              if (file) setPreview(URL.createObjectURL(file));
            }}
          />
        </label>
        {details.cover_id || preview ? (
          <button
            type="button"
            className="hw-sm-btn"
            onClick={() => {
              setRemoveCover(true);
              setCover(null);
              setPreview("");
            }}
          >
            Remove cover
          </button>
        ) : null}
        {onGenerateCover ? (
          <div className="hw-sm-inline">
            <select aria-label="Cover palette" value={coverPalette} onChange={(event) => setCoverPalette(event.target.value)}>
              <option value="walnut">Walnut</option>
              <option value="ember">Ember</option>
              <option value="moss">Moss</option>
              <option value="indigo">Indigo</option>
              <option value="parchment">Parchment</option>
              <option value="slate">Slate</option>
            </select>
            <button type="button" className="hw-sm-btn" onClick={() => onGenerateCover(coverPalette)}>
              Generate cover
            </button>
          </div>
        ) : null}
        <label className="hw-sm-field">
          <span>Title</span>
          <input value={title} onChange={(event) => setTitle(event.target.value)} required />
        </label>
        <label className="hw-sm-field">
          <span>Description</span>
          <textarea rows={8} value={synopsis} onChange={(event) => setSynopsis(event.target.value)} />
        </label>
        <p className="hw-sm-meta">{synopsis.trim() ? `${synopsis.trim().split(/\s+/).length} words` : "No description yet"}</p>
      </section>

      <section>
        <h2>Discovery</h2>
        <TaxonomyPicker
          legend="Genres"
          searchPlaceholder="Search genres…"
          empty="No genres are available."
          choices={genreChoices}
          selected={genres.map(String)}
          onToggle={(id, checked) => {
            const next = Number(id);
            setGenres((current) => checked ? (current.includes(next) ? current : [...current, next]) : current.filter((item) => item !== next));
          }}
          onClear={() => setGenres([])}
        />
        <TaxonomyPicker
          legend="Tags"
          searchPlaceholder="Search tags…"
          empty="No tags are available."
          choices={tagChoices}
          selected={tags.map(String)}
          onToggle={(id, checked) => {
            const next = Number(id);
            setTags((current) => checked ? (current.includes(next) ? current : [...current, next]) : current.filter((item) => item !== next));
          }}
          onClear={() => setTags([])}
        />
      </section>

      <section>
        <h2>Classification</h2>
        <label className="hw-sm-field">
          <span>Audience</span>
          <select value={rating} onChange={(event) => setRating(event.target.value)}>
            <option value="">Not set</option>
            {details.rating_options.map((option) => (
              <option key={option.slug} value={option.slug}>{option.label}</option>
            ))}
          </select>
        </label>
        <div className="hw-sm-warnings-wrap">
          <TaxonomyPicker
            legend="Content warnings"
            searchPlaceholder={warningChoices.length > 6 ? "Search warnings…" : undefined}
            choices={warningChoices}
            selected={warnings}
            onToggle={(id, checked) => {
              setWarnings((current) => checked ? (current.includes(id) ? current : [...current, id]) : current.filter((item) => item !== id));
            }}
            onClear={() => setWarnings([])}
          />
          <div className="hw-sm-inline">
            <input
              value={customWarning}
              placeholder="Add custom warning…"
              aria-label="Custom warning"
              onChange={(event) => setCustomWarning(event.target.value)}
            />
            <button
              type="button"
              className="hw-sm-btn"
              onClick={() => {
                const next = customWarning.trim();
                if (!next || warnings.includes(next)) return;
                setWarnings((current) => [...current, next]);
                setCustomWarning("");
              }}
            >
              Add warning
            </button>
          </div>
        </div>
      </section>

      <section className="hw-sm-publish">
        <h2>Publication</h2>
        <label className="hw-sm-field">
          <span>Story status</span>
          <select value={storyStatus} onChange={(event) => setStoryStatus(event.target.value)}>
            {storyStatus === "" ? <option value="">Not set</option> : null}
            {details.story_status_options.map((option) => (
              <option key={option.slug} value={option.slug}>{option.label}</option>
            ))}
          </select>
        </label>
        <label className="hw-sm-field">
          <span>Publication</span>
          <select value={publication} onChange={(event) => setPublication(event.target.value)}>
            <option value="draft">Draft</option>
            <option value="publish">Published</option>
            <option value="private">Private</option>
          </select>
        </label>
      </section>

      <div className="hw-sm-inline">
        <button type="submit" className="hw-sm-btn hw-sm-btn--primary">Save details</button>
        {publicUrl ? <a className="hw-sm-btn" href={publicUrl}>View story</a> : null}
      </div>
    </form>
  );
}

function TaxonomyPicker({
  legend,
  searchPlaceholder,
  empty,
  choices,
  selected,
  onToggle,
  onClear,
}: {
  legend: string;
  searchPlaceholder?: string;
  empty?: string;
  choices: PickerChoice[];
  selected: string[];
  onToggle: (id: string, checked: boolean) => void;
  onClear?: () => void;
}) {
  const [query, setQuery] = useState("");
  const [activeGroup, setActiveGroup] = useState("all");
  const selectedSet = useMemo(() => new Set(selected), [selected]);
  const needle = query.trim().toLowerCase();

  const picked = useMemo(
    () => choices.filter((choice) => selectedSet.has(choice.id)),
    [choices, selectedSet],
  );

  const grouped = useMemo(() => {
    const map = new Map<string, PickerChoice[]>();
    for (const choice of choices) {
      const key = choice.group || "";
      const list = map.get(key) || [];
      list.push(choice);
      map.set(key, list);
    }
    return [...map.entries()].filter(([key, list]) => key !== "" && list.length > 0);
  }, [choices]);

  const useGroups = grouped.length >= 2 && choices.length > 8;
  const resolvedGroup = useGroups && activeGroup !== "all" && !grouped.some(([label]) => label === activeGroup)
    ? "all"
    : activeGroup;

  const filteredSections = useMemo(() => {
    if (needle) {
      const matches = choices.filter((choice) => choice.name.toLowerCase().includes(needle));
      return matches.length ? [{ label: "", items: matches }] : [];
    }
    if (!useGroups) {
      return choices.length ? [{ label: "", items: choices }] : [];
    }
    if (resolvedGroup !== "all") {
      const found = grouped.find(([label]) => label === resolvedGroup);
      return found ? [{ label: "", items: found[1] }] : [];
    }
    return grouped.map(([label, items]) => ({ label, items }));
  }, [choices, grouped, needle, resolvedGroup, useGroups]);

  return (
    <fieldset className="hw-sm-picker">
      <div className="hw-sm-picker-head">
        <legend>{legend}</legend>
        <div className="hw-sm-picker-meta">
          <span className={`hw-sm-picker-count${picked.length > 0 ? " has-picks" : ""}`}>
            {picked.length} selected
          </span>
          {picked.length > 0 && onClear ? (
            <button type="button" className="hw-sm-textbtn hw-sm-picker-clear" onClick={onClear}>
              Clear
            </button>
          ) : null}
        </div>
      </div>

      {picked.length > 0 ? (
        <ul className="hw-sm-picker-chips" aria-label={`Selected ${legend.toLowerCase()}`}>
          {picked.map((choice) => (
            <li key={choice.id}>
              <button
                type="button"
                className="hw-sm-picker-chip"
                aria-label={`Remove ${choice.name}`}
                onClick={() => onToggle(choice.id, false)}
              >
                <span>{choice.name}</span>
                <span className="hw-sm-picker-chip-x" aria-hidden="true">×</span>
              </button>
            </li>
          ))}
        </ul>
      ) : null}

      {choices.length === 0 && empty ? (
        <p className="hw-sm-meta">{empty}</p>
      ) : (
        <div className="hw-sm-picker-body">
          {searchPlaceholder ? (
            <div className="hw-sm-picker-search">
              <input
                type="search"
                value={query}
                placeholder={searchPlaceholder}
                aria-label={searchPlaceholder}
                onChange={(event) => setQuery(event.target.value)}
              />
              {query ? (
                <button
                  type="button"
                  className="hw-sm-picker-search-clear"
                  aria-label="Clear search"
                  onClick={() => setQuery("")}
                >
                  ×
                </button>
              ) : null}
            </div>
          ) : null}

          {useGroups && !needle ? (
            <div className="hw-sm-picker-cats" role="tablist" aria-label={`${legend} categories`}>
              <button
                type="button"
                role="tab"
                aria-selected={resolvedGroup === "all"}
                className={resolvedGroup === "all" ? "is-on" : undefined}
                onClick={() => setActiveGroup("all")}
              >
                All <small>{choices.length}</small>
              </button>
              {grouped.map(([label, items]) => {
                const pickedInGroup = items.filter((item) => selectedSet.has(item.id)).length;
                return (
                  <button
                    key={label}
                    type="button"
                    role="tab"
                    aria-selected={resolvedGroup === label}
                    className={resolvedGroup === label ? "is-on" : undefined}
                    onClick={() => setActiveGroup(label)}
                  >
                    {label}
                    <small>{pickedInGroup > 0 ? `${pickedInGroup}/${items.length}` : items.length}</small>
                  </button>
                );
              })}
            </div>
          ) : null}

          {needle && filteredSections.length === 0 ? (
            <p className="hw-sm-meta">Nothing matches “{query.trim()}”.</p>
          ) : (
            <div className="hw-sm-picker-groups">
              {filteredSections.map((section) => (
                <div key={section.label || "all"} className="hw-sm-picker-group">
                  {section.label ? <h3 className="hw-sm-picker-group-label">{section.label}</h3> : null}
                  <div className="hw-sm-picker-pills">
                    {section.items.map((choice) => {
                      const active = selectedSet.has(choice.id);
                      return (
                        <button
                          key={choice.id}
                          type="button"
                          className={`hw-sm-picker-pill${active ? " is-selected" : ""}`}
                          aria-pressed={active}
                          onClick={() => onToggle(choice.id, !active)}
                        >
                          {active ? <span className="hw-sm-picker-check" aria-hidden="true">✓</span> : null}
                          <span>{choice.name}</span>
                        </button>
                      );
                    })}
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}
    </fieldset>
  );
}
