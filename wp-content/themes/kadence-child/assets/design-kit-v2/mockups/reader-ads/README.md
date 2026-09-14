# Chapter reader ad placement mock

Exploratory QA revision for immersion-preserving ad slots on singular `chapter` (layout v1 reader).

## View the revision

Open any published chapter with:

```text
?hw_reader_ads_mock=1
```

Example (local):

`http://localhost/WordPressWebsite/chapter/length-test-chapter-v-1/?hw_reader_ads_mock=1`

Requires an administrator, or a logged-in user when `WP_DEBUG` is on.

## Files

| File | Role |
|------|------|
| `PHP/HearthWriteReaderAdsMock.php` | Gate + enqueue |
| `CSS/HearthWriteReaderAdsMock.css` | Outlines + dummy card skins |
| `JS/HearthWriteReaderAdsMock.js` | Injects labeled slots; re-applies on stream append |

## Slot map

| ID | Location | Format | Risk |
|----|----------|--------|------|
| **R1** | Ultrawide left flank (`≥1680px`) | Skyscraper / rail | Caution — outside shell; shipped inventory currently disallows skyscrapers |
| **R2** | Ultrawide right flank | Skyscraper / rail | Caution |
| **R3** | After chapter ornament / before prose | Horizontal strip | Medium — pre-immersion |
| **R4** | After chapter body, before discussion | Native card | **Preferred** — post-chapter |
| **R5** | On stream chapter separators | Horizontal strip | **Preferred** — chapter transition |
| **R6** | After discussion / before sentinel | Strip | Low |
| **R7** | Above bottom chapter nav | Strip | Low |
| **R8** | Tools column under book progress | Native | Medium — near chrome |
| **R9** | Sticky footer anchor | Slim bar | Highest — optional only |

Green outlines mark monetization-preferred zones (`docs/monetization-system.md`: chapter transitions + post-chapter recommendation spaces).

## Explicitly avoided

- Mid-paragraph inserts inside `.hw-chapter-body` / `[data-hw-reader-article]`
- Top progress chrome / distraction-free toolbar
- Discussion composer / comment list mid-thread
- Like buttons, library CTA, prev/next control row interiors
- Popups, interstitials, autoplay, forced takeovers

## Stream behavior

When the reader appends the next chapter into `[data-hw-reader-stream]`, the mock re-decorates so **R4/R5/R6** appear on new sections and separators without a full reload.

## Product note

Shipped external ads today are Explore + Collections PromoCards only. Chapter reader body / mid-paragraph and sidebar skyscrapers remain **disallowed** for live inventory. This mock is a design review surface — it does not enable network ads.
