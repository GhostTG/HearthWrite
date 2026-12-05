import { useState } from "react";
import { getWpBootstrap } from "../../islands/home/bootstrap";
import { postRegistryAction } from "../../lib/registryAjax";

type RoomFollowButtonProps = {
  storyId: number;
  title: string;
  initial?: boolean;
  /** Where to post. Defaults to the Home boot (Explore passes its own). */
  boot?: { ajaxUrl: string; nonce: string; restUrl?: string; restNonce?: string };
  className?: string;
  /** Compact SVG icon for small cover overlays. Keeps Follow wording in aria/title. */
  variant?: "text" | "icon";
};

type ToggleBody = {
  success?: boolean;
  data?: { active?: boolean };
};

function FollowIcon({ on }: { on: boolean }) {
  return (
    <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">
      {on ? (
        <path
          fill="currentColor"
          d="M6 3.5h9.2c.7 0 1.3.6 1.3 1.3V21l-5.9-3.2L4.7 21V4.8c0-.7.6-1.3 1.3-1.3Z"
        />
      ) : (
        <path
          fill="none"
          stroke="currentColor"
          strokeWidth="1.7"
          strokeLinejoin="round"
          d="M6.2 4h8.6c.7 0 1.2.5 1.2 1.2V20l-5.5-3-5.5 3V5.2C5 4.5 5.5 4 6.2 4Z"
        />
      )}
    </svg>
  );
}

/** Existing follow toggle. Starts unpressed unless the caller already knows. */
export function RoomFollowButton({
  storyId,
  title,
  initial = false,
  boot,
  className = "",
  variant = "text",
}: RoomFollowButtonProps) {
  const [on, setOn] = useState(initial);
  const [busy, setBusy] = useState(false);
  const label = on ? "Following" : "Follow";
  const icon = variant === "icon";

  return (
    <button
      type="button"
      className={`hw-room-follow${on ? " is-on" : ""}${icon ? " hw-room-follow--icon" : ""}${className ? ` ${className}` : ""}`}
      aria-pressed={on}
      aria-label={`${label} ${title}`}
      title={label}
      disabled={busy || storyId <= 0}
      onClick={() => {
        if (busy || storyId <= 0) return;
        const wp = boot ?? getWpBootstrap();
        if ("loggedIn" in wp && !wp.loggedIn) {
          const home = String(("homeUrl" in wp && wp.homeUrl) || "/").replace(/\/?$/, "/");
          window.location.href = `${home}wp-login.php`;
          return;
        }
        setBusy(true);
        void postRegistryAction<ToggleBody>(
          "hw_toggle_interaction",
          { story_id: storyId, type: "follow" },
          boot ?? getWpBootstrap(),
        )
          .then(({ ok, data }) => {
            if (!ok || !data || data.success === false) return;
            if (typeof data.data?.active === "boolean") setOn(data.data.active);
          })
          .catch((err) => {
            console.error(err);
          })
          .finally(() => setBusy(false));
      }}
    >
      {icon ? <FollowIcon on={on} /> : label}
    </button>
  );
}
