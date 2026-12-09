import { lazy } from "react";

/* The editor (tiptap) and the heavier desk views load on demand, so Story Manager's Overview does not download them. */
export const ChapterEditor = lazy(() => import("./ChapterEditor").then((m) => ({ default: m.ChapterEditor })));
export const StoryMapView = lazy(() => import("./views/StoryMapView").then((m) => ({ default: m.StoryMapView })));
export const MapView = lazy(() => import("./views/MapView").then((m) => ({ default: m.MapView })));
export const DetailsView = lazy(() => import("./views/DetailsView").then((m) => ({ default: m.DetailsView })));
export const ImportPanel = lazy(() => import("./views/ImportPanel").then((m) => ({ default: m.ImportPanel })));
export const DeskRail = lazy(() => import("./DeskRail").then((m) => ({ default: m.DeskRail })));
export const DeskSearch = lazy(() => import("./DeskSearch").then((m) => ({ default: m.DeskSearch })));
export const StoryPieces = lazy(() => import("./views/StoryPieces").then((m) => ({ default: m.StoryPieces })));
