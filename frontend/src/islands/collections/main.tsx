/* eslint-disable react-refresh/only-export-components -- Vite island entry point */
import { StrictMode, useEffect, useState } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { CollectionsApp } from "../../sections/collections/CollectionsApp";
import type { CollectionsPayload } from "../../types/collections";
import { getWpCollectionsBootstrap } from "./bootstrap";
import { fetchCollectionsPayload } from "./fetchCollections";

function CollectionsIsland({ payloadPromise }: { payloadPromise: Promise<CollectionsPayload> }) {
  const [payload, setPayload] = useState<CollectionsPayload | null>(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let active = true;
    payloadPromise
      .then((data) => {
        if (!active) return;
        setPayload(data);
        if (!window.location.hash) {
          const pinTop = () => window.scrollTo(0, 0);
          pinTop();
          requestAnimationFrame(pinTop);
        }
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
    return <p className="hw-collections-app__status">Could not load collections.</p>;
  }

  if (!payload) {
    return (
      <div className="hw-collections-app hw-collections-app--loading" aria-busy="true">
        <div className="hw-collections-app__stage">
          <p className="hw-collections-app__status">Loading collections…</p>
        </div>
      </div>
    );
  }

  return <CollectionsApp payload={payload} />;
}

const rootEl = document.getElementById("hw-collections-root");
if (rootEl) {
  const boot = getWpCollectionsBootstrap();
  const payloadPromise = fetchCollectionsPayload(boot.restCollections, boot.restNonce);
  createRoot(rootEl).render(
    <StrictMode>
      <CollectionsIsland payloadPromise={payloadPromise} />
    </StrictMode>,
  );
}
