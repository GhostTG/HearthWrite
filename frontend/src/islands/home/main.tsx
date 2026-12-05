import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { HomeApp } from "../../sections/home/HomeApp";
import { getWpBootstrap } from "./bootstrap";
import { fetchHomePayload } from "./fetchHome";

function prepareRoomHero(): Promise<unknown> {
  // HomeH3 owns the hero; do not load the legacy Room hero CSS/JS.
  return Promise.resolve();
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
