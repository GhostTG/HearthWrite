import type { ExploreFiltersSchema, ExploreQueryState } from "../../../types/explore";

export type SectionProps = {
  draft: ExploreQueryState;
  schema: ExploreFiltersSchema | null;
  onChange: (next: ExploreQueryState) => void;
};
