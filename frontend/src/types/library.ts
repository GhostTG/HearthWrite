import type { CardDTO } from "./card";
import type { ContinueDTO } from "./home";

export type LibraryShelfDTO = {
  id: string;
  title: string;
  stories: CardDTO[];
};

export type LibraryListDTO = {
  id: string;
  raw_id?: number;
  title: string;
  description?: string;
  is_public?: boolean;
  share_url?: string;
  notes?: Record<string, string>;
  stories: CardDTO[];
};

export type LibraryFlags = {
  react_enabled: boolean;
  generated_at: string;
  logged_in: boolean;
};

export type LibraryPayload = {
  continue_items: ContinueDTO[];
  shelves: LibraryShelfDTO[];
  history: CardDTO[];
  lists: LibraryListDTO[];
  explore_url: string;
  flags: LibraryFlags;
};

export type LibraryTabId =
  | "all"
  | "currently_reading"
  | "want_to_read"
  | "completed"
  | "on_hold"
  | "dropped"
  | "history"
  | "lists";
