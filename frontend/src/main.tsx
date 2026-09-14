import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "./index.css";
import { HomeApp } from "./sections/home/HomeApp";
import { MOCK_HOME } from "./mocks/home";

const el = document.getElementById("hw-home-root") ?? document.getElementById("root");
if (el) {
  createRoot(el).render(
    <StrictMode>
      <HomeApp payload={MOCK_HOME} />
    </StrictMode>,
  );
}
