import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { ExploreApp } from "../../sections/explore/ExploreApp";
import { getWpExploreBootstrap } from "./bootstrap";

const rootEl = document.getElementById("hw-explore-root");
if (rootEl) {
  const boot = getWpExploreBootstrap();
  createRoot(rootEl).render(
    <StrictMode>
      <ExploreApp boot={boot} />
    </StrictMode>,
  );
}
