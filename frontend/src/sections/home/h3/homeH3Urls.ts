import { getWpBootstrap } from "../../../islands/home/bootstrap";
import { SHELF_VARS } from "../../../shared/h3/shelfVars";

export const COVER_W = 156;
export const CIN_SHELF_VARS = { ...SHELF_VARS, ["--cw" as string]: `${COVER_W}px`, ["--sg" as string]: "24px" } as typeof SHELF_VARS;

export const homeUrl = (path = "") => (getWpBootstrap().homeUrl || "/").replace(/\/?$/, "/") + path.replace(/^\//, "");
export const exploreUrl = () => String(getWpBootstrap().exploreUrl || homeUrl("explore/"));
