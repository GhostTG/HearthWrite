/* eslint-disable react-refresh/only-export-components -- Vite island entry point */
import { StrictMode, useEffect, useState } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { LibraryApp } from "../../sections/library/LibraryApp";
import type { LibraryPayload } from "../../types/library";
import { getWpLibraryBootstrap, type WpLibraryBootstrap } from "./bootstrap";
import { fetchLibraryPayload } from "./fetchLibrary";

function LibraryIsland({
  boot,
  payloadPromise,
}: {
  boot: WpLibraryBootstrap;
  payloadPromise: Promise<LibraryPayload>;
}) {
  const [payload, setPayload] = useState<LibraryPayload | null>(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let active = true;
    payloadPromise
      .then((data) => {
        if (!active) return;
        setPayload(data);
      })
      .catch((err) => {
        if (!active) return;
        console.error(err);
        setFailed(true);
      });
    return () => {
      active = false;
    };
  }, [payloadPromise]);

  if (failed) {
    return <p className="hw-library-app__status">Could not load library.</p>;
  }

  if (!payload) {
    return (
      <div className="hw-library-app lib" data-opt="l1" data-hw-library="react" aria-busy="true">
        <div className="hw-library-app__stage">
          <header className="hw-library-app__hero lib-top">
            <h1 className="lib-h1">Library</h1>
          </header>
        </div>
      </div>
    );
  }

  return <LibraryApp payload={payload} boot={boot} />;
}

const rootEl = document.getElementById("hw-library-root");
if (rootEl) {
  const boot = getWpLibraryBootstrap();
  const payloadPromise = fetchLibraryPayload(boot.restLibrary, boot.restNonce);
  createRoot(rootEl).render(
    <StrictMode>
      <LibraryIsland boot={boot} payloadPromise={payloadPromise} />
    </StrictMode>,
  );
}