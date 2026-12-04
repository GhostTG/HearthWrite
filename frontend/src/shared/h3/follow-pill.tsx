import { useState } from "react";
import { postRegistryAction } from "../../lib/registryAjax";
import type { WpHomeBootstrap } from "../../islands/home/bootstrap";
import { FollowGlyph, FollowingGlyph } from "./icons";

export type FollowPillBoot = Pick<WpHomeBootstrap, "ajaxUrl" | "nonce" | "restUrl" | "restNonce">;

export function FollowPill({
  uid,
  name,
  followable,
  following: initialFollowing,
  loggedIn,
  loginUrl,
  boot,
  onFollowingChange,
}: {
  uid: number;
  name: string;
  followable: boolean;
  following: boolean;
  loggedIn: boolean;
  loginUrl: string;
  boot: FollowPillBoot;
  onFollowingChange?: (uid: number, following: boolean) => void;
}) {
  const [on, setOn] = useState(initialFollowing);
  const [busy, setBusy] = useState(false);
  if (!followable) return null;
  const label = on ? "Following" : "Follow";
  if (!loggedIn) {
    return (
      <a className="cfol fol" href={loginUrl} aria-label={`Follow ${name}`}>
        <FollowGlyph />
        Follow
      </a>
    );
  }
  return (
    <button
      type="button"
      className={`cfol fol${on ? " on" : ""}`}
      aria-pressed={on}
      aria-label={`${label} ${name}`}
      disabled={busy}
      onClick={() => {
        setBusy(true);
        void postRegistryAction<{ success?: boolean; data?: { following?: boolean } }>("hw_social_follow_toggle", { user_id: uid }, boot)
          .then(({ data }) => {
            if (data?.success && typeof data.data?.following === "boolean") {
              setOn(data.data.following);
              onFollowingChange?.(uid, data.data.following);
            }
          })
          .catch((err) => console.error(err))
          .finally(() => setBusy(false));
      }}
    >
      {on ? <FollowingGlyph /> : <FollowGlyph />}
      {label}
    </button>
  );
}