import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { HomeApp } from "../../sections/home/HomeApp";
import { getWpBootstrap } from "./bootstrap";
import { fetchHomePayload } from "./fetchHome";

function prepareRoomHero(): Promise<unknown> {
  if (document.documentElement.getAttribute("data-hw-room") !== "1") {
    return Promise.resolve();
  }
  return Promise.all([
    import("../../sections/home/room/home-room.css"),
    import("../../sections/home/room/HomeRoomHero"),
  ]);
}

const rootEl = document.getElementById("hw-home-root");
if (rootEl) {
  const boot = getWpBootstrap();
  void Promise.all([fetchHomePayload(boot.restHome, boot.restNonce), prepareRoomHero()])
    .then(([payload]) => {
      createRoot(rootEl).render(
        <StrictMode>
          <HomeApp payload={payload} />
        </StrictMode>,
      );
    })
    .catch((err) => {
      rootEl.textContent = "Could not load homepage.";
      console.error(err);
    });
}
