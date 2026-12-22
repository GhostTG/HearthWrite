import { SocialPost } from "../../components/SocialPost";
import { StoryTagPicker, type TaggedStoryOption } from "../../components/StoryTagPicker";
import type { CommunityDTO, PostCommentDTO, PostDTO } from "../../types/social";

type Props = {
  restUrl?: string;
  community: CommunityDTO;
  discussion: PostDTO[];
  composer: string;
  onComposerChange: (v: string) => void;
  composerTags: string[];
  composerStory: TaggedStoryOption | null;
  onComposerStoryChange: (s: TaggedStoryOption | null) => void;
  tagDraft: string;
  onTagDraftChange: (v: string) => void;
  onAddTag: (tag: string) => void;
  onRemoveTag: (tag: string) => void;
  onSubmitPost: () => void;
  myMark: string;
  isTimedOut: boolean;
  loggedIn: boolean;
  loginUrl?: string;
  currentUserId: number;
  busyId: string | null;
  onVote: (p: PostDTO, vote: 1 | -1) => void;
  onVoteComment: (p: PostDTO, comment: PostCommentDTO, vote: 1 | -1) => void;
  onReply: (p: PostDTO, body: string, parentId?: number) => void;
  onDelete: (p: PostDTO, mode: "delete" | "archive") => void;
  onDeleteComment: (p: PostDTO, comment: PostCommentDTO) => void;
  onOpenPost: (p: PostDTO) => void;
};

export function RoomDiscussionTab(props: Props) {
  const {
    restUrl,
    community: c,
    discussion,
    composer,
    onComposerChange,
    composerTags,
    composerStory,
    onComposerStoryChange,
    tagDraft,
    onTagDraftChange,
    onAddTag,
    onRemoveTag,
    onSubmitPost,
    myMark,
    isTimedOut,
    loggedIn,
    loginUrl,
    currentUserId,
    busyId,
    onVote,
    onVoteComment,
    onReply,
    onDelete,
    onDeleteComment,
    onOpenPost,
  } = props;
  return (
    <>
              {loggedIn && c.joined ? (
                isTimedOut ? (
                  <p className="h-note">You are timed out in this community until {c.muted_until}.</p>
                ) : (
                  <div className="md-well m2f-comp">
                    {myMark ? (
                      <span className="md-ini" aria-hidden="true">
                        {myMark}
                      </span>
                    ) : (
                      <span className="md-ini" aria-hidden="true" />
                    )}
                    <div>
                      <label className="hw-communities-app__sr-only" htmlFor="hw-community-composer">
                        Start a thread
                      </label>
                      <textarea
                        id="hw-community-composer"
                        className="e-in"
                        value={composer}
                        onChange={(e) => onComposerChange(e.target.value)}
                        onInput={(e) => {
                          if (typeof CSS !== "undefined" && typeof CSS.supports === "function" && CSS.supports("field-sizing", "content")) {
                            return;
                          }
                          e.currentTarget.style.height = "auto";
                          e.currentTarget.style.height = `${Math.min(e.currentTarget.scrollHeight, 256)}px`;
                        }}
                        rows={2}
                        placeholder="Start a thread…"
                      />
                      <div className="m2-chips">
                        {composerTags.map((tag) => (
                          <button
                            key={tag}
                            type="button"
                            className="md-chip"
                            aria-label={`Remove tag ${tag}`}
                            onClick={() => onRemoveTag(tag)}
                          >
                            #{tag}
                          </button>
                        ))}
                        <input
                          className="md-chip h-tagin"
                          value={tagDraft}
                          onChange={(e) => onTagDraftChange(e.target.value)}
                          onKeyDown={(e) => {
                            if (e.key === "Enter" || e.key === ",") {
                              e.preventDefault();
                              onAddTag(tagDraft);
                            }
                          }}
                          placeholder="Add a tag"
                          aria-label="Add a tag"
                        />
                        <StoryTagPicker
                          restUrl={restUrl}
                          value={composerStory}
                          onChange={onComposerStoryChange}
                        />
                      </div>
                    </div>
                    <button type="button" className="cbtn pri" onClick={onSubmitPost} disabled={!composer.trim()}>
                      Post
                    </button>
                  </div>
                )
              ) : !loggedIn ? (
                <p className="h-note">
                  <a href={loginUrl || "/wp-login.php"}>Log in</a> to join the discussion.
                </p>
              ) : (
                <p className="h-note">Join this community to post.</p>
              )}

              {discussion.length === 0 ? (
                <p className="h-note">No posts yet. Start the conversation.</p>
              ) : (
                discussion.map((post) => (
                  <SocialPost
                    key={post.id}
                    post={post}
                    showReason={false}
                    className="lib-slab m2f-post h-thread"
                    onVote={loggedIn ? onVote : undefined}
                    onVoteComment={loggedIn ? onVoteComment : undefined}
                    onReply={loggedIn && !isTimedOut ? onReply : undefined}
                    onDelete={onDelete}
                    onDeleteComment={onDeleteComment}
                    currentUserId={currentUserId}
                    onOpenPost={onOpenPost}
                    voting={busyId === `post:${post.id}`}
                    commenting={busyId === `post:${post.id}`}
                  />
                ))
              )}
    </>
  );
}
