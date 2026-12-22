import { useState } from "react";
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

  const genreChoices = details.genre_options.length ? details.genre_options : details.genres;
  const tagChoices = details.tag_options.length ? details.tag_options : details.tags;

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
        <ChoiceList
          legend="Genres"
          empty="No genres are available."
          choices={genreChoices.map((term) => ({ id: String(term.id), name: term.name }))}
          selected={genres.map(String)}
          onToggle={(id, checked) => {
            const next = Number(id);
            setGenres((current) => checked ? [...current, next] : current.filter((item) => item !== next));
          }}
        />
        <ChoiceList
          legend="Tags"
          searchLabel="Search tags"
          empty="No tags are available."
          choices={tagChoices.map((term) => ({ id: String(term.id), name: term.name }))}
          selected={tags.map(String)}
          onToggle={(id, checked) => {
            const next = Number(id);
            setTags((current) => checked ? [...current, next] : current.filter((item) => item !== next));
          }}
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
        <div>
          <ChoiceList
            legend="Content warnings"
            searchLabel={details.warning_presets.length > 12 ? "Search warnings" : undefined}
            choices={[
              ...details.warning_presets.map((preset) => ({ id: preset, name: preset })),
              ...warnings.filter((warning) => !details.warning_presets.includes(warning)).map((warning) => ({ id: warning, name: warning })),
            ]}
            selected={warnings}
            onToggle={(id, checked) => {
              setWarnings((current) => checked ? [...current, id] : current.filter((item) => item !== id));
            }}
          />
          <div className="hw-sm-inline">
            <input value={customWarning} aria-label="Custom warning" onChange={(event) => setCustomWarning(event.target.value)} />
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
        <p className="hw-sm-meta">Story status describes the work. Publication controls who can see it.</p>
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

function ChoiceList({
  legend,
  searchLabel,
  empty,
  choices,
  selected,
  onToggle,
}: {
  legend: string;
  searchLabel?: string;
  empty?: string;
  choices: { id: string; name: string }[];
  selected: string[];
  onToggle: (id: string, checked: boolean) => void;
}) {
  const [query, setQuery] = useState("");
  const needle = query.trim().toLowerCase();
  const visible = needle ? choices.filter((choice) => choice.name.toLowerCase().includes(needle)) : choices;
  const picked = choices.filter((choice) => selected.includes(choice.id));

  return (
    <fieldset className="hw-sm-terms">
      <legend>{legend}</legend>
      {choices.length === 0 && empty ? <p className="hw-sm-meta">{empty}</p> : null}
      {searchLabel ? (
        <input
          className="hw-sm-term-search"
          value={query}
          placeholder={searchLabel}
          aria-label={searchLabel}
          onChange={(event) => setQuery(event.target.value)}
        />
      ) : null}
      {picked.length > 0 ? (
        <ul className="hw-sm-term-picks" aria-label={`Selected ${legend.toLowerCase()}`}>
          {picked.map((choice) => (
            <li key={choice.id}>
              <button type="button" aria-label={`Remove ${choice.name}`} onClick={() => onToggle(choice.id, false)}>
                {choice.name}
                <span aria-hidden="true">×</span>
              </button>
            </li>
          ))}
        </ul>
      ) : null}
      {needle && visible.length === 0 ? <p className="hw-sm-meta">Nothing matches that search.</p> : null}
      <div className="hw-sm-checks">
        {visible.map((choice) => (
          <label key={choice.id}>
            <input
              type="checkbox"
              checked={selected.includes(choice.id)}
              onChange={(event) => onToggle(choice.id, event.target.checked)}
            />
            {choice.name}
          </label>
        ))}
      </div>
    </fieldset>
  );
}
