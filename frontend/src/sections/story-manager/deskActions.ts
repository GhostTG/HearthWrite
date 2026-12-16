import { createChapterActions } from "./deskActionsChapters";
import { createDeskCtx, type DeskApi, type Runtime } from "./deskActionsCore";
import { createRecordActions } from "./deskActionsRecords";

export { bindDesk } from "./deskActionsCore";
export type { DeskApi, DeskLive, OpenChapterOptions } from "./deskActionsCore";

export function createDeskApi(runtime: Runtime): DeskApi {
  const ctx = createDeskCtx(runtime);
  const { dispatch } = ctx;
  const chapters = createChapterActions(ctx);
  const records = createRecordActions(ctx, chapters.openChapter);

  return {
    fail: ctx.fail,
    refresh: ctx.refresh,
    ...chapters,
    ...records,
    setLinks: ctx.takeLinks,
    rememberChapter: (row) => dispatch({ type: "seedChapter", row }),
    patchChapterRow: (id, row) => dispatch({ type: "chapter", id, patch: row }),
    patch: ctx.patch,
  };
}
