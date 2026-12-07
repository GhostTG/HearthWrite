import { lazy } from "react";

/* The editor (tiptap) and the heavier desk views load on demand, so Story Manager's Overview does not download them. */
export const ChapterEditor = lazy(() => import("./ChapterEditor").then((m) => ({ default: m.ChapterEditor })));
export const StoryMapView = lazy(() => import("./views/StoryMapView").then((m) => ({ default: m.StoryMapView })));
export const EntityDetail = lazy(() => import("./views/Records").then((m) => ({ default: m.EntityDetail })));
export const WorldIndex = lazy(() => import("./views/Records").then((m) => ({ default: m.WorldIndex })));
export const DetailsView = lazy(() => import("./views/DetailsView").then((m) => ({ default: m.DetailsView })));
export const ImportPanel = lazy(() => import("./views/ImportPanel").then((m) => ({ default: m.ImportPanel })));
export const CreatePanel = lazy(() => import("./views/CreatePanel").then((m) => ({ default: m.CreatePanel })));
