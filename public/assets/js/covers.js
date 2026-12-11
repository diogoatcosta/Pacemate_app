/* covers.js — generated illustrations, one per city, so every run has a picture without any photo files.
   Colours come from CSS (.cover--porto etc.), the drawing is plain SVG. */

const hash = (s) => [...String(s)].reduce((h, c) => (h * 31 + c.charCodeAt(0)) >>> 0, 7);
const key = (city) => ({ porto: 'porto', gaia: 'gaia', matosinhos: 'matosinhos' }[String(city).toLowerCase()] || 'porto');

const SCENES = {
  // Dom Luís I bridge over the Douro, houses on the hills
  porto: `
    <circle cx="300" cy="46" r="26" class="sun"/>
    <path d="M0 118 L40 100 L70 108 L110 92 L150 104 L150 160 L0 160Z M250 160 L250 104 L290 94 L330 106 L370 90 L400 100 L400 160Z" class="hill"/>
    <path d="M60 120 Q200 8 340 120" class="line" stroke-width="5"/>
    <path d="M45 82 H355 M60 120 H340" class="line" stroke-width="4"/>
    <path d="M100 82V104 M140 82V86 M180 82V70 M220 82V70 M260 82V86 M300 82V104" class="line" stroke-width="2"/>
    <path d="M0 140 Q50 130 100 140 T200 140 T300 140 T400 140 V160 H0Z" class="water"/>`,
  // Gaia wine cellars and the cable car
  gaia: `
    <circle cx="90" cy="50" r="26" class="sun"/>
    <path d="M0 150 V112 L24 92 L48 112 V150Z M52 150 V104 L82 80 L112 104 V150Z M116 150 V116 L140 98 L164 116 V150Z M168 150 V108 L196 86 L224 108 V150Z M228 150 V118 L250 100 L272 118 V150Z M276 150 V106 L306 82 L336 106 V150Z M340 150 V114 L364 94 L388 114 V150Z" class="hill"/>
    <path d="M20 20 L380 92" class="line" stroke-width="2"/>
    <rect x="218" y="54" width="30" height="20" rx="4" class="cabin" transform="rotate(11 233 64)"/>
    <path d="M0 146 Q50 138 100 146 T200 146 T300 146 T400 146 V160 H0Z" class="water"/>`,
  // Leça lighthouse and the sea
  matosinhos: `
    <circle cx="86" cy="52" r="26" class="sun"/>
    <path d="M196 140 L206 52 H226 L236 140Z" class="light"/>
    <path d="M204 76 H228 M202 100 H230" class="line" stroke-width="5"/>
    <rect x="203" y="38" width="26" height="14" rx="3" class="lamp"/>
    <path d="M216 30 L216 24 M232 44 L248 38 M200 44 L184 38" class="line" stroke-width="3"/>
    <path d="M0 120 Q40 108 80 120 T160 120 T240 120 T320 120 T400 120 V160 H0Z" class="water"/>
    <path d="M0 140 Q40 130 80 140 T160 140 T240 140 T320 140 T400 140 V160 H0Z" class="water water--2"/>`,
};

/** A jogging route drawn over the picture; its shape changes with the run id. */
function route(seed) {
  const o = hash(seed) % 40;
  return `<path class="route" d="M-5 ${138 - o / 3} C70 ${60 + o} 130 ${150 - o / 2} 200 ${108} S330 ${40 + o / 2} 405 ${72}" pathLength="100"/>
          <circle class="route-dot" cx="372" cy="${72 - o / 40}" r="6"/>`;
}

/** @param {string} city  @param {string|number} seed  @param {string} extra css classes, e.g. 'cover--tall' */
export function cover(city, seed, extra = '') {
  const k = key(city);
  return `<div class="cover cover--${k} ${extra}" aria-hidden="true"><svg viewBox="0 0 400 160" preserveAspectRatio="xMidYMax slice" focusable="false">${SCENES[k]}${route(seed)}</svg></div>`;
}
