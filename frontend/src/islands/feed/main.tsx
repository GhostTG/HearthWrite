import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { FeedApp } from "../../sections/feed/FeedApp";
import { getWpFeedBootstrap } from "./bootstrap";

const rootEl = document.getElementById("hw-feed-root");
if (rootEl) {
  const boot = getWpFeedBootstrap();
  createRoot(rootEl).render(
    <StrictMode>
      <FeedApp boot={boot} />
    </StrictMode>,
  );
}
