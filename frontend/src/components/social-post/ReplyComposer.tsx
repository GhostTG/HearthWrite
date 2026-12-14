import { Button } from "../../primitives/Button";
import { Text } from "../../primitives/Text";
import type { PostCommentDTO } from "../../types/social";

type ReplyComposerProps = {
  replyTarget: PostCommentDTO | null;
  replyBody: string;
  commenting: boolean;
  onChangeBody: (value: string) => void;
  onSubmit: () => void;
  onClose: () => void;
};

export function ReplyComposer({
  replyTarget,
  replyBody,
  commenting,
  onChangeBody,
  onSubmit,
  onClose,
}: ReplyComposerProps) {
  return (
    <div className="hw-social-post__composer">
      {replyTarget ? (
        <Text variant="meta" as="p" className="hw-social-post__composer-target">
          Replying to {replyTarget.author?.name || "Member"}
          <Button
            variant="quiet"
            size="small"
            className="hw-social-post__composer-cancel"
            onClick={onClose}
          >
            Cancel
          </Button>
        </Text>
      ) : null}
      <textarea
        className="hw-social-post__composer-input hw-input"
        value={replyBody}
        onChange={(e) => onChangeBody(e.target.value)}
        rows={2}
        placeholder={replyTarget ? "Write a reply…" : "Add a comment…"}
      />
      <div className="hw-social-post__composer-actions">
        <Button
          variant="primary"
          size="small"
          onClick={onSubmit}
          disabled={!replyBody.trim() || commenting}
        >
          {commenting ? "Posting…" : "Reply"}
        </Button>
        {!replyTarget ? (
          <Button variant="secondary" size="small" onClick={onClose}>
            Cancel
          </Button>
        ) : null}
      </div>
    </div>
  );
}
