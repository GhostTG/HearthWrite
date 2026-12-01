# HearthWrite PHP REST security review

**Reviewed:** `GhostTG/HearthWrite` `develop` at `5af231c315f518f9497bdd331204d31662632812`  
**Method:** Read-only static review of REST registrations, permission callbacks, downstream data access, SQL construction, and response/cache handling. No live exploitation or deployment configuration checks were performed.

**Remediation in this worktree:** All three findings now have code fixes. Guest cookies must match the generated UUID key format, Explore previews check WordPress post-password state and paid-chapter access, and stories responses use `private, no-store` for guests and members. Regression tests were added; PHP integration tests could not run here because MySQL is unavailable.

## Findings

| # | Severity | File | Lines | Vulnerability | Confidence |
|---|----------|------|-------|---------------|------------|
| 1 | 🟠 HIGH | `HearthWriteCoreFoundation.php`; `HearthWriteLibrary.php`; `HearthWriteHomeH3.php` | 156–167; 447–455; 364–374 | An unauthenticated caller-supplied guest cookie is trusted as a reader storage key, exposing another reader's continue-reading data when a member key is supplied. | 10/10 |
| 2 | 🟡 MEDIUM | `HearthWriteExplore.php` | 1075–1105; 1114–1130; 1159–1176; 1247–1255 | The public Room Explore preview returns text from the first published chapter without checking chapter password or reading entitlement. | 9/10 |
| 3 | 🟡 MEDIUM | `HearthWriteExplore.php` | 1150–1157; 1256–1357; 1544–1559 | Explore story responses contain reader-specific state but guest responses are marked publicly cacheable. | 9/10 |

### 1. Guest cookies can select member reader keys

`hw_current_user_or_guest_key()` returns the authenticated WordPress user key for logged-in readers, but for guests it previously returned any `hw_guest_key` cookie after text sanitization. It did not validate the guest-key format or separate guest and member key namespaces (`HearthWriteCoreFoundation.php:156–167`). The public `/hearthwrite/v1/library/continue` route calls this helper and returns rows for that key (`HearthWriteLibrary.php:446–456`); Home H3 also uses the cookie to fetch recent opens (`HearthWriteHomeH3.php:364–374`). A guest could therefore supply a member storage key and retrieve that reader's continue-reading history. This is an identity/authorization flaw; SQL parameterization or a nonce would not establish ownership of the key.

**Mitigation:** Derive member keys only from the authenticated session. Sanitize and accept only the generated UUID format in the distinct `guest_` namespace, replacing invalid cookies. All identity fallbacks must use the same validation. Regression tests cover member-key substitution.

### 2. Explore preview can return locked chapter text

The public Explore stories route is registered with `__return_true` (`HearthWriteExplore.php:1514–1524`). Its preview branch calls `hw_explore_room_story_preview()` when the Room surface is enabled (`1247–1255`). That function checks that the story is published and applies the reader's maturity filter (`1114–1130`), then selects the first published chapter and returns up to 600 characters from `post_content` (`1075–1105`, `1159–1176`). It does not check the chapter's password or any separate chapter entitlement before returning that content.

**Mitigation:** Apply the chapter reader's access/entitlement decision before deriving preview text. If locked chapters need a public preview, use an explicitly public teaser instead of the protected body.

### 3. Guest Explore responses use a shared-cache directive

Explore preview data includes reader-dependent fields such as the continue URL and follow state (`HearthWriteExplore.php:1150–1157`); the stories response also includes reader state (`1256–1357`). The `rest_post_dispatch` filter sets `Cache-Control: public, max-age=60` for every logged-out stories response, without distinguishing guests whose responses include identity-specific state (`1544–1559`). A shared cache that honors this directive without partitioning by guest identity can serve one guest's response to another. The source establishes the cache-policy risk; it does not establish that a deployed cache has served a mismatched response.

**Mitigation:** Use `private, no-store` whenever a response contains reader-specific fields, including guest state, or separate public catalog data from personalized fields.

## Checks with no verified finding

- **Nonce and permissions:** The public read-only Explore routes intentionally have public permission callbacks. In the reviewed route set, no additional mutation route was confirmed to be missing its expected nonce or authorization check. The guest-key issue above remains an authorization flaw even though it is a read route.
- **SQL injection:** No verified SQL injection was found in the reviewed paths. Explore's sort construction allowlists sort keys/directions and uses prepared metadata queries (`HearthWriteExplore.php:414–459`); other traced SQL paths use prepared statements.
- **Unescaped output / XSS:** No verified REST response-to-script injection was found in the reviewed paths. REST JSON responses are serialized through WordPress response helpers; this was not a comprehensive sink-by-sink XSS audit.

## Coverage and limitations

The review inventoried 20 explicit REST route-method registrations and two registry-generated aliases across Home, Explore, Collections, Library, analytics, social, chapter reader, and payments, then traced representative guards and data sinks. It was static and read-only; it did not run WordPress, test every helper, inspect the live site's feature flags or cache configuration, or verify deployed behavior. Treat the absence-of-finding statements above as limited to those reviewed paths.
