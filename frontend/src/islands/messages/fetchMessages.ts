import type { DirectMessage, MessagesPayload } from "../../types/social";

function authHeaders(restNonce?: string, json = false): HeadersInit {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (json) headers["Content-Type"] = "application/json";
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  return headers;
}

export async function fetchMessages(
  endpoint: string,
  conversationId = 0,
  restNonce?: string,
  withUserId = 0,
): Promise<MessagesPayload> {
  const params = new URLSearchParams();
  if (conversationId > 0) params.set("c", String(conversationId));
  else if (withUserId > 0) params.set("u", String(withUserId));
  const qs = params.toString();
  const res = await fetch(qs ? `${endpoint}?${qs}` : endpoint, {
    credentials: "include",
    headers: authHeaders(restNonce),
  });
  if (!res.ok) throw new Error(`Messages failed: ${res.status}`);
  return (await res.json()) as MessagesPayload;
}

export type SendMessageResult = {
  ok: boolean;
  conversation_id: number;
  message?: DirectMessage;
  threads?: MessagesPayload["threads"];
  messages?: DirectMessage[];
};

export async function sendMessage(
  endpoint: string,
  body: string,
  conversationId = 0,
  withUserId = 0,
  restNonce?: string,
): Promise<SendMessageResult> {
  const res = await fetch(endpoint, {
    method: "POST",
    credentials: "include",
    headers: authHeaders(restNonce, true),
    body: JSON.stringify({
      body,
      conversation_id: conversationId > 0 ? conversationId : undefined,
      user_id: withUserId > 0 ? withUserId : undefined,
    }),
  });
  if (!res.ok) {
    let msg = `Send failed: ${res.status}`;
    try {
      const err = (await res.json()) as { message?: string };
      if (err?.message) msg = err.message;
    } catch {
      /* ignore */
    }
    throw new Error(msg);
  }
  return (await res.json()) as SendMessageResult;
}

export async function editMessage(
  endpoint: string,
  messageId: number,
  body: string,
  restNonce?: string,
): Promise<SendMessageResult> {
  const base = endpoint.replace(/\/?$/, "");
  const res = await fetch(`${base}/${messageId}`, {
    method: "PATCH",
    credentials: "include",
    headers: authHeaders(restNonce, true),
    body: JSON.stringify({ body }),
  });
  if (!res.ok) {
    let msg = `Edit failed: ${res.status}`;
    try {
      const err = (await res.json()) as { message?: string };
      if (err?.message) msg = err.message;
    } catch {
      /* ignore */
    }
    throw new Error(msg);
  }
  return (await res.json()) as SendMessageResult;
}

export async function deleteMessage(
  endpoint: string,
  messageId: number,
  restNonce?: string,
): Promise<SendMessageResult> {
  const base = endpoint.replace(/\/?$/, "");
  const res = await fetch(`${base}/${messageId}`, {
    method: "DELETE",
    credentials: "include",
    headers: authHeaders(restNonce),
  });
  if (!res.ok) {
    let msg = `Delete failed: ${res.status}`;
    try {
      const err = (await res.json()) as { message?: string };
      if (err?.message) msg = err.message;
    } catch {
      /* ignore */
    }
    throw new Error(msg);
  }
  return (await res.json()) as SendMessageResult;
}
