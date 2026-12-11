import font from './inter-digits.json';

/**
 * A telephone number drawn as outlines rather than written as text.
 *
 * The law wants the publisher's number on the legal notice, and harvesters
 * read every number a page or its scripts hold. Built once, when the site is
 * built: the number itself never reaches the published pages or their
 * JavaScript, only the shapes of its digits (Inter, in inter-digits.json).
 */
export type Outline = {
  /** viewBox of the drawing, in font units, y down. */
  viewBox: string;
  /** One glyph each, already placed. */
  paths: {x: number; d: string}[];
};

type Glyph = {advance: number; d: string};

export function outline(text: string): Outline | null {
  if (text.trim() === '') {
    return null;
  }

  const glyphs = font.glyphs as Record<string, Glyph>;
  const paths: Outline['paths'] = [];
  let x = 0;
  for (const ch of text) {
    const glyph = glyphs[ch];
    if (glyph === undefined) {
      throw new Error(`The legal phone number holds "${ch}", which inter-digits.json does not draw.`);
    }
    if (glyph.d !== '') {
      paths.push({x, d: glyph.d});
    }
    x += glyph.advance;
  }

  // Digits sit on the baseline and rise to just above the cap height; the
  // parentheses go a little lower. The drawing is flipped (font units go up).
  const top = Math.round(font.capHeight * 1.1);
  const bottom = Math.round(font.unitsPerEm * 0.12);

  return {viewBox: `0 ${-top} ${x} ${top + bottom}`, paths};
}
