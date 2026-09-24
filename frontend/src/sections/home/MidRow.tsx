import { ContinueSection } from "./ContinueSection";
import { LatestUpdates } from "./LatestUpdates";
import type { CardDTO } from "../../types/card";
import type { ContinueDTO, ReadingRitualDTO } from "../../types/home";
import "./mid-row.css";

type MidRowProps = {
  continueItem: ContinueDTO | null;
  continueItems?: ContinueDTO[];
  ritual?: ReadingRitualDTO;
  latest: CardDTO[];
  followed: CardDTO[];
};

export function MidRow({ continueItem, continueItems = [], ritual, latest, followed }: MidRowProps) {
  return (
    <div className="hw-home-mid">
      <ContinueSection item={continueItem} items={continueItems} ritual={ritual} />
      <LatestUpdates latest={latest} followed={followed} />
    </div>
  );
}
