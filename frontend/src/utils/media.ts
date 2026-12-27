import type { SyntheticEvent } from 'react';

export function localCoverFallback(slug: string): string {
  return `/assets/covers/${slug}.svg`;
}

export function localHeroFallback(slug: string): string {
  return `/assets/heroes/${slug}-hero.svg`;
}

/**
 * Swap broken remote artwork (e.g., offline or blocked Steam CDN) to the matching local SVG once.
 */
export function onImageErrorFallback(fallbackSrc: string) {
  return (e: SyntheticEvent<HTMLImageElement>) => {
    const img = e.currentTarget;
    if (img.dataset.fallbackApplied === '1') return;
    img.dataset.fallbackApplied = '1';
    img.src = fallbackSrc;
  };
}
