import { createPortal } from "react-dom";
import { Surface } from "../../primitives/Surface";
import { Button } from "../../primitives/Button";
import { Cluster } from "../../primitives/Cluster";
import { Stack } from "../../primitives/Stack";
import { Text } from "../../primitives/Text";
import type { CommunityCategory, CommunityDTO } from "../../types/social";
import { CommunityImageField } from "./community-image-field";

type CreateProps = {
  categories: CommunityCategory[];
  name: string;
  onName: (v: string) => void;
  desc: string;
  onDesc: (v: string) => void;
  category: string;
  onCategory: (v: string) => void;
  rules: string;
  onRules: (v: string) => void;
  cover: File | null;
  onCover: (f: File | null) => void;
  icon: File | null;
  onIcon: (f: File | null) => void;
  creating: boolean;
  onSubmit: () => void;
  onClose: () => void;
};

export function CreateCommunityModal(p: CreateProps) {
  return createPortal(
            <div
              className="hw-communities-app__modal"
              role="dialog"
              aria-modal="true"
              aria-labelledby="hw-create-community-title"
              onClick={(e) => {
                if (e.target === e.currentTarget && !p.creating) p.onClose();
              }}
            >
              <Surface tone="solid" className="hw-communities-app__modal-panel">
                <Text variant="title" as="h2" id="hw-create-community-title">
                  Create Community
                </Text>
                <Stack gap="md">
                  <label className="hw-communities-app__field">
                    <span>Name</span>
                    <input
                      value={p.name}
                      onChange={(e) => p.onName(e.target.value)}
                      maxLength={80}
                      disabled={p.creating}
                    />
                    <small className="hw-communities-app__field-hint">
                      At least 3 characters.
                    </small>
                  </label>
                  <label className="hw-communities-app__field">
                    <span>Description</span>
                    <textarea
                      value={p.desc}
                      onChange={(e) => p.onDesc(e.target.value)}
                      rows={4}
                      maxLength={500}
                      disabled={p.creating}
                    />
                  </label>
                  <label className="hw-communities-app__field">
                    <span>Category</span>
                    <select
                      value={p.category}
                      onChange={(e) => p.onCategory(e.target.value)}
                      disabled={p.creating}
                    >
                      {p.categories
                        .filter((c) => c.key !== "all")
                        .map((c) => (
                          <option key={c.key} value={c.key}>
                            {c.label}
                          </option>
                        ))}
                    </select>
                  </label>
                  <label className="hw-communities-app__field">
                    <span>Rules</span>
                    <textarea
                      value={p.rules}
                      onChange={(e) => p.onRules(e.target.value)}
                      rows={4}
                      placeholder="One rule per line"
                      disabled={p.creating}
                    />
                    <small className="hw-communities-app__field-hint">
                      Enter one rule per line.
                    </small>
                  </label>
                  <div className="hw-communities-app__media-row">
                    <CommunityImageField
                      label="Banner"
                      hint="JPG, PNG, WebP, or GIF · 4MB max. Optional."
                      file={p.cover}
                      onFile={p.onCover}
                      disabled={p.creating}
                    />
                    <CommunityImageField
                      label="Icon"
                      hint="Square works best. Optional."
                      file={p.icon}
                      onFile={p.onIcon}
                      disabled={p.creating}
                      square
                    />
                  </div>
                  <Cluster gap="sm">
                    <Button
                      variant="primary"
                      onClick={() => p.onSubmit()}
                      disabled={p.creating || p.name.trim().length < 3}
                    >
                      {p.creating ? "Creating…" : "Create"}
                    </Button>
                    <Button
                      variant="ghost"
                      onClick={() => p.onClose()}
                      disabled={p.creating}
                    >
                      Cancel
                    </Button>
                  </Cluster>
                </Stack>
              </Surface>
            </div>,
            document.body,
  );
}

type LeaveProps = {
  target: CommunityDTO;
  busyId: string | null;
  onCancel: () => void;
  onConfirm: (target: CommunityDTO) => void;
};

export function LeaveCommunityModal({ target, busyId, onCancel, onConfirm }: LeaveProps) {
  return createPortal(
            <div
              className="hw-communities-app__modal"
              role="dialog"
              aria-modal="true"
              aria-labelledby="hw-leave-community-title"
              onClick={(e) => {
                if (e.target === e.currentTarget) onCancel();
              }}
            >
              <Surface tone="solid" className="hw-communities-app__modal-panel">
                <Text variant="title" as="h2" id="hw-leave-community-title">
                  Leave {target.name}?
                </Text>
                <Text variant="body" as="p">
                  You will stop seeing this community&rsquo;s discussion in your feed. You can
                  rejoin anytime.
                </Text>
                <Cluster gap="sm">
                  <Button variant="ghost" onClick={() => onCancel()}>
                    Cancel
                  </Button>
                  <Button
                    variant="primary"
                    disabled={busyId === `community:${target.id}`}
                    onClick={() => {
                      onCancel();
                      onConfirm(target);
                    }}
                  >
                    Leave community
                  </Button>
                </Cluster>
              </Surface>
            </div>,
            document.body,
  );
}
