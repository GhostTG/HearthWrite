import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { LibraryApp } from "../../sections/library/LibraryApp";
import { getWpLibraryBootstrap } from "./bootstrap";
import { fetchLibraryPayload } from "./fetchLibrary";

const rootEl = document.getElementById("hw-library-root");
if (rootEl) {
  const boot = getWpLibraryBootstrap();
  void fetchLibraryPayload(boot.restLibrary, boot.restNonce)
    .then((payload) => {
      createRoot(rootEl).render(
        <StrictMode>
          <LibraryApp payload={payload} boot={boot} />
        </StrictMode>,
      );
    })
    .catch((err) => {
      rootEl.textContent = "Could not load library.";
      console.error(err);
    });
}