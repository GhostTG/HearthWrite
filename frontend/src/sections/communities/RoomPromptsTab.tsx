import type { CommunityPromptDTO, CommunityRoomPayload } from "../../types/social";
import type { ManageSection } from "./communityRoomHelpers";

type Props = {
  room: CommunityRoomPayload;
  prompts: CommunityPromptDTO[];
  canManage: boolean;
  canRespond: boolean;
  onManage: (section?: ManageSection) => void;
  promptRespondId: number | null;
  promptRespondBody: string;
  onPromptRespondId: (id: number | null) => void;
  onPromptRespondBody: (v: string) => void;
  onSubmitPromptResponse: () => void;
  busyId: string | null;
};

export function RoomPromptsTab(props: Props) {
  const {
    room,
    prompts,
    canManage,
    canRespond,
    onManage,
    promptRespondId,
    promptRespondBody,
    onPromptRespondId,
    onPromptRespondBody,
    onSubmitPromptResponse,
    busyId,
  } = props;
  return (
    <>
              {canManage && room.permissions?.manage_prompts ? (
                <button type="button" className="cbtn" onClick={() => onManage("prompts")}>
                  Create prompt
                </button>
              ) : null}
              {prompts.length === 0 ? <p className="h-note">No prompts yet.</p> : null}
              {prompts.map((prompt) => (
                <article key={prompt.id} className="lib-slab h-card">
                  <h3>{prompt.title}</h3>
                  <p className="m2f-prsrc">
                    {prompt.status}
                    {prompt.response_count > 0
                      ? ` · ${prompt.response_count} response${prompt.response_count === 1 ? "" : "s"}`
                      : ""}
                  </p>
                  <p>{prompt.body}</p>
                  {prompt.status === "open" && canRespond ? (
                    promptRespondId === prompt.id ? (
                      <>
                        <textarea
                          className="e-in"
                          value={promptRespondBody}
                          onChange={(e) => onPromptRespondBody(e.target.value)}
                          onInput={(e) => {
                            if (typeof CSS !== "undefined" && typeof CSS.supports === "function" && CSS.supports("field-sizing", "content")) {
                              return;
                            }
                            e.currentTarget.style.height = "auto";
                            e.currentTarget.style.height = `${Math.min(e.currentTarget.scrollHeight, 256)}px`;
                          }}
                          rows={3}
                          placeholder="Your response…"
                        />
                        <div className="lib-top-r">
                          <button
                            type="button"
                            className="cbtn pri sm"
                            disabled={!promptRespondBody.trim() || busyId === `prompt:${prompt.id}`}
                            onClick={onSubmitPromptResponse}
                          >
                            Submit response
                          </button>
                          <button
                            type="button"
                            className="cbtn sm"
                            onClick={() => {
                              onPromptRespondId(null);
                              onPromptRespondBody("");
                            }}
                          >
                            Cancel
                          </button>
                        </div>
                      </>
                    ) : (
                      <button type="button" className="cbtn sm" onClick={() => onPromptRespondId(prompt.id)}>
                        Respond
                      </button>
                    )
                  ) : null}
                </article>
              ))}
    </>
  );
}
