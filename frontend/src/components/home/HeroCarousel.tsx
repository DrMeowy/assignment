import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ChevronLeft, ChevronRight, Zap } from 'lucide-react';
import { useCurrency } from '../../context/CurrencyContext';
import { localCoverFallback, localHeroFallback, onImageErrorFallback } from '../../utils/media';
import type { ProductCard } from '../../types/domain';

export interface HeroSlide {
  id: number;
  title: string;
  subtitle: string;
  badge_text: string | null;
  image_url: string;
  cta_label: string | null;
  cta_url: string | null;
  accent_color: string | null;
  product: ProductCard | null;
}

export function HeroCarousel({ slides, autoplayMs = 6500 }: { slides: HeroSlide[]; autoplayMs?: number }) {
  const { format } = useCurrency();
  const [index, setIndex] = useState(0);

  useEffect(() => {
    if (slides.length <= 1) return;
    const id = window.setInterval(() => {
      setIndex((prev) => (prev + 1) % slides.length);
    }, autoplayMs);
    return () => window.clearInterval(id);
  }, [slides.length, autoplayMs]);

  if (slides.length === 0) return null;
  const slide = slides[index % slides.length];

  return (
    <section className="hero-carousel" aria-label="Featured spotlight">
      <img
        key={slide.image_url}
        src={slide.image_url}
        alt={slide.title}
        className="hero-slide-bg"
        onError={slide.product ? onImageErrorFallback(localHeroFallback(slide.product.slug)) : undefined}
      />

      <div className="hero-overlay">
        <div className="hero-copy">
          {slide.badge_text && (
            <span className="badge badge-discount" style={{ background: slide.accent_color || 'var(--accent-pink)' }}>
              <Zap size={12} /> {slide.badge_text}
            </span>
          )}
          <h1>{slide.title}</h1>
          <p>{slide.subtitle}</p>
          <div className="hero-price-row">
            {slide.product && (
              <div>
                <div style={{ fontSize: 11, color: 'var(--text-muted)', textTransform: 'uppercase', fontWeight: 700 }}>
                  Best offer from
                </div>
                <div style={{ display: 'flex', alignItems: 'baseline', gap: 10 }}>
                  <span className="hero-price">{format(slide.product.lowest_price_cents)}</span>
                  {slide.product.discount_percent > 0 && (
                    <span className="card-price-old" style={{ fontSize: 16 }}>
                      {format(slide.product.original_price_cents)}
                    </span>
                  )}
                </div>
              </div>
            )}
            <Link to={slide.cta_url || '/catalog'} className="btn btn-primary btn-lg">
              {slide.cta_label || 'Explore'}
            </Link>
          </div>
        </div>

        {slide.product && (
          <Link to={`/product/${slide.product.slug}`} className="hero-cover-preview">
            <img
              key={slide.product.cover_image_url}
              src={slide.product.cover_image_url}
              alt={slide.product.title}
              onError={onImageErrorFallback(localCoverFallback(slide.product.slug))}
            />
          </Link>
        )}
      </div>

      {slides.length > 1 && (
        <>
          <button
            type="button"
            className="hero-arrow left"
            onClick={() => setIndex((i) => (i - 1 + slides.length) % slides.length)}
            aria-label="Previous slide"
          >
            <ChevronLeft size={20} />
          </button>
          <button
            type="button"
            className="hero-arrow right"
            onClick={() => setIndex((i) => (i + 1) % slides.length)}
            aria-label="Next slide"
          >
            <ChevronRight size={20} />
          </button>
          <div className="hero-dots">
            {slides.map((s, idx) => (
              <button
                key={s.id}
                type="button"
                className={`hero-dot${idx === index ? ' active' : ''}`}
                onClick={() => setIndex(idx)}
                aria-label={`Go to slide ${idx + 1}`}
              />
            ))}
          </div>
        </>
      )}
    </section>
  );
}
