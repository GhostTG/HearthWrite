import { useState } from "react";
import { getWpBootstrap } from "../../islands/home/bootstrap";
import { postRegistryAction } from "../../lib/registryAjax";

type RoomFollowButtonProps = {
  storyId: number;
  title: string;
  initial?: boolean;
};

type ToggleBody = {
  success?: boolean;
  data?: { active?: boolean };
};

/** Existing follow toggle. Starts unpressed unless the caller already knows. */
export function RoomFollowButton({ storyId, title, initial = false }: RoomFollowButtonProps) {
  const [on, setOn] = useState(initial);
  const [busy, setBusy] = useState(false);
  const label = on ? "Following" : "Follow";

  return (
    <button
      type="button"
      className={`hw-room-follow${on ? " is-on" : ""}`}
      aria-pressed={on}
      aria-label={`${label} ${title}`}
      disabled={busy || storyId <= 0}
      onClick={() => {
        if (busy || storyId <= 0) return;
        setBusy(true);
        const boot = getWpBootstrap();
        void postRegistryAction<ToggleBody>("hw_toggle_interaction", { story_id: storyId, type: "follow" }, boot)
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
      {label}
    </button>
  );
}
