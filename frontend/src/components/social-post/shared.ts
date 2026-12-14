import type { PostCommentDTO } from "../../types/social";

export type VoteValue = 1 | -1;

export const FEED_TYPE_LABEL: Record<string, string> = {
  writing_update: "Writing update",
  reading_update: "Reading update",
  discussion: "Discussion",
  poll: "Poll",
};

export function formatWhen(iso: string): string {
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

export function netScore(score: number | undefined, up: number | undefined, down: number | undefined): number {
  if (typeof score === "number") return score;
  return (up || 0) - (down || 0);
}

export type CommentTreeNode = PostCommentDTO & { children: CommentTreeNode[] };

export function buildCommentTree(comments: PostCommentDTO[]): CommentTreeNode[] {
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
