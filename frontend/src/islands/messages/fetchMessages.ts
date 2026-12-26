import type { DirectMessage, MessagesPayload } from "../../types/social";

export type SendMessageResult = {
  ok: boolean;
  conversation_id: number;
  message?: DirectMessage;
  threads?: MessagesPayload["threads"];
  messages?: DirectMessage[];
};

async function req<T>(url: string, label: string, restNonce?: string, method = "GET", body?: unknown): Promise<T> {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (body !== undefined) headers["Content-Type"] = "application/json";
  if (restNonce) headers["X-WP-Nonce"] = restNonce;
  const res = await fetch(url, { method, credentials: "include", headers, body: body !== undefined ? JSON.stringify(body) : undefined });
  if (!res.ok) {
    let msg = `${label} failed: ${res.status}`;
    try { const e = (await res.json()) as { message?: string }; if (e?.message) msg = e.message; } catch { /* ignore */ }
    throw new Error(msg);
  }
  return (await res.json()) as T;
}

export function fetchMessages(endpoint: string, conversationId = 0, restNonce?: string, withUserId = 0): Promise<MessagesPayload> {
  const qs = conversationId > 0 ? `c=${conversationId}` : withUserId > 0 ? `u=${withUserId}` : "";
  return req<MessagesPayload>(qs ? `${endpoint}?${qs}` : endpoint, "Messages", restNonce);
}

export function sendMessage(endpoint: string, body: string, conversationId = 0, withUserId = 0, restNonce?: string): Promise<SendMessageResult> {
  return req<SendMessageResult>(endpoint, "Send", restNonce, "POST", {
    body,
    conversation_id: conversationId > 0 ? conversationId : undefined,
    user_id: withUserId > 0 ? withUserId : undefined,
  });
}

export function editMessage(endpoint: string, messageId: number, body: string, restNonce?: string): Promise<SendMessageResult> {
  return req<SendMessageResult>(`${endpoint.replace(/\/?$/, "")}/${messageId}`, "Edit", restNonce, "PATCH", { body });
}

export function deleteMessage(endpoint: string, messageId: number, restNonce?: string): Promise<SendMessageResult> {
  return req<SendMessageResult>(`${endpoint.replace(/\/?$/, "")}/${messageId}`, "Delete", restNonce, "DELETE");
}
