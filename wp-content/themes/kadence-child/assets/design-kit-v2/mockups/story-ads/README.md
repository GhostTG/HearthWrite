# Story page ad placement mock

Exploratory QA revision for immersion-preserving ad slots on singular `story`.

## View the revision

Open any published story with:

```text
?hw_story_ads_mock=1
```

Example (local):

`http://localhost/WordPressWebsite/story/length-test/?hw_story_ads_mock=1`

Requires an administrator, or a logged-in user when `WP_DEBUG` is on.

## Files

| File | Role |
|------|------|
| `PHP/HearthWriteStoryAdsMock.php` | Gate + enqueue |
| `CSS/HearthWriteStoryAdsMock.css` | Outlines + dummy card skins |
| `JS/HearthWriteStoryAdsMock.js` | Injects labeled slots into live markup |

## Slot map

| ID | Location | Format | Risk |
|----|----------|--------|------|
| **A1** | Ultrawide left flank (`≥1680px`) | Skyscraper / rail | Low — outside reading column |
| **A2** | Ultrawide right flank | Skyscraper / rail | Low |
| **A3** | Between reader progress and tab nav | Horizontal strip | Low — natural section break |
| **A4** | Overview — after metrics / notes body | Native card | Low |
| **A5** | Chapters — after TOC | Horizontal strip | Low |
| **A6** | Reviews — after featured / 2nd card / panel end | Native or strip | Low–medium |
| **A7** | Art — panel / gallery end | Strip | Low |
| **A8** | Community — below topics | Native | Low |
| **A9** | Hero — under rating side card | Native | Medium — near primary chrome |
| **A10** | Sticky footer anchor | Slim bar | Highest — optional only |

## Explicitly avoided

- Mid-paragraph author notes
- Cover / hero CTA row overlays
- Between individual chapter rows mid-list
- Review compose modal
- Art lightbox
- Popups / interstitials / autoplay

## Product note

`docs/monetization-system.md` currently lists **story page chrome** as disallowed for shipped PromoCards. This mock is a design review surface to decide which slots (if any) become allowed inventory — it does not enable live network ads.
