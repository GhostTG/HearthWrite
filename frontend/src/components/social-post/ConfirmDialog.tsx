import { createPortal } from "react-dom";
import { Button } from "../../primitives/Button";
import { Text } from "../../primitives/Text";
import type { PostCommentDTO } from "../../types/social";

type ConfirmDialogProps = {
  postId: number;
  pendingDelete: "delete" | "archive" | null;
  pendingComment: PostCommentDTO | null;
  onDismiss: () => void;
  onConfirm: () => void;
};

export function ConfirmDialog({ postId, pendingDelete, pendingComment, onDismiss, onConfirm }: ConfirmDialogProps) {
  if (!(pendingDelete || pendingComment) || typeof document === "undefined") return null;
  return createPortal(
    <div
              className="hw-social-post__confirm"
              role="dialog"
              aria-modal="true"
              aria-labelledby={`hw-post-confirm-${postId}`}
              onClick={(e) => {
                if (e.target === e.currentTarget) onDismiss()
              }}
            >
              <div className="hw-social-post__confirm-panel">
                <Text variant="title" as="h2" id={`hw-post-confirm-${postId}`}>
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
                    onClick={() => onDismiss()}
                  >
                    Cancel
                  </Button>
                  <Button
                    variant="primary"
                    className="hw-social-post__confirm-danger"
                    onClick={onConfirm}
                  >
                    {pendingDelete === "archive" && !pendingComment ? "Archive" : "Delete"}
                  </Button>
                </div>
              </div>
            </div>,
    document.body,
  );
}
