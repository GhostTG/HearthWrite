import type { ReactNode } from "react";
import { Text } from "../primitives/Text";
import "./rail.css";

type RailProps = {
  title: string;
  kicker?: string;
  action?: ReactNode;
  children: ReactNode;
};

export function Rail({ title, kicker, action, children }: RailProps) {
  return (
    <section className="hw-rail">
      <div className="hw-rail__head">
        <div>
          {kicker ? (
            <Text variant="label" as="p">
              {kicker}
            </Text>
          ) : null}
          <Text variant="title" as="h2">
            {title}
          </Text>
        </div>
        {action ? <div className="hw-rail__action">{action}</div> : null}
      </div>
      <div className="hw-rail__track">{children}</div>
    </section>
  );
}
