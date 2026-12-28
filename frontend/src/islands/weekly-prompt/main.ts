/**
 * Weekly Prompt hub — clay layout + cinematic viewport scaling.
 * Markup stays PHP (soft-nav + vote AJAX); this entry pulls page layout CSS
 * and binds the shared viewport-proportional cinematic zoom.
 */
import "../../sections/weekly-prompt/weekly-prompt.css";
import "../../sections/weekly-prompt/weekly-prompt-views.css";
import { bindCinematicViewport } from "../../shared/h3/cinematicViewportDom";

bindCinematicViewport(".wp2 .page");
