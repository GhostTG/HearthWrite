import { useMemo, useState } from "react";
import { Button } from "../primitives/Button";
import { Text } from "../primitives/Text";
import type { PostCommentDTO, PostDTO } from "../types/social";
import { CosmeticBadge, FlairAvatar, VoteControls } from "./social-post/atoms";
import { CommentThread } from "./social-post/CommentThread";
import { ConfirmDialog } from "./social-post/ConfirmDialog";
import { PostMenu } from "./social-post/PostMenu";
import { ReplyComposer } from "./social-post/ReplyComposer";
import { SpoilerText } from "./social-post/SpoilerText";
import {
  FEED_TYPE_LABEL,
  buildCommentTree,
  formatWhen,
  netScore,
  type VoteValue,
} from "./social-post/shared";
import "./social-post.css";

type SocialPostProps = {
  post: PostDTO;
  /** Upvote / downvote the post itself. */
  onVote?: (post: PostDTO, vote: VoteValue) => void;
  /** Upvote / downvote a comment on the post. */
  onVoteComment?: (post: PostDTO, comment: PostCommentDTO, vote: VoteValue) => void;
  /** Submit a reply. `parentId` is the comment being replied to, or undefined for a top-level comment. */
  onReply?: (post: PostDTO, body: string, parentId?: number) => void;
  /** Delete or archive the post (moderation). */
  onDelete?: (post: PostDTO, mode: "delete" | "archive") => void;
  /** Soft-delete a comment (author or moderator). */
  onDeleteComment?: (post: PostDTO, comment: PostCommentDTO) => void;
  /** Disable vote controls while a request is in flight. */
  voting?: boolean;
  /** Disable the reply composer while a request is in flight. */
  commenting?: boolean;
  currentUserId?: number;
  showReason?: boolean;
  /**
   * When true (default), replies stay collapsed until the user expands the thread.
   * Set false to always show the full thread (e.g. a dedicated thread view).
   */
  collapseThread?: boolean;
  /** Open the dedicated post page (body click only — not View thread). */
  onOpenPost?: (post: PostDTO) => void;
  /**
   * Load comments when expanding an in-place thread that has comment_count
   * but no embedded comments (feed list cards).
   */
  fetchComments?: (post: PostDTO) => Promise<PostCommentDTO[]>;
  className?: string;
};

export function SocialPost({
  post,
  onVote,
  onVoteComment,
  onReply,
  onDelete,
  onDeleteComment,
  voting = false,
  commenting = false,
  currentUserId,
  showReason = true,
  collapseThread = true,
  onOpenPost,
  fetchComments,
  className = "",
}: SocialPostProps) {
  const authorName = post.author?.name || "Member";
  const authorUrl = post.author?.url || "#";
  const feedCard = className.split(/\s+/).includes("m2f-post");
  const typeLabel = FEED_TYPE_LABEL[post.post_type] || "";
  const postUrl = post.url || "";
  const openPost = (e?: { preventDefault: () => void; metaKey?: boolean; ctrlKey?: boolean; shiftKey?: boolean; altKey?: boolean }) => {
    if (!postUrl && !onOpenPost) return;
    if (e && (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey)) return;
    if (onOpenPost) {
      e?.preventDefault();
      onOpenPost(post);
    }
  };

  const [menuOpen, setMenuOpen] = useState(false);
  const [pendingDelete, setPendingDelete] = useState<"delete" | "archive" | null>(null);
  const [pendingComment, setPendingComment] = useState<PostCommentDTO | null>(null);
  const [composerOpen, setComposerOpen] = useState(false);
  const [replyTarget, setReplyTarget] = useState<PostCommentDTO | null>(null);
  const [replyBody, setReplyBody] = useState("");
  const [threadOpen, setThreadOpen] = useState(!collapseThread);
  const [fetchedComments, setFetchedComments] = useState<PostCommentDTO[] | null>(null);
  const [threadLoading, setThreadLoading] = useState(false);
  const [prevThreadKey, setPrevThreadKey] = useState({ postId: post.id, collapseThread });

  if (prevThreadKey.postId !== post.id || prevThreadKey.collapseThread !== collapseThread) {
    setPrevThreadKey({ postId: post.id, collapseThread });
    setFetchedComments(null);
    setThreadOpen(!collapseThread);
    setThreadLoading(false);
  }

  const comments = fetchedComments ?? post.comments ?? [];
  const tree = useMemo(() => buildCommentTree(comments), [comments]);
  const isMine = !!currentUserId && post.author?.id === currentUserId;
  const canModerate = !!onDelete && (!!post.can_moderate || isMine);
  const score = netScore(post.score, post.up_count, post.down_count);
  const replyCount = comments.length || post.comment_count || 0;
  const showThread = threadOpen || !collapseThread;

  const toggleThread = () => {
    const opening = !threadOpen;
    setThreadOpen(opening);
    if (!opening) return;
    const embedded = (fetchedComments ?? post.comments ?? []).length;
    const count = post.comment_count || 0;
    if (embedded > 0 || count <= 0 || !fetchComments || threadLoading) return;
    setThreadLoading(true);
    void fetchComments(post)
      .then((rows) => {
        setFetchedComments(rows || []);
      })
      .catch((err) => {
        console.error(err);
      })
      .finally(() => {
        setThreadLoading(false);
      });
  };

  const openReply = (comment: PostCommentDTO | null) => {
    if (collapseThread) setThreadOpen(true);
    setReplyTarget(comment);
    setComposerOpen(true);
  };

  const closeReply = () => {
    setComposerOpen(false);
    setReplyTarget(null);
    setReplyBody("");
  };

  const askDelete = (mode: "delete" | "archive") => {
    setMenuOpen(false);
    setPendingDelete(mode);
  };

  const confirmDelete = () => {
    if (!pendingDelete) return;
    const mode = pendingDelete;
    setPendingDelete(null);
    onDelete?.(post, mode);
  };

  const confirmCommentDelete = () => {
    if (!pendingComment) return;
    const comment = pendingComment;
    setPendingComment(null);
    onDeleteComment?.(post, comment);
  };

  const submitReply = () => {
    const body = replyBody.trim();
    if (!body || !onReply) return;
    onReply(post, body, replyTarget?.id);
    closeReply();
  };

  return (
    <article
      className={`hw-social-post${showThread ? " is-expanded" : " is-collapsed"}${className ? ` ${className}` : ""}`}
      data-hw-post-id={post.id}
      data-hw-reason={post.reason_code || undefined}
    >
      {showReason && post.reason ? (
        <Text variant="meta" as="p" className={feedCard ? "hw-social-post__reason m2f-reason" : "hw-social-post__reason"}>
          {post.reason}
        </Text>
      ) : null}

      <div className="hw-social-post__main">
        {feedCard ? null : (
          <VoteControls
            label="Post vote"
            score={score}
            myVote={post.my_vote ?? 0}
            disabled={voting}
            onVote={onVote ? (vote) => onVote(post, vote) : undefined}
          />
        )}

        <div className="hw-social-post__content">
          <header className={feedCard ? "hw-social-post__header m2f-h" : "hw-social-post__header"}>
            <FlairAvatar author={post.author} name={authorName} className="hw-social-post__avatar" />
            <div className="hw-social-post__byline">
              <Text variant="title" as="h3" className="hw-social-post__author">
                <a
                  href={authorUrl}
                  className={
                    post.author?.username_effect
                      ? `hw-uname--${post.author.username_effect}`
                      : undefined
                  }
                >
                  {authorName}
                </a>
                <CosmeticBadge author={post.author} />
              </Text>
              <Text variant="meta" as="p" className="hw-social-post__when">
                {formatWhen(post.created_at)}
                {post.community ? (
                  <>
                    {" · "}
                    <a href={post.community.url}>{post.community.name}</a>
                  </>
                ) : null}
              </Text>
            </div>

            {canModerate ? (
              <PostMenu open={menuOpen} setOpen={setMenuOpen} askDelete={askDelete} />
            ) : null}
          </header>

          {collapseThread && (postUrl || onOpenPost) ? (
            <a
              className="hw-social-post__body-link"
              href={postUrl || "#"}
              onClick={(e) => openPost(e)}
            >
              <Text variant="body" as="span" className="hw-social-post__body">
                <SpoilerText text={post.body} />
              </Text>
            </a>
          ) : (
            <Text variant="body" as="p" className="hw-social-post__body">
              <SpoilerText text={post.body} />
            </Text>
          )}

          {post.tags && post.tags.length ? (
            <ul className="hw-social-post__tags" aria-label="Tags">
              {post.tags.map((tag) => (
                <li key={tag} className="hw-social-post__tag">
                  #{tag}
                </li>
              ))}
            </ul>
          ) : null}

          {post.story?.url ? (
            feedCard ? (
              <div className="md-well m2f-att">
                {post.story.cover ? (
                  <span className="ccv th">
                    <img src={post.story.cover} alt="" />
                  </span>
                ) : null}
                <div>
                  <h3>{post.story.title}</h3>
                  {post.story.genre || typeLabel ? (
                    <div className="md-meta">
                      {post.story.genre ? <span>{post.story.genre}</span> : null}
                      {typeLabel ? <span className={post.story.genre ? "md-dot" : undefined}>{typeLabel}</span> : null}
                    </div>
                  ) : null}
                </div>
                <a className="cbtn sm" href={post.story.url}>View story</a>
              </div>
            ) : (
              <a className="hw-social-post__story" href={post.story.url}>
                {post.story.title || "View story"}
              </a>
            )
          ) : null}

          <footer className={feedCard ? "hw-social-post__footer m2f-f" : "hw-social-post__footer"}>
            {feedCard ? (
              <VoteControls
                label="Post vote"
                score={score}
                myVote={post.my_vote ?? 0}
                disabled={voting}
                onVote={onVote ? (vote) => onVote(post, vote) : undefined}
              />
            ) : null}
            {collapseThread ? (
              <Button
                variant="ghost"
                size="small"
                className="hw-social-post__expand-btn"
                aria-expanded={showThread}
                disabled={threadLoading}
                onClick={toggleThread}
              >
                {threadLoading
                  ? "Loading thread..."
                  : showThread
                    ? "Hide thread"
                    : feedCard
                      ? `${replyCount} comments`
                      : replyCount > 0
                        ? `View thread (${replyCount})`
                        : "Show thread"}
              </Button>
            ) : null}
            {onReply && showThread ? (
              <Button
                variant="ghost"
                size="small"
                className="hw-social-post__reply-btn"
                onClick={() => (composerOpen && !replyTarget ? closeReply() : openReply(null))}
              >
                Reply
              </Button>
            ) : null}
            {canModerate ? (
              <Button
                variant="ghost"
                size="small"
                className="hw-social-post__delete-btn"
                onClick={(e) => {
                  e.stopPropagation();
                  askDelete("delete");
                }}
              >
                Delete
              </Button>
            ) : null}

          </footer>

          {showThread && composerOpen && onReply ? (
            <ReplyComposer
              replyTarget={replyTarget}
              replyBody={replyBody}
              commenting={commenting}
              onChangeBody={setReplyBody}
              onSubmit={submitReply}
              onClose={closeReply}
            />
          ) : null}

          {showThread && tree.length ? (
            <div className="hw-social-post__thread">
              {tree.map((node) => (
                <CommentThread
                  key={node.id}
                  node={node}
                  depth={0}
                  activeReplyId={replyTarget?.id ?? null}
                  voting={voting}
                  onVote={
                    onVoteComment ? (comment, vote) => onVoteComment(post, comment, vote) : undefined
                  }
                  onReplyClick={onReply ? (comment) => openReply(comment) : undefined}
                  onDelete={
                    onDeleteComment
                      ? (comment) => setPendingComment(comment)
                      : undefined
                  }
                  currentUserId={currentUserId}
                />
              ))}
            </div>
          ) : null}
          {showThread && !tree.length && threadLoading ? (
            <Text variant="meta" as="p" className="hw-social-post__thread-status">
              Loading replies...</Text>
          ) : null}
        </div>
      </div>
      <ConfirmDialog
        postId={post.id}
        pendingDelete={pendingDelete}
        pendingComment={pendingComment}
        onDismiss={() => {
          setPendingDelete(null);
          setPendingComment(null);
        }}
        onConfirm={pendingComment ? confirmCommentDelete : confirmDelete}
      />
    </article>
  );
}
