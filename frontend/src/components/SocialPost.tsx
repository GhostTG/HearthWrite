import { useMemo, useState } from "react";
import { Button } from "../primitives/Button";
import { Text } from "../primitives/Text";
import type { PostCommentDTO, PostDTO, SocialUserCard } from "../types/social";
import "./social-post.css";

type VoteValue = 1 | -1;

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
        <span aria-hidden="true">▲</span>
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
        <span aria-hidden="true">▼</span>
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
  voting?: boolean;
};

function CommentThread({
  node,
  depth,
  activeReplyId,
  onVote,
  onReplyClick,
  onDelete,
  voting,
}: CommentThreadProps) {
  const authorName = node.author?.name || "Member";
  const authorUrl = node.author?.url || "#";
  const isReplyTarget = activeReplyId === node.id;
  const canDelete = !!node.can_moderate && !!onDelete;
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
                onClick={() => onDelete?.(node)}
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
  showReason = true,
  collapseThread = true,
}: SocialPostProps) {
  const authorName = post.author?.name || "Member";
  const authorUrl = post.author?.url || "#";

  const [menuOpen, setMenuOpen] = useState(false);
  const [composerOpen, setComposerOpen] = useState(false);
  const [replyTarget, setReplyTarget] = useState<PostCommentDTO | null>(null);
  const [replyBody, setReplyBody] = useState("");
  const [threadOpen, setThreadOpen] = useState(!collapseThread);

  const comments = post.comments || [];
  const tree = useMemo(() => buildCommentTree(comments), [comments]);
  const canModerate = !!post.can_moderate && !!onDelete;
  const score = netScore(post.score, post.up_count, post.down_count);
  const replyCount = comments.length;
  const showThread = threadOpen || !collapseThread;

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

  const submitReply = () => {
    const body = replyBody.trim();
    if (!body || !onReply) return;
    onReply(post, body, replyTarget?.id);
    closeReply();
  };

  return (
    <article
      className={`hw-social-post${showThread ? " is-expanded" : " is-collapsed"}`}
      data-hw-post-id={post.id}
      data-hw-reason={post.reason_code || undefined}
    >
      {showReason && post.reason ? (
        <Text variant="meta" as="p" className="hw-social-post__reason">
          {post.reason}
        </Text>
      ) : null}

      <div className="hw-social-post__main">
        <VoteControls
          label="Post vote"
          score={score}
          myVote={post.my_vote ?? 0}
          disabled={voting}
          onVote={onVote ? (vote) => onVote(post, vote) : undefined}
        />

        <div className="hw-social-post__content">
          <header className="hw-social-post__header">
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
                      onClick={() => {
                        setMenuOpen(false);
                        onDelete?.(post, "archive");
                      }}
                    >
                      Archive
                    </button>
                    <button
                      type="button"
                      role="menuitem"
                      className="hw-social-post__menu-item hw-social-post__menu-item--danger"
                      onClick={() => {
                        setMenuOpen(false);
                        onDelete?.(post, "delete");
                      }}
                    >
                      Delete
                    </button>
                  </div>
                ) : null}
              </div>
            ) : null}
          </header>

          <button
            type="button"
            className="hw-social-post__body-btn"
            onClick={() => {
              if (collapseThread && (replyCount > 0 || onReply)) {
                setThreadOpen((v) => !v);
              }
            }}
            disabled={!collapseThread || (replyCount === 0 && !onReply)}
          >
            <Text variant="body" as="span" className="hw-social-post__body">
              {post.body}
            </Text>
          </button>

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
            <a className="hw-social-post__story" href={post.story.url}>
              {post.story.title || "View story"}
            </a>
          ) : null}

          <footer className="hw-social-post__footer">
            {collapseThread && (replyCount > 0 || onReply) ? (
              <Button
                variant="ghost"
                size="small"
                className="hw-social-post__expand-btn"
                aria-expanded={showThread}
                onClick={() => setThreadOpen((v) => !v)}
              >
                {showThread
                  ? "Hide thread"
                  : replyCount > 0
                    ? `View thread (${replyCount})`
                    : "Open thread"}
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
            {!showThread && replyCount > 0 ? (
              <Text variant="meta" as="span" className="hw-social-post__comments">
                {replyCount} {replyCount === 1 ? "reply" : "replies"}
              </Text>
            ) : null}
          </footer>

          {showThread && composerOpen && onReply ? (
            <div className="hw-social-post__composer">
              {replyTarget ? (
                <Text variant="meta" as="p" className="hw-social-post__composer-target">
                  Replying to {replyTarget.author?.name || "Member"}
                  <button
                    type="button"
                    className="hw-social-post__composer-cancel"
                    onClick={closeReply}
                  >
                    Cancel
                  </button>
                </Text>
              ) : null}
              <textarea
                className="hw-social-post__composer-input"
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
                  <Button variant="ghost" size="small" onClick={closeReply}>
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
                      ? (comment) => onDeleteComment(post, comment)
                      : undefined
                  }
                />
              ))}
            </div>
          ) : null}
        </div>
      </div>
    </article>
  );
}
