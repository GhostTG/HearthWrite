/** Aria for the Latest updates Read later control. Want to Read is the store. */
export function readLaterAria(saved: boolean): { label: string; pressed: boolean } {
  return {
    label: saved ? "Remove from Read later" : "Add to Read later",
    pressed: saved,
  };
}
