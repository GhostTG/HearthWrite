export function navigateStudioPanel(panel: "craft-studies" | "writing-studio") {
  const url = new URL(location.href);
  url.searchParams.set("hw_dashboard", panel);
  location.href = url.toString();
}
