import { Button } from "../primitives/Button";
import { Stack } from "../primitives/Stack";
import { Surface } from "../primitives/Surface";
import { Text } from "../primitives/Text";
import type { PromptDTO } from "../types/home";
import "./prompt-band.css";

type PromptBandProps = {
  prompt: PromptDTO;
};

export function PromptBand({ prompt }: PromptBandProps) {
  return (
    <Surface className="hw-prompt-band">
      <Stack gap="xs">
        <Text variant="label" as="p">
          This week’s fire
          {prompt.time_remaining ? ` · ${prompt.time_remaining}` : ""}
        </Text>
        <Text variant="title" as="h2">
          {prompt.title}
        </Text>
        <Text variant="body" as="p">
          {prompt.excerpt}
        </Text>
        {prompt.participants > 0 ? (
          <Text variant="meta" as="p">
            {prompt.participants} joined
          </Text>
        ) : null}
      </Stack>
      <Button href={prompt.url} variant="ghost">
        Open Weekly Prompt
      </Button>
    </Surface>
  );
}
