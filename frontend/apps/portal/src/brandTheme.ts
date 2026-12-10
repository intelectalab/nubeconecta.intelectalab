/**
 * Aplica en vivo la paleta de marca publicada desde el panel (Apariencia) al
 * portal del cliente. Deriva la familia de variables --brand* (claro y oscuro)
 * del color primario del tema y las inyecta en un <style>. Si no hay tema para
 * la marca o no incluye la superficie «portal», el portal mantiene su paleta por
 * defecto (definida en portal.css).
 */
import { brandThemeHasSurface, brandThemePrimary, type PublicBrandTheme } from '@hub/api';

const HEX_RE = /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i;

function expand(hex: string): [number, number, number] {
  let h = hex.replace('#', '');
  if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
  return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)];
}

function toHex([r, g, b]: [number, number, number]): string {
  return '#' + [r, g, b].map((v) => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0')).join('');
}

/** Mezcla a y b en proporción t (0 = a, 1 = b). */
function mix(a: string, b: string, t: number): string {
  const [ar, ag, ab] = expand(a);
  const [br, bg, bb] = expand(b);
  return toHex([ar + (br - ar) * t, ag + (bg - ag) * t, ab + (bb - ab) * t]);
}

function luminance(hex: string): number {
  const ch = expand(hex).map((v) => {
    const c = v / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
}

function contrast(a: string, b: string): number {
  const x = luminance(a);
  const y = luminance(b);
  return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
}

/** Tinta legible (#fff o un gris muy oscuro) sobre el color dado. */
function ink(bg: string): string {
  return contrast(bg, '#ffffff') >= contrast(bg, '#111827') ? '#ffffff' : '#111827';
}

/** Variables --brand* para el modo claro a partir del primario. */
function lightVars(primary: string): string {
  const text = contrast(primary, '#ffffff') >= 4.5 ? primary : mix(primary, '#000000', 0.32);
  return [
    `--brand:${primary}`,
    `--brand-hover:${mix(primary, '#000000', 0.14)}`,
    `--brand-ink:${ink(primary)}`,
    `--brand-soft:${mix(primary, '#ffffff', 0.88)}`,
    `--brand-text:${text}`,
    `--brand-line:${mix(primary, '#ffffff', 0.55)}`,
  ].join(';');
}

/** Variables --brand* para el modo oscuro (sobre fondos oscuros del portal). */
function darkVars(primary: string): string {
  const base = contrast(primary, '#0f172a') >= 3 ? primary : mix(primary, '#ffffff', 0.3);
  return [
    `--brand:${base}`,
    `--brand-hover:${mix(base, '#ffffff', 0.18)}`,
    // Tinta legible según el color del botón: un acento claro necesita texto oscuro, no blanco.
    `--brand-ink:${ink(base)}`,
    `--brand-soft:${mix(base, '#111a2a', 0.8)}`,
    `--brand-text:${mix(base, '#ffffff', 0.25)}`,
    `--brand-line:${mix(base, '#111a2a', 0.45)}`,
  ].join(';');
}

/** Oscurece el color hasta que contraste >= min sobre bg, para que un relleno (botón) destaque sobre esa superficie. Deja intactos los colores que ya contrastan. */
export function readableFill(hex: string, bg = '#ffffff', min = 3): string {
  if (!HEX_RE.test(hex)) return hex;
  let out = hex;
  for (let i = 0; i < 16 && contrast(out, bg) < min; i++) out = mix(out, '#000000', 0.1);
  return out;
}

/** Inyecta (o quita, con null) la paleta de marca derivada del primario claro/oscuro. */
export function applyBrandPrimary(light: string | null, dark: string | null): void {
  let el = document.getElementById('brandTheme') as HTMLStyleElement | null;
  if (!light || !HEX_RE.test(light)) {
    el?.remove();
    return;
  }
  if (!el) {
    el = document.createElement('style');
    el.id = 'brandTheme';
    document.head.appendChild(el);
  }
  const d = dark && HEX_RE.test(dark) ? dark : mix(light, '#ffffff', 0.3);
  el.textContent =
    `:root{${lightVars(light)}}` +
    `@media (prefers-color-scheme: dark){:root:not([data-theme="light"]){${darkVars(d)}}}` +
    `:root[data-theme="dark"]{${darkVars(d)}}`;
}

/** Aplica el tema publicado si incluye la superficie «portal»; si no, restaura el tema por defecto. */
export function applyPortalBrandTheme(result: PublicBrandTheme): void {
  if (!brandThemeHasSurface(result.theme, 'portal')) {
    applyBrandPrimary(null, null);
    return;
  }
  applyBrandPrimary(brandThemePrimary(result.theme, 'light'), brandThemePrimary(result.theme, 'dark'));
}
