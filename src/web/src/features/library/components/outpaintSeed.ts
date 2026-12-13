export const maxOutpaintSeed = 2147483647;

export function nextOutpaintSeed(previous: number | '') {
  const count = maxOutpaintSeed + 1;
  const seed = Math.floor(Math.random() * count);
  return seed === previous ? (seed + 1) % count : seed;
}
