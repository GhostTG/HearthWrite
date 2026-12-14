import { CommunityImageField } from "./community-image-field";
import { Button } from "../../primitives/Button";
import { Stack } from "../../primitives/Stack";
import type { CommunityRoomPayload } from "../../types/social";
import type { CommunityManageState } from "./useCommunityManage";

type Props = { room: CommunityRoomPayload; m: CommunityManageState };

export function ManageSettingsSection({ room, m }: Props) {
  const { busy, name, setName, description, setDescription, rulesText, setRulesText, coverFile, setCoverFile, iconFile, setIconFile, saveSettings } = m;
  return (
    <Stack gap="sm" className="hw-communities-app__manage-section">
      <label>
        Name
        <input value={name} onChange={(e) => setName(e.target.value)} />
      </label>
      <label>
        Description
        <textarea value={description} onChange={(e) => setDescription(e.target.value)} rows={3} />
      </label>
      <label>
        Rules (one per line)
        <textarea value={rulesText} onChange={(e) => setRulesText(e.target.value)} rows={4} />
      </label>
      <CommunityImageField
        label="Banner"
        hint="JPG, PNG, WebP, or GIF · 4MB max."
        file={coverFile}
        onFile={setCoverFile}
        disabled={busy}
        existingUrl={room.community.cover || ""}
      />
      <CommunityImageField
        label="Icon"
        hint="Square works best."
        file={iconFile}
        onFile={setIconFile}
        disabled={busy}
        square
        existingUrl={room.community.icon || ""}
      />
      <Button variant="primary" disabled={busy} onClick={() => void saveSettings()}>
        Save settings
      </Button>
    </Stack>
  );
}
