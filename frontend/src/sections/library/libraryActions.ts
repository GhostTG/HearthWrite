import type { WpLibraryBootstrap } from "../../islands/library/bootstrap";
import { postRegistryAction } from "../../lib/registryAjax";
import type { LibraryListDTO } from "../../types/library";

type WpEnvelope<T> = {
  success?: boolean;
  data?: T;
};

type CreateListPayload = {
  list?: { id?: string; label?: string; stories?: number[] };
  message?: string;
};

export type CreateListResult =
  | { ok: true; list: LibraryListDTO }
  | { ok: false; message: string };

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
      list: { id: `local_${Date.now()}`, title: trimmed, stories: [] },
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
        title: String(list.label || trimmed),
        stories: [],
      },
    };
  } catch (err) {
    console.error(err);
    return { ok: false, message: "Could not create that list. Try again." };
  }
}

/** `hw_set_reader_status` with `none` clears the story from its status shelf. */
export async function removeStoryFromShelf(
  storyId: number,
  boot?: WpLibraryBootstrap | null,
): Promise<boolean> {
  if (!boot?.nonce) return true;
  try {
    const { ok, data } = await postRegistryAction<{ success?: boolean }>(
      "hw_set_reader_status",
      { story_id: storyId, status: "none" },
      boot,
    );
    return ok && data?.success !== false;
  } catch (err) {
    console.error(err);
    return false;
  }
}
