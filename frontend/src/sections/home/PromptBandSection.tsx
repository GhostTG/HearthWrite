import { PromptBand } from "../../components/PromptBand";
import type { PromptDTO } from "../../types/home";

type PromptBandSectionProps = {
  prompt: PromptDTO;
};

export function PromptBandSection({ prompt }: PromptBandSectionProps) {
  return (
    <section data-hw-section="home.prompt">
      <PromptBand prompt={prompt} />
    </section>
  );
}
