import React from 'react';

/* Arabesque géométrique (étoiles à 8 branches) en haut à droite du panneau */
export function ArabesqueCorner() {
  return (
    <svg
      className="decor decor--arabesque"
      viewBox="0 0 400 400"
      preserveAspectRatio="xMaxYMin slice"
      aria-hidden="true"
    >
      <defs>
        <pattern id="arab-tile" width="80" height="80" patternUnits="userSpaceOnUse">
          <g fill="none" stroke="#8fb0d3" strokeWidth="1.2">
            <rect x="16" y="16" width="48" height="48" />
            <rect x="16" y="16" width="48" height="48" transform="rotate(45 40 40)" />
            <circle cx="40" cy="40" r="11" />
            <path d="M0 0L16 16M80 0L64 16M0 80L16 64M80 80L64 64" />
          </g>
        </pattern>
        <linearGradient id="arab-fade" x1="1" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#fff" />
          <stop offset="0.75" stopColor="#000" />
        </linearGradient>
        <mask id="arab-mask">
          <rect width="400" height="400" fill="url(#arab-fade)" />
        </mask>
      </defs>
      <rect width="400" height="400" fill="url(#arab-tile)" mask="url(#arab-mask)" />
    </svg>
  );
}

/* Silhouette du campus, très discrète, en bas à droite */
const BUILDINGS = [
  { x: 0, y: 62, w: 58, h: 48 },
  { x: 66, y: 38, w: 50, h: 72 },
  { x: 214, y: 48, w: 72, h: 62 },
  { x: 296, y: 26, w: 46, h: 84 },
  { x: 350, y: 60, w: 70, h: 50 },
];

export function CampusSilhouette() {
  return (
    <svg className="decor decor--campus" viewBox="0 0 420 110" aria-hidden="true">
      <g fill="#c7d6e8">
        {BUILDINGS.map((b) => (
          <rect key={b.x} x={b.x} y={b.y} width={b.w} height={b.h} />
        ))}
        {/* bâtiment à dôme */}
        <path d="M136 110V74a30 30 0 0 1 60 0v36z" />
        <rect x="164" y="30" width="4" height="14" />
      </g>
      <g fill="#f2f6fb">
        {BUILDINGS.flatMap((b) => {
          const out = [];
          for (let cx = b.x + 8; cx + 6 < b.x + b.w; cx += 12) {
            for (let cy = b.y + 8; cy + 8 < b.y + b.h; cy += 14) {
              out.push(<rect key={`${b.x}-${cx}-${cy}`} x={cx} y={cy} width="5" height="8" />);
            }
          }
          return out;
        })}
      </g>
    </svg>
  );
}

/* Bord courbe du panneau (avec bande bleue et filet doré) : chevauche la photo */
export function PanelCurve() {
  return (
    <svg className="decor decor--curve" viewBox="0 0 120 1000" preserveAspectRatio="none" aria-hidden="true">
      {/* bande bleue, effilée */}
      <path
        d="M30 0H78C92 70 44 100 22 175C6 120 26 60 30 0Z"
        fill="#0b4a73"
      />
      {/* fond du panneau */}
      <path d="M120 0H78C92 70 44 100 22 175V1000H120Z" fill="#f8fafd" />
      {/* filet doré */}
      <path
        d="M66 0C78 66 30 98 10 178C-2 215 4 260 16 330"
        fill="none"
        stroke="#f2b632"
        strokeWidth="3"
        vectorEffect="non-scaling-stroke"
        strokeLinecap="round"
      />
    </svg>
  );
}

/* Vague bleue + filet doré en bas de la photo */
export function HeroSwoosh() {
  return (
    <svg className="decor decor--swoosh" viewBox="0 0 600 190" preserveAspectRatio="none" aria-hidden="true">
      <path
        d="M0 62C130 8 250 96 410 142C480 162 550 158 600 148V190H0Z"
        fill="#0b4a73"
      />
      <path
        d="M0 50C130 -4 250 86 410 130C480 150 550 146 600 136"
        fill="none"
        stroke="#f2b632"
        strokeWidth="4"
        vectorEffect="non-scaling-stroke"
        strokeLinecap="round"
      />
    </svg>
  );
}