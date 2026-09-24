import masksArt from "../../assets/hero/masks.png";
import { Button } from "../../primitives/Button";
import { Icon } from "../../primitives/Icon";
import { Text } from "../../primitives/Text";
import { hwBootUrl } from "../../lib/siteHref";
import "./home-twin-ctas.css";

export function HomeTwinCtas() {
  const arenaUrl = hwBootUrl("arenaUrl", "/writing-arena/");
  const communitiesUrl = hwBootUrl("communitiesUrl", "/communities/");

  return (
    <section data-hw-section="home.cta" className="hw-home-twin-ctas" aria-label="Weekly Prompt and communities">
      <article className="hw-home-twin-ctas__card hw-home-twin-ctas__card--arena">
        <div className="hw-home-twin-ctas__art" aria-hidden="true">
          <img src={masksArt} alt="" className="hw-home-twin-ctas__art-img" />
        </div>
        <div className="hw-home-twin-ctas__copy">
          <Text variant="label" as="p" className="hw-home-twin-ctas__eyebrow">
            Weekly Prompt
          </Text>
          <Text variant="title" as="h2" className="hw-home-twin-ctas__title">
            Challenge. Create. Evolve.
          </Text>
          <Text variant="body" as="p" className="hw-home-twin-ctas__body">
            Weekly rounds, craft heat, and a place to push your next chapter further.
          </Text>
          <Button href={arenaUrl} variant="primary" size="lg">
            Open Weekly Prompt
            <Icon name="chevron" />
          </Button>
        </div>
      </article>

      <article className="hw-home-twin-ctas__card hw-home-twin-ctas__card--communities">
        <div className="hw-home-twin-ctas__art hw-home-twin-ctas__art--geometry" aria-hidden="true">
          <svg className="hw-home-twin-ctas__geometry" viewBox="0 0 200 240" xmlns="http://www.w3.org/2000/svg" focusable="false">
            <circle cx="100" cy="120" r="78" fill="none" stroke="rgba(79,118,88,0.28)" strokeWidth="1.25" />
            <circle cx="100" cy="120" r="52" fill="none" stroke="rgba(196,90,34,0.22)" strokeWidth="1.1" />
            <circle cx="100" cy="120" r="28" fill="none" stroke="rgba(79,118,88,0.3)" strokeWidth="1.2" />
            <path d="M100 78 L122 100 L100 122 L78 100 Z" fill="none" stroke="rgba(196,90,34,0.28)" strokeWidth="1.2" />
            <path d="M100 108 L110 118 L100 128 L90 118 Z" fill="rgba(196,90,34,0.2)" />
          </svg>
        </div>
        <div className="hw-home-twin-ctas__copy">
          <Text variant="label" as="p" className="hw-home-twin-ctas__eyebrow">
            Communities
          </Text>
          <Text variant="title" as="h2" className="hw-home-twin-ctas__title">
            Find your circle. Fuel your fire.
          </Text>
          <Text variant="body" as="p" className="hw-home-twin-ctas__body">
            Rooms for critique, genre talk, and the readers who stay for the long haul.
          </Text>
          <Button href={communitiesUrl} variant="primary" size="lg">
            Explore communities
            <Icon name="chevron" />
          </Button>
        </div>
      </article>
    </section>
  );
}
