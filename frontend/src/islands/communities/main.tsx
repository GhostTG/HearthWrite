import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { CommunitiesApp } from "../../sections/communities/CommunitiesApp";
import { getWpCommunitiesBootstrap } from "./bootstrap";

const rootEl = document.getElementById("hw-communities-root");
if (rootEl) {
  const boot = getWpCommunitiesBootstrap();
  createRoot(rootEl).render(
    <StrictMode>
      <CommunitiesApp boot={boot} />
    </StrictMode>,
  );
}
