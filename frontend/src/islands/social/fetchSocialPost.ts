import type { PostDTO } from "../../types/social";

function authHeaders(restNonce?: string): HeadersInit {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  return headers;
}

export async function fetchSocialPost(
  endpoint: string,
  postId: number,
  restNonce?: string,
): Promise<PostDTO> {
  const base = endpoint.replace(/\/?$/, "/");
  const res = await fetch(`${base}${encodeURIComponent(String(postId))}`, {
    credentials: "include",
    headers: authHeaders(restNonce),
  });
  if (!res.ok) throw new Error(`Post ${postId} failed: ${res.status}`);
  const json = (await res.json()) as { post?: PostDTO };
  if (!json.post?.id) throw new Error("Post not found.");
  return json.post;
}
