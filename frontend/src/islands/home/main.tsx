import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { HomeApp } from "../../sections/home/HomeApp";
import { getWpBootstrap } from "./bootstrap";
import { fetchHomePayload } from "./fetchHome";

const rootEl = document.getElementById("hw-home-root");
if (rootEl) {
  const boot = getWpBootstrap();
  void fetchHomePayload(boot.restHome, boot.restNonce)
    .then((payload) => {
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
