import type { StoryManagerBoot } from "../../islands/story-manager/bootstrap";

export class ManagerRequestError extends Error {
  status: number;
  code: string;
  payload: Record<string, unknown>;

  constructor(message: string, status: number, code: string, payload: Record<string, unknown>) {
    super(message);
    this.status = status;
    this.code = code;
    this.payload = payload;
  }
}

type NonceFamily = "manager" | "chapters" | "story";

const REQUEST_TIMEOUT_MS = 15000;

export async function postManager(
  boot: StoryManagerBoot,
  action: string,
  fields: Record<string, string | string[] | File>,
  family: NonceFamily = "manager",
): Promise<Record<string, unknown>> {
  const body = new FormData();
  body.append("action", action);
  const nonce =
    family === "chapters" ? boot.nonce : family === "story" ? boot.storyNonce : boot.storyManagerNonce;
  body.append("nonce", nonce);
  if (!("story_id" in fields)) {
    body.append("story_id", String(boot.storyId));
  }
  Object.entries(fields).forEach(([key, value]) => {
    if (Array.isArray(value)) {
      if (value.length === 0) body.append(`${key}[]`, "");
      else value.forEach((item) => body.append(`${key}[]`, item));
      return;
    }
    body.append(key, value);
  });
  const controller = typeof AbortController !== "undefined" ? new AbortController() : null;
  const timer = controller ? window.setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS) : 0;
  let response: Response;
  try {
    response = await fetch(boot.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body,
      signal: controller?.signal,
    });
  } catch (err) {
    if (err instanceof DOMException && err.name === "AbortError") {
      throw new ManagerRequestError("Request timed out.", 408, "timeout", {});
    }
    throw err;
  } finally {
    if (timer) window.clearTimeout(timer);
  }
  let json: { success?: boolean; data?: Record<string, unknown> };
  try {
    json = (await response.json()) as { success?: boolean; data?: Record<string, unknown> };
  } catch {
    throw new ManagerRequestError("Unexpected server response.", response.status, "bad_json", {});
  }
  const data = json.data || {};
  if (!response.ok || !json.success) {
    throw new ManagerRequestError(
      String(data.message || "Request failed."),
      response.status,
      String(data.code || ""),
      data,
    );
  }
  return data;
}
export async function uploadPortrait(boot: Parameters<typeof postManager>[0], file: File) {
  const { media_id } = await postManager(boot, "hw_story_manager_media_upload", { file });
  const id = Number(media_id);
  if (!Number.isSafeInteger(id) || id < 1) throw new Error("The portrait could not be uploaded.");
  return id;
}
