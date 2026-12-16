import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { Stack } from "../../primitives/Stack";
import { Text } from "../../primitives/Text";
import type { CommunityPromptDTO } from "../../types/social";
import type { CommunityManageState } from "./useCommunityManage";

type Props = { prompts: CommunityPromptDTO[]; m: CommunityManageState };

export function ManagePromptsSection({ prompts, m }: Props) {
  const { busy, promptTitle, setPromptTitle, promptBody, setPromptBody, savePrompt, setPromptStatus } = m;
  return (
    <Stack gap="md" className="hw-communities-app__manage-section">
      <Stack gap="sm">
        <input
          value={promptTitle}
          onChange={(e) => setPromptTitle(e.target.value)}
          placeholder="Prompt title"
        />
        <textarea
          value={promptBody}
          onChange={(e) => setPromptBody(e.target.value)}
          rows={3}
          placeholder="Prompt details"
        />
        <Button variant="primary" size="small" disabled={busy} onClick={() => void savePrompt()}>
          Create prompt
        </Button>
      </Stack>
      {prompts.length === 0 ? (
        <Text variant="meta" as="p">
          No prompts yet.
        </Text>
      ) : (
        prompts.map((p) => (
          <div key={p.id} className="hw-communities-app__manage-item">
            <div>
              <strong>{p.title}</strong>
              <em>{p.status}</em>
              <p>{p.body}</p>
            </div>
            <Cluster gap="sm">
              {p.status === "open" ? (
                <Button variant="ghost" size="small" disabled={busy} onClick={() => void setPromptStatus(p, "closed")}>
                  Close
                </Button>
              ) : (
                <Button variant="ghost" size="small" disabled={busy} onClick={() => void setPromptStatus(p, "open")}>
                  Reopen
                </Button>
              )}
              <Button variant="ghost" size="small" disabled={busy} onClick={() => void setPromptStatus(p, "archived")}>
                Archive
              </Button>
            </Cluster>
          </div>
        ))
      )}
    </Stack>
  );
}
