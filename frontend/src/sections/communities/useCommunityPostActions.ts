import { useCallback } from "react";
import type { Dispatch, SetStateAction } from "react";
import type { WpCommunitiesBootstrap } from "../../islands/communities/bootstrap";
import { postAjax } from "../../lib/socialAjax";
import type { CommunityRoomPayload, PostCommentDTO, PostDTO } from "../../types/social";
import { applyVote, patchDiscussion, syncCommunityUrl } from "./communitiesUrl";

type Args = {
  boot: WpCommunitiesBootstrap;
  postId: number;
  roomSlug: string;
  showToast: (message: string, kind?: "ok" | "err") => void;
  setBusyId: Dispatch<SetStateAction<string | null>>;
  setPostId: Dispatch<SetStateAction<number>>;
  setFocusPost: Dispatch<SetStateAction<PostDTO | null>>;
  setRoom: Dispatch<SetStateAction<CommunityRoomPayload | null>>;
};

export function useCommunityPostActions({
  boot,
  postId,
  roomSlug,
  showToast,
  setBusyId,
  setPostId,
  setFocusPost,
  setRoom,
}: Args) {
  const requireLogin = useCallback(() => {
    if (boot.loggedIn) return false;
    if (boot.loginUrl) window.location.href = boot.loginUrl;
    return true;
  }, [boot.loggedIn, boot.loginUrl]);

  const votePost = useCallback(
    async (post: PostDTO, vote: 1 | -1) => {
      if (requireLogin()) return;
      setBusyId(`post:${post.id}`);
      const result = await postAjax<{
        mine: -1 | 0 | 1;
        score: number;
        up_count: number;
        down_count: number;
      }>("hw_social_vote", { target_type: "post", target_id: post.id, vote }, boot);
      setBusyId(null);
      if (!result.ok || !result.data) {
        showToast(result.message || "Could not vote.", "err");
        return;
      }
      const data = result.data;
      patchDiscussion(setFocusPost, setRoom, post.id, (row) => applyVote(row, post.id, data));
    },
    [boot, requireLogin, showToast, setBusyId, setFocusPost, setRoom],
  );

  const voteComment = useCallback(
    async (post: PostDTO, comment: PostCommentDTO, vote: 1 | -1) => {
      if (requireLogin()) return;
      setBusyId(`comment:${comment.id}`);
      const result = await postAjax<{
        mine: -1 | 0 | 1;
        score: number;
        up_count: number;
        down_count: number;
      }>("hw_social_vote", { target_type: "comment", target_id: comment.id, vote }, boot);
      setBusyId(null);
      if (!result.ok || !result.data) {
        showToast(result.message || "Could not vote.", "err");
        return;
      }
      const data = result.data;
      patchDiscussion(setFocusPost, setRoom, post.id, (row) => ({
        ...row,
        comments: (row.comments || []).map((cm) => applyVote(cm, comment.id, data)),
      }));
    },
    [boot, requireLogin, showToast, setBusyId, setFocusPost, setRoom],
  );

  const replyToPost = useCallback(
    async (post: PostDTO, body: string, parentId?: number) => {
      if (requireLogin()) return;
      setBusyId(`post:${post.id}`);
      const result = await postAjax<{ comment_id: number; comment: PostCommentDTO }>(
        "hw_social_post_comment",
        { post_id: post.id, body, parent_id: parentId },
        boot,
      );
      setBusyId(null);
      if (!result.ok || !result.data?.comment) {
        showToast(result.message || "Could not reply.", "err");
        return;
      }
      const comment = result.data.comment;
      patchDiscussion(setFocusPost, setRoom, post.id, (row) => ({
        ...row,
        comments: [...(row.comments || []), comment],
        comment_count: (row.comment_count || 0) + 1,
      }));
    },
    [boot, requireLogin, showToast, setBusyId, setFocusPost, setRoom],
  );

  const deletePost = useCallback(
    async (post: PostDTO, mode: "delete" | "archive") => {
      if (requireLogin()) return;
      setBusyId(`post:${post.id}`);
      const result = await postAjax<{ ok: boolean; status: string }>(
        "hw_social_post_delete",
        { post_id: post.id, mode },
        boot,
      );
      setBusyId(null);
      if (!result.ok) {
        showToast(result.message || "Could not update post.", "err");
        return;
      }
      showToast(mode === "archive" ? "Post archived." : "Post deleted.");
      if (postId === post.id) {
        setPostId(0);
        setFocusPost(null);
        if (roomSlug) syncCommunityUrl(roomSlug, "discussion", "replace", 0);
      }
      setRoom((prev) => {
        if (!prev) return prev;
        return {
          ...prev,
          discussion: prev.discussion.filter((row) => row.id !== post.id),
        };
      });
    },
    [boot, postId, requireLogin, roomSlug, showToast, setBusyId, setFocusPost, setRoom, setPostId],
  );

  const deleteComment = useCallback(
    async (post: PostDTO, comment: PostCommentDTO) => {
      if (requireLogin()) return;
      setBusyId(`post:${post.id}`);
      const result = await postAjax("hw_social_comment_delete", {
        comment_id: comment.id,
      }, boot);
      setBusyId(null);
      if (!result.ok) {
        showToast(result.message || "Could not delete comment.", "err");
        return;
      }
      showToast("Comment deleted.");
      patchDiscussion(setFocusPost, setRoom, post.id, (row) => ({
        ...row,
        comments: (row.comments || []).filter((c) => c.id !== comment.id),
        comment_count: Math.max(0, (row.comment_count || 0) - 1),
      }));
    },
    [boot, requireLogin, showToast, setBusyId, setFocusPost, setRoom],
  );

  return { votePost, voteComment, replyToPost, deletePost, deleteComment };
}
