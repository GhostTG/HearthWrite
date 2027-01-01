import type { WpLibraryBootstrap } from "../../islands/library/bootstrap";
import { postRegistryAction } from "../../lib/registryAjax";
import type { LibraryListDTO } from "../../types/library";

type WpEnvelope<T> = {
  success?: boolean;
  data?: T;
};

type CreateListPayload = {
  list?: {
    id?: string;
    raw_id?: number;
    label?: string;
    description?: string;
    is_public?: boolean;
    share_url?: string;
    notes?: Record<string, string>;
    stories?: number[];
  };
  message?: string;
};

export type CreateListResult =
  | { ok: true; list: LibraryListDTO }
  | { ok: false; message: string };

export type ShelfStatusId =
  | "currently_reading"
  | "want_to_read"
  | "completed"
  | "on_hold"
  | "dropped"
  | "none";

function restHeaders(boot: WpLibraryBootstrap): Record<string, string> {
  return {
    "Content-Type": "application/json",
    "X-HW-Nonce": boot.nonce,
    ...(boot.restNonce ? { "X-WP-Nonce": boot.restNonce } : {}),
  };
}

/** `hw_create_custom_list` — shared by the desktop slab and the phone CTA. */
export async function createLibraryList(
  name: string,
  boot?: WpLibraryBootstrap | null,
): Promise<CreateListResult> {
  const trimmed = name.trim();
  if (!trimmed) return { ok: false, message: "Name your list first." };
  if (!boot?.nonce) {
    return {
      ok: true,
      list: {
        id: `local_${Date.now()}`,
        title: trimmed,
        description: "",
        is_public: false,
        share_url: `/collections/?rec_list=${Date.now()}`,
        notes: {},
        stories: [],
      },
    };
  }
  try {
    const { ok, data } = await postRegistryAction<WpEnvelope<CreateListPayload>>(
      "hw_create_custom_list",
      { name: trimmed },
      boot,
    );
    const list = data?.success ? data.data?.list : null;
    if (!ok || !list) {
      return { ok: false, message: data?.data?.message || "Could not create that list." };
    }
    return {
      ok: true,
      list: {
        id: String(list.id || `list_${Date.now()}`),
        raw_id: typeof list.raw_id === "number" ? list.raw_id : undefined,
        title: String(list.label || trimmed),
        description: String(list.description || ""),
        is_public: Boolean(list.is_public),
        share_url: list.share_url ? String(list.share_url) : undefined,
        notes: list.notes ?? {},
        stories: [],
      },
    };
  } catch (err) {
    console.error(err);
    return { ok: false, message: "Could not create that list. Try again." };
  }
}

export type UpdateLibraryListPatch = {
  is_public?: boolean;
  description?: string;
  title?: string;
  story_id?: number;
  note?: string;
  remove_story_id?: number;
  order?: number[];
};

export async function updateLibraryList(
  listId: string,
  patch: UpdateLibraryListPatch,
  boot?: WpLibraryBootstrap | null,
): Promise<{ ok: boolean; share_url?: string }> {
  if (!boot?.nonce) {
    return { ok: true };
  }
  const restBase = String(boot.restUrl || "/wp-json/").replace(/\/?$/, "/");
  try {
    const res = await fetch(`${restBase}hearthwrite/v1/lists/update`, {
      method: "POST",
      credentials: "same-origin",
      headers: restHeaders(boot),
      body: JSON.stringify({ list_id: listId, ...patch }),
    });
    if (!res.ok) return { ok: false };
    const json = (await res.json()) as { ok?: boolean; list?: { share_url?: string } };
    return { ok: Boolean(json?.ok), share_url: json?.list?.share_url };
  } catch (err) {
    console.error(err);
    return { ok: false };
  }
}

export async function deleteLibraryList(
  listId: string,
  boot?: WpLibraryBootstrap | null,
): Promise<boolean> {
  if (!boot?.nonce) return true;
  const restBase = String(boot.restUrl || "/wp-json/").replace(/\/?$/, "/");
  try {
    const res = await fetch(`${restBase}hearthwrite/v1/lists/delete`, {
      method: "POST",
      credentials: "same-origin",
      headers: restHeaders(boot),
      body: JSON.stringify({ list_id: listId }),
    });
    if (res.ok) {
      const json = (await res.json().catch(() => null)) as { ok?: boolean; deleted?: boolean } | null;
      return Boolean(json?.ok || json?.deleted);
    }
    const fallback = await postRegistryAction<{ success?: boolean }>(
      "hw_delete_custom_list",
      { list_id: listId },
      boot,
    );
    return fallback.ok && fallback.data?.success !== false;
  } catch (err) {
    console.error(err);
    return false;
  }
}

export async function reorderLibraryList(
  listId: string,
  order: number[],
  boot?: WpLibraryBootstrap | null,
): Promise<boolean> {
  if (!boot?.nonce) return true;
  const restBase = String(boot.restUrl || "/wp-json/").replace(/\/?$/, "/");
  try {
    const res = await fetch(`${restBase}hearthwrite/v1/lists/reorder`, {
      method: "POST",
      credentials: "same-origin",
      headers: restHeaders(boot),
      body: JSON.stringify({ list_id: listId, order }),
    });
    if (!res.ok) return false;
    const json = (await res.json().catch(() => null)) as { ok?: boolean } | null;
    return Boolean(json?.ok);
  } catch (err) {
    console.error(err);
    return false;
  }
}

export async function removeStoryFromCustomList(
  listId: string,
  storyId: number,
  boot?: WpLibraryBootstrap | null,
): Promise<boolean> {
  const res = await updateLibraryList(listId, { remove_story_id: storyId }, boot);
  return res.ok;
}

export async function toggleStoryInCustomList(
  listId: string,
  storyId: number,
  boot?: WpLibraryBootstrap | null,
): Promise<{ ok: boolean; active?: boolean }> {
  if (!boot?.nonce) return { ok: true, active: true };
  try {
    const { ok, data } = await postRegistryAction<WpEnvelope<{ active?: boolean }>>(
      "hw_toggle_custom_list_story",
      { list_id: listId, story_id: storyId },
      boot,
    );
    return { ok: ok && data?.success !== false, active: data?.data?.active };
  } catch (err) {
    console.error(err);
    return { ok: false };
  }
}

export async function setStoryShelfStatus(
  storyId: number,
  status: ShelfStatusId,
  boot?: WpLibraryBootstrap | null,
): Promise<boolean> {
  if (!boot?.nonce) return true;
  try {
    const { ok, data } = await postRegistryAction<{ success?: boolean }>(
      "hw_set_reader_status",
      { story_id: storyId, status },
      boot,
    );
    return ok && data?.success !== false;
  } catch (err) {
    console.error(err);
    return false;
  }
}

/** `hw_set_reader_status` with `none` clears the story from its status shelf. */
export async function removeStoryFromShelf(
  storyId: number,
  boot?: WpLibraryBootstrap | null,
): Promise<boolean> {
  return setStoryShelfStatus(storyId, "none", boot);
}
