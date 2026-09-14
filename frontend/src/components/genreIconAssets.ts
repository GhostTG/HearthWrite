import type { GenreBucket } from "../types/genre";
import actionIcon from "../assets/genres/icons/action.webp";
import adventureIcon from "../assets/genres/icons/adventure.webp";
import comedyIcon from "../assets/genres/icons/comedy.webp";
import dramaIcon from "../assets/genres/icons/drama.webp";
import fantasyIcon from "../assets/genres/icons/fantasy.webp";
import horrorIcon from "../assets/genres/icons/horror.webp";
import mysteryIcon from "../assets/genres/icons/mystery.webp";
import romanceIcon from "../assets/genres/icons/romance.webp";
import sciFiIcon from "../assets/genres/icons/sci_fi.webp";
import thrillerIcon from "../assets/genres/icons/thriller.webp";

/** Mono filled genre glyphs (v3). Distinct from large GENRE_SHOWCASE_ART cutouts. */
export const GENRE_ICON_ART: Record<GenreBucket, string> = {
  fantasy: fantasyIcon,
  sci_fi: sciFiIcon,
  romance: romanceIcon,
  mystery: mysteryIcon,
  thriller: thrillerIcon,
  horror: horrorIcon,
  adventure: adventureIcon,
  action: actionIcon,
  drama: dramaIcon,
  comedy: comedyIcon,
};
