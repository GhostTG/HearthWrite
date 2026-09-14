import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "../../index.css";
import { NotificationsApp } from "../../sections/notifications/NotificationsApp";
import { getWpNotificationsBootstrap } from "./bootstrap";

const rootEl = document.getElementById("hw-notifications-root");
if (rootEl) {
  const boot = getWpNotificationsBootstrap();
  createRoot(rootEl).render(
    <StrictMode>
      <NotificationsApp boot={boot} />
    </StrictMode>,
  );
}
