import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { MessagesApp } from "../../sections/messages/MessagesApp";
import { getWpMessagesBootstrap } from "./bootstrap";

const rootEl = document.getElementById("hw-messages-root");
if (rootEl) {
  const boot = getWpMessagesBootstrap();
  createRoot(rootEl).render(
    <StrictMode>
      <MessagesApp boot={boot} />
    </StrictMode>,
  );
}
