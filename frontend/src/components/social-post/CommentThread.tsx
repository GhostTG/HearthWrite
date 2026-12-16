import { Text } from "../../primitives/Text";
import type { PostCommentDTO } from "../../types/social";
import { CosmeticBadge, FlairAvatar, VoteControls } from "./atoms";
import { formatWhen, netScore, type CommentTreeNode, type VoteValue } from "./shared";
import { SpoilerText } from "./SpoilerText";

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

export function CommentThread({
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
        <div className="hw-social-comment__avatar-col">
          <FlairAvatar author={node.author} name={authorName} className="hw-social-comment__avatar" />
        </div>
        <div className="hw-social-comment__body">
          <div className="hw-social-comment__head">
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
          <p className="hw-social-comment__text"><SpoilerText text={node.body} /></p>
          <div className="hw-social-comment__actions">
            <VoteControls
              size="sm"
              label="Comment vote"
              score={netScore(node.score, node.up_count, node.down_count)}
              myVote={node.my_vote ?? 0}
              disabled={voting}
              onVote={onVote ? (vote) => onVote(node, vote) : undefined}
            />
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
