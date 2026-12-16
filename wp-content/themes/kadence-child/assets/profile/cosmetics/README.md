# Profile cosmetic packs (v3)

Desk / editorial product chrome — **not** watercolor wash.

| File | Role |
|------|------|
| `frame.webp` | Ornamental avatar surround (wings / horns / brackets) |
| `badge.webp` | Small icon beside username |
| `username.webp` | Name-style mockup reference |
| `theme.webp` | Look-picker preview only — **never** painted on the live profile |
| `theme-bg.png` | Retired blur of the mockup — unused |

Live atmosphere is CSS geometry (no profile UI, no mockup photos). The frame overlay is sized to the avatar box and scaled so the ring hugs the photo.

| Pack | Frame idea | Theme |
|------|------------|-------|
| `emberline` | Terracotta wings + flame horns | Ivory desk + terracotta poster |
| `inkline` | Black crop-mark brackets | High-contrast editorial desk |
| `steel-night` | Steel signal horns | Midnight + steel blue |
| `rose-binding` | Dusty rose petal wings | Soft blush desk |
| `first-flame` | Twin flame wings + crown crest | **Early Supporter exclusive** — founders gold on warm charcoal |

Grant early supporters:

```php
hw_cosmetic_pack_grant_early_supporter( $user_id );
```

Or set user meta `hw_early_supporter` = `1`. Admins can equip for preview.