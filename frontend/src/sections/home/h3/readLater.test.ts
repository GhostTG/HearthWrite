import { describe, expect, it } from "vitest";
import { readLaterAria } from "./readLater";

describe("readLaterAria", () => {
  it("offers add when the story is not saved", () => {
    expect(readLaterAria(false)).toEqual({
      label: "Add to Read later",
      pressed: false,
    });
  });

  it("offers remove when the story is saved", () => {
    expect(readLaterAria(true)).toEqual({
      label: "Remove from Read later",
      pressed: true,
    });
  });
});
