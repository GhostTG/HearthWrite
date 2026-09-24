(function () {
  const art = `
    <svg class="poster-art" viewBox="0 0 200 300" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="hw-p-sky" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stop-color="#6b3a22"/>
          <stop offset="55%" stop-color="#1c100c"/>
          <stop offset="100%" stop-color="#080504"/>
        </linearGradient>
        <linearGradient id="hw-p-cloak" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stop-color="#2a1a14"/>
          <stop offset="100%" stop-color="#0c0806"/>
        </linearGradient>
      </defs>
      <rect width="200" height="300" fill="url(#hw-p-sky)"/>
      <ellipse cx="100" cy="52" rx="70" ry="28" fill="rgba(196,90,34,0.28)"/>
      <circle cx="100" cy="44" r="18" fill="#fde68a" opacity="0.55"/>
      <circle cx="100" cy="44" r="8" fill="#fcfaf7"/>
      <path d="M100 18 L106 38 L128 40 L110 52 L116 72 L100 60 L84 72 L90 52 L72 40 L94 38 Z" fill="#e0c09a" opacity="0.9"/>
      <rect x="18" y="118" width="28" height="120" fill="#241812"/>
      <rect x="154" y="108" width="32" height="130" fill="#1a1210"/>
      <rect x="22" y="126" width="8" height="14" fill="#c45a22" opacity="0.55"/>
      <rect x="160" y="118" width="8" height="14" fill="#e0c09a" opacity="0.35"/>
      <ellipse cx="100" cy="268" rx="46" ry="10" fill="rgba(0,0,0,0.45)"/>
      <path d="M70 250 C72 190 78 150 100 128 C122 150 128 190 130 250 Z" fill="url(#hw-p-cloak)"/>
      <path d="M88 168 C92 148 108 148 112 168 L108 214 L92 214 Z" fill="#3a2418"/>
      <circle cx="100" cy="120" r="16" fill="#d7c4b0"/>
      <path d="M84 112 H116 V122 C116 112 84 112 84 122 Z" fill="#1c100c"/>
      <rect x="96" y="128" width="8" height="22" fill="#e0c09a"/>
      <path d="M72 248 H128 L118 268 H82 Z" fill="#14100c"/>
    </svg>
    <div class="lockup"><strong>The Ashen Crown</strong><span>M. Calder</span></div>
  `;
  document.querySelectorAll("[data-poster]").forEach((el, i) => {
    el.innerHTML = art.replace(/hw-p-sky/g, "hw-p-sky-" + i).replace(/hw-p-cloak/g, "hw-p-cloak-" + i);
  });
})();
