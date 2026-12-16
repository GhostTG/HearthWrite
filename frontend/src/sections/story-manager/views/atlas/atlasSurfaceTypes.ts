import type { MapPoint } from "../mapMarkers";
import type { EntityRow } from "../../types";

export const TOOLS = [["select", "Select"], ["pin", "Pin"], ["region", "Region"], ["route", "Route"], ["label", "Label"]] as const;
export type Tool = typeof TOOLS[number][0];

export type Geometry = { x: number; y: number; points: MapPoint[] };
export type Gesture = {
  pointer: number; x: number; y: number; origin: { x: number; y: number };
  trace: MapPoint[]; moved: boolean; marker?: EntityRow; geometry?: Geometry;
  vertexIndex?: number;
  time?: number;
};
export const pointString = (points: MapPoint[]) => points.map((point) => point.join(",")).join(" ");
export const position = ({ x, y }: Geometry) => ({ left: `${x}%`, top: `${y}%` });

