import type { ReactNode } from "react";
import { Button } from "../primitives/Button";

type PhoneActionProps = {
  href?: string;
  onClick?: () => void;
  children: ReactNode;
};

/** One full-width primary action. Page padding keeps it above the tab bar. */
export function PhoneAction({ href, onClick, children }: PhoneActionProps) {
  return (
    <div className="hw-phone-action">
      <Button href={href} onClick={onClick} variant="primary">
        {children}
      </Button>
    </div>
  );
}
