import { useEffect, useMemo, useState } from "react";
import { createPortal } from "react-dom";
import { Button } from "../primitives/Button";
import { Icon } from "../primitives/Icon";
import { Text } from "../primitives/Text";
import type { PostCommentDTO, PostDTO, SocialUserCard } from "../types/social";
import "./social-post.css";
import "./room-cards.css";

type VoteValue = 1 | -1;

const FEED_TYPE_LABEL: Record<string, string> = {
  writing_update: "Writing update",
  reading_update: "Reading update",
  discussion: "Discussion",
  poll: "Poll",
};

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

function formatWhen(iso: string): string {
  if (!iso) return "";
  const d = new Date(iso.includes("T") ? iso : iso.replace(" ", "T"));
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString(undefined, {
    month: "short",
    day: "numeric",
    hour: "numeric",
    minute: "2-digit",
  });
}

function CosmeticBadge({ author }: { author?: SocialUserCard | null }) {
  if (author?.cosmetic_badge_url) {
    return (
      <span className="hw-cosmetic-badge" aria-hidden="true">
        <img className="hw-cosmetic-badge__img" src={author.cosmetic_badge_url} alt="" />
      </span>
    );
  }
  if (author?.cosmetic_badge_key) {
    return (
      <span
        className={`hw-cosmetic-badge hw-cosmetic-badge--glyph hw-cosmetic-badge--${author.cosmetic_badge_key}`}
        aria-hidden="true"
      />
    );
  }
  return null;
}

function FlairAvatar({
  author,
  name,
  className,
}: {
  author?: SocialUserCard | null;
  name: string;
  className?: string;
}) {
  const pack = author?.cosmetic_pack ? ` hw-cosmetic-pack hw-cosmetic-pack--${author.cosmetic_pack}` : "";
  if (!author?.avatar) {
    return (
      <span
        className={`hw-flair-avatar ${className || ""} hw-social-post__avatar--fallback`}
        aria-hidden="true"
      >
        {name.slice(0, 1).toUpperCase()}
      </span>
    );
  }
  return (
    <span className={`hw-flair-avatar${pack} ${className || ""}`}>
      <img className="hw-profile__avatar" src={author.avatar} alt="" />
      {author.frame_url ? (
        <span className="hw-cosmetic-frame" aria-hidden="true">
          <img className="hw-cosmetic-frame__img" src={author.frame_url} alt="" />
        </span>
      ) : null}
    </span>
  );
}

function netScore(score: number | undefined, up: number | undefined, down: number | undefined): number {
  if (typeof score === "number") return score;
  return (up || 0) - (down || 0);
}

type CommentTreeNode = PostCommentDTO & { children: CommentTreeNode[] };

function buildCommentTree(comments: PostCommentDTO[]): CommentTreeNode[] {
  const nodes = new Map<number, CommentTreeNode>();
  comments.forEach((c) => nodes.set(c.id, { ...c, children: [] }));
  const roots: CommentTreeNode[] = [];
  nodes.forEach((node) => {
    const parent = node.parent_id ? nodes.get(node.parent_id) : undefined;
    if (parent) parent.children.push(node);
    else roots.push(node);
  });
  return roots;
}

type VoteControlsProps = {
  score: number;
  myVote: -1 | 0 | 1;
  disabled?: boolean;
  onVote?: (vote: VoteValue) => void;
  size?: "sm" | "md";
  label: string;
};

function VoteControls({ score, myVote, disabled, onVote, size = "md", label }: VoteControlsProps) {
  return (
    <div
      className={`hw-social-vote hw-social-vote--${size}`}
      role="group"
      aria-label={label}
    >
      <button
        type="button"
        className={`hw-social-vote__btn hw-social-vote__btn--up${myVote === 1 ? " is-active" : ""}`}
        disabled={!onVote || disabled}
        aria-pressed={myVote === 1}
        aria-label="Upvote"
        onClick={() => onVote?.(1)}
      >
        <Icon name="chevron-up" size="sm" />
      </button>
      <span className="hw-social-vote__score" aria-live="polite">
        {score}
      </span>
      <button
        type="button"
        className={`hw-social-vote__btn hw-social-vote__btn--down${myVote === -1 ? " is-active" : ""}`}
        disabled={!onVote || disabled}
        aria-pressed={myVote === -1}
        aria-label="Downvote"
        onClick={() => onVote?.(-1)}
      >
        <Icon name="chevron-down" size="sm" />
      </button>
    </div>
  );
}

type CommentThreadProps = {
  node: CommentTreeNode;
  depth: number;
  activeReplyId: number | null;
  onVote?: (comment: PostCommentDTO, vote: VoteValue) => void;
  onReplyClick?: (comment: PostCommentDTO) => void;
  onDelete?: (comment: PostCommentDTO) => void;
  currentUserId?: number;
  voting?: boolean;
};

function CommentThread({
  node,
  depth,
  activeReplyId,
  onVote,
  onReplyClick,
  onDelete,
  currentUserId,
  voting,
}: CommentThreadProps) {
  const authorName = node.author?.name || "Member";
  const authorUrl = node.author?.url || "#";
  const isReplyTarget = activeReplyId === node.id;
  const canDelete =
    !!onDelete &&
    (!!node.can_moderate || (!!currentUserId && node.author?.id === currentUserId));
  return (
    <div
      className={`hw-social-comment${isReplyTarget ? " is-reply-target" : ""}`}
      data-hw-comment-id={node.id}
      data-hw-depth={depth}
    >
      <div className="hw-social-comment__row">
        <VoteControls
          size="sm"
          label="Comment vote"
          score={netScore(node.score, node.up_count, node.down_count)}
          myVote={node.my_vote ?? 0}
          disabled={voting}
          onVote={onVote ? (vote) => onVote(node, vote) : undefined}
        />
        <div className="hw-social-comment__body">
          <div className="hw-social-comment__head">
            <FlairAvatar author={node.author} name={authorName} className="hw-social-comment__avatar" />
            <a
              className={`hw-social-comment__author${
                node.author?.username_effect ? ` hw-uname--${node.author.username_effect}` : ""
              }`}
              href={authorUrl}
            >
              {authorName}
            </a>
            <CosmeticBadge author={node.author} />
            <Text variant="meta" as="span" className="hw-social-comment__when">
              {formatWhen(node.created_at)}
            </Text>
            {canDelete ? (
              <button
                type="button"
                className="hw-social-comment__delete"
                onPointerDown={(e) => {
                  e.preventDefault();
                  e.stopPropagation();
                  onDelete?.(node);
                }}
              >
                Delete
              </button>
            ) : null}
          </div>
          <p className="hw-social-comment__text">{node.body}</p>
          {onReplyClick ? (
            <button
              type="button"
              className="hw-social-comment__reply"
              onClick={() => onReplyClick(node)}
            >
              Reply
            </button>
          ) : null}
        </div>
      </div>
      {node.children.length ? (
        <div className="hw-social-comment__children">
          {node.children.map((child) => (
            <CommentThread
              key={child.id}
              node={child}
              depth={depth + 1}
              activeReplyId={activeReplyId}
              onVote={onVote}
              onReplyClick={onReplyClick}
              onDelete={onDelete}
              currentUserId={currentUserId}
              voting={voting}
            />
          ))}
        </div>
      ) : null}
    </div>
  );
}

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

  useEffect(() => {
    setFetchedComments(null);
    setThreadOpen(!collapseThread);
    setThreadLoading(false);
  }, [post.id, collapseThread]);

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
              <div className="hw-social-post__menu">
                <button
                  type="button"
                  className="hw-social-post__menu-btn"
                  aria-haspopup="menu"
                  aria-expanded={menuOpen}
                  aria-label="Post actions"
                  onClick={() => setMenuOpen((v) => !v)}
                >
                  <span aria-hidden="true">⋯</span>
                </button>
                {menuOpen ? (
                  <div className="hw-social-post__menu-list" role="menu">
                    <button
                      type="button"
                      role="menuitem"
                      className="hw-social-post__menu-item"
                      onPointerDown={(e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        setMenuOpen(false);
                        askDelete("archive");
                      }}
                    >
                      Archive
                    </button>
                    <button
                      type="button"
                      role="menuitem"
                      className="hw-social-post__menu-item hw-social-post__menu-item--danger"
                      onPointerDown={(e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        setMenuOpen(false);
                        askDelete("delete");
                      }}
                    >
                      Delete
                    </button>
                  </div>
                ) : null}
              </div>
            ) : null}
          </header>

          {collapseThread && (postUrl || onOpenPost) ? (
            <a
              className="hw-social-post__body-link"
              href={postUrl || "#"}
              onClick={(e) => openPost(e)}
            >
              <Text variant="body" as="span" className="hw-social-post__body">
                {post.body}
              </Text>
            </a>
          ) : (
            <Text variant="body" as="p" className="hw-social-post__body">
              {post.body}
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
            <div className="hw-social-post__composer">
              {replyTarget ? (
                <Text variant="meta" as="p" className="hw-social-post__composer-target">
                  Replying to {replyTarget.author?.name || "Member"}
                  <Button
                    variant="quiet"
                    size="small"
                    className="hw-social-post__composer-cancel"
                    onClick={closeReply}
                  >
                    Cancel
                  </Button>
                </Text>
              ) : null}
              <textarea
                className="hw-social-post__composer-input hw-input"
                value={replyBody}
                onChange={(e) => setReplyBody(e.target.value)}
                rows={2}
                placeholder={replyTarget ? "Write a reply…" : "Add a comment…"}
              />
              <div className="hw-social-post__composer-actions">
                <Button
                  variant="primary"
                  size="small"
                  onClick={submitReply}
                  disabled={!replyBody.trim() || commenting}
                >
                  {commenting ? "Posting…" : "Reply"}
                </Button>
                {!replyTarget ? (
                  <Button variant="secondary" size="small" onClick={closeReply}>
                    Cancel
                  </Button>
                ) : null}
              </div>
            </div>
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
      {(pendingDelete || pendingComment) && typeof document !== "undefined"
        ? createPortal(
            <div
              className="hw-social-post__confirm"
              role="dialog"
              aria-modal="true"
              aria-labelledby={`hw-post-confirm-${post.id}`}
              onClick={(e) => {
                if (e.target === e.currentTarget) {
                  setPendingDelete(null);
                  setPendingComment(null);
                }
              }}
            >
              <div className="hw-social-post__confirm-panel">
                <Text variant="title" as="h2" id={`hw-post-confirm-${post.id}`}>
                  {pendingComment
                    ? "Delete this reply?"
                    : pendingDelete === "archive"
                      ? "Archive this post?"
                      : "Delete this post?"}
                </Text>
                <Text variant="body" as="p">
                  {pendingComment
                    ? "This removes the reply from the thread. This cannot be undone."
                    : pendingDelete === "archive"
                      ? "It will be hidden from the room. You can still reach it from moderation later."
                      : "This removes the post and its replies from the room. This cannot be undone."}
                </Text>
                <div className="hw-social-post__confirm-actions">
                  <Button
                    variant="ghost"
                    onClick={() => {
                      setPendingDelete(null);
                      setPendingComment(null);
                    }}
                  >
                    Cancel
                  </Button>
                  <Button
                    variant="primary"
                    className="hw-social-post__confirm-danger"
                    onClick={pendingComment ? confirmCommentDelete : confirmDelete}
                  >
                    {pendingDelete === "archive" && !pendingComment ? "Archive" : "Delete"}
                  </Button>
                </div>
              </div>
            </div>,
            document.body,
          )
        : null}
    </article>
  );
}
