import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { CollectionsApp } from "../../sections/collections/CollectionsApp";
import { getWpCollectionsBootstrap } from "./bootstrap";
import { fetchCollectionsPayload } from "./fetchCollections";

const rootEl = document.getElementById("hw-collections-root");
if (rootEl) {
  const boot = getWpCollectionsBootstrap();
  void fetchCollectionsPayload(boot.restCollections, boot.restNonce)
    .then((payload) => {
      createRoot(rootEl).render(
        <StrictMode>
          <CollectionsApp payload={payload} />
        </StrictMode>,
      );
      if (!window.location.hash) {
        const pinTop = () => window.scrollTo(0, 0);
        pinTop();
        requestAnimationFrame(pinTop);
      }
    })
    .catch((err) => {
      rootEl.textContent = "Could not load collections.";
      console.error(err);
    });
}
