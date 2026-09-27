import { useState } from "react";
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

type LibraryListCtaProps = {
  boot?: WpLibraryBootstrap | null;
  loggedIn: boolean;
  onCreated?: (list: LibraryListDTO) => void;
  onToast?: (message: string, tone?: "ok" | "err") => void;
};

function FooterArt() {
  return (
    <svg
      className="hw-library-list-cta__art"
      viewBox="0 0 160 120"
      width="160"
      height="120"
      aria-hidden="true"
      focusable="false"
    >
      <defs>
        <linearGradient id="hwLibCtaWarm" x1="0%" y1="0%" x2="100%" y2="100%">
          <stop offset="0%" stopColor="#c9724f" />
          <stop offset="55%" stopColor="#b85c3a" />
          <stop offset="100%" stopColor="#8f3f28" />
        </linearGradient>
        <linearGradient id="hwLibCtaCream" x1="0%" y1="100%" x2="80%" y2="0%">
          <stop offset="0%" stopColor="#f3e6d8" />
          <stop offset="100%" stopColor="#e8d2bc" />
        </linearGradient>
      </defs>
      <rect x="0" y="0" width="160" height="120" fill="url(#hwLibCtaCream)" opacity="0.35" />
      <path d="M28 118 V58 a36 36 0 0 1 72 0 V118" fill="url(#hwLibCtaWarm)" opacity="0.92" />
      <path d="M48 118 V68 a24 24 0 0 1 48 0 V118" fill="#f6ebe0" opacity="0.88" />
      <circle cx="118" cy="38" r="22" fill="url(#hwLibCtaWarm)" opacity="0.85" />
      <circle cx="118" cy="38" r="12" fill="#f3e6d8" opacity="0.9" />
      <circle cx="138" cy="78" r="16" fill="#a64d33" opacity="0.75" />
      <circle cx="138" cy="78" r="7" fill="#f6ebe0" opacity="0.85" />
      <path d="M8 118 V78 a18 18 0 0 1 36 0 V118" fill="#c9724f" opacity="0.55" />
      <line x1="96" y1="18" x2="96" y2="108" stroke="#8f3f28" strokeWidth="1.2" opacity="0.35" />
      <line x1="104" y1="28" x2="104" y2="108" stroke="#8f3f28" strokeWidth="1" opacity="0.25" />
      <circle cx="72" cy="42" r="5" fill="#b85c3a" opacity="0.7" />
    </svg>
  );
}

/** Phone Library footer CTA — create a custom list. */
export function LibraryListCta({ boot, loggedIn, onCreated, onToast }: LibraryListCtaProps) {
  const [busy, setBusy] = useState(false);
  const [open, setOpen] = useState(false);
  const [name, setName] = useState("");

  const create = async () => {
    const trimmed = name.trim();
    if (!trimmed || busy) return;
    setBusy(true);
    try {
      if (!boot?.nonce) {
        const local: LibraryListDTO = {
          id: `local_${Date.now()}`,
          title: trimmed,
          stories: [],
        };
        onCreated?.(local);
        onToast?.(`Created "${trimmed}"`, "ok");
        setName("");
        setOpen(false);
        return;
      }
      const { ok, data } = await postRegistryAction<WpEnvelope<CreateListPayload>>(
        "hw_create_custom_list",
        { name: trimmed },
        boot,
      );
      const list = data?.success ? data.data?.list : null;
      if (!ok || !list) {
        onToast?.(data?.data?.message || "Could not create that list.", "err");
        return;
      }
      onCreated?.({
        id: String(list.id || `list_${Date.now()}`),
        title: String(list.label || trimmed),
        stories: [],
      });
      onToast?.(`Created "${list.label || trimmed}"`, "ok");
      setName("");
      setOpen(false);
    } catch (err) {
      console.error(err);
      onToast?.("Could not create that list. Try again.", "err");
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="hw-library-list-cta" data-hw-section="library.lists">
      <div className="hw-library-list-cta__card">
        <div className="hw-library-list-cta__copy">
          <h2 className="hw-library-list-cta__title">Create a list for any mood.</h2>
          <p className="hw-library-list-cta__sub">
            Organize stories your way, from genres to reading goals.
          </p>
          {open ? (
            <form
              className="hw-library-list-cta__form"
              onSubmit={(event) => {
                event.preventDefault();
                void create();
              }}
            >
              <label className="hw-library-list-cta__label" htmlFor="hw-library-new-list">
                List name
              </label>
              <input
                id="hw-library-new-list"
                className="hw-library-list-cta__input"
                type="text"
                value={name}
                onChange={(event) => setName(event.target.value)}
                placeholder="Rainy-day rereads"
                maxLength={80}
                autoComplete="off"
                disabled={busy}
              />
              <div className="hw-library-list-cta__form-actions">
                <button
                  type="button"
                  className="hw-library-list-cta__cancel"
                  onClick={() => {
                    setOpen(false);
                    setName("");
                  }}
                  disabled={busy}
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="hw-library-list-cta__submit"
                  disabled={busy || !name.trim()}
                >
                  {busy ? "Creating..." : "Create"}
                </button>
              </div>
              {!loggedIn ? (
                <p className="hw-library-list-cta__hint">
                  Sign in to keep custom lists with your account.
                </p>
              ) : null}
            </form>
          ) : (
            <button type="button" className="hw-library-list-cta__btn" onClick={() => setOpen(true)}>
              <span aria-hidden="true">+</span> New Custom List
            </button>
          )}
        </div>
        <FooterArt />
      </div>
    </section>
  );
}