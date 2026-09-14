export type CinematicHeroCta = {
  label: string;
  href: string;
};

export type CinematicHeroSlideDTO = {
  id: string;
  kicker: string;
  headline: string;
  body?: string;
  ctas: CinematicHeroCta[];
  artSrc: string;
  artAlt: string;
};
