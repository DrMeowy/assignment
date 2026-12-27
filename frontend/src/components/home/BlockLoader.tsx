import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Clock, Gamepad2, KeyRound, Lock, ShieldCheck, Zap } from 'lucide-react';
import { homeApi } from '../../api';
import type { HomeBlockDescriptor, HomeBlockResponse, ProductCard as ProductCardType } from '../../types/domain';
import { ProductCard } from '../catalog/ProductCard';
import { HeroCarousel, type HeroSlide } from './HeroCarousel';

interface StaticBlockItem {
  id: number;
  title: string;
  subtitle: string;
  badge_text: string | null;
  image_url: string | null;
  cta_label: string | null;
  cta_url: string | null;
  icon_key: string | null;
  accent_color: string | null;
}

function CountdownBadge({ endsAt }: { endsAt: string }) {
  const [label, setLabel] = useState('');

  useEffect(() => {
    const update = () => {
      const diff = Math.max(0, new Date(endsAt).getTime() - Date.now());
      const h = Math.floor(diff / 3600000);
      const m = Math.floor((diff % 3600000) / 60000);
      const s = Math.floor((diff % 60000) / 1000);
      setLabel(`${String(h).padStart(2, '0')}h ${String(m).padStart(2, '0')}m ${String(s).padStart(2, '0')}s`);
    };
    update();
    const id = window.setInterval(update, 1000);
    return () => window.clearInterval(id);
  }, [endsAt]);

  return (
    <span className="countdown-pill">
      <Clock size={13} /> Ends in {label}
    </span>
  );
}

function TrustIcon({ name, color }: { name: string | null; color: string }) {
  switch (name) {
    case 'bolt':
      return <Zap size={20} color={color} />;
    case 'shield':
      return <ShieldCheck size={20} color={color} />;
    case 'lock':
      return <Lock size={20} color={color} />;
    default:
      return <KeyRound size={20} color={color} />;
  }
}

/** Minimal monochrome white platform/category marks matching Eneba's icon row */
function PlatformWhiteIcon({ iconKey }: { iconKey: string | null }) {
  const key = (iconKey || '').toLowerCase();
  switch (key) {
    case 'steam':
      return (
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
          <circle cx="12" cy="12" r="9.5" />
          <circle cx="15.5" cy="9" r="2.7" />
          <circle cx="9.2" cy="15.2" r="1.9" />
          <line x1="10.7" y1="13.8" x2="13.5" y2="10.9" />
          <line x1="3" y1="13" x2="7.4" y2="14.7" />
        </svg>
      );
    case 'xbox':
      return (
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
          <circle cx="12" cy="12" r="9.5" />
          <path d="M6.8 6.8C9.8 8.7 13.8 12.6 16.5 18.8" strokeLinecap="round" />
          <path d="M17.2 6.8C14.2 8.7 10.2 12.6 7.5 18.8" strokeLinecap="round" />
          <path d="M6.8 6.8C9.2 5.4 14.8 5.4 17.2 6.8" strokeLinecap="round" />
        </svg>
      );
    case 'playstation':
      return (
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
          <path d="M9.5 19V5l6.5 2.3a3.1 3.1 0 0 1-1.9 5.9L12.5 12.6" strokeLinecap="round" strokeLinejoin="round" />
          <path d="M4.2 16.2c-1.4.8-.8 2.3 1.4 2.7 1.8.3 3.9-.2 3.9-.2" strokeLinecap="round" />
          <path d="M13 17.2s3.5 1.7 6.3.7c1.6-.6 1.5-2.1-.6-2.7-1.6-.4-3.7-.1-5.7.6" strokeLinecap="round" />
        </svg>
      );
    case 'nintendo':
      return (
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
          <rect x="4" y="3.5" width="7" height="17" rx="3.2" />
          <rect x="13" y="3.5" width="7" height="17" rx="3.2" />
          <circle cx="7.5" cy="8.5" r="1.3" fill="currentColor" stroke="none" />
          <circle cx="16.5" cy="14.8" r="1.3" fill="currentColor" stroke="none" />
        </svg>
      );
    case 'gog':
      return (
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
          <rect x="3.5" y="4.5" width="17" height="15" rx="3" />
          <circle cx="8.5" cy="10" r="1.8" />
          <circle cx="15.5" cy="10" r="1.8" />
          <path d="M8.5 15.5c1.5-1.2 5.5-1.2 7 0" strokeLinecap="round" />
        </svg>
      );
    case 'epic':
      return (
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
          <path d="M5.5 3.5h13v12.2L12 20.5l-6.5-4.8V3.5Z" strokeLinejoin="round" />
          <path d="M9 8h6M9 11.5h4.5M9 15h6" strokeLinecap="round" />
        </svg>
      );
    default:
      return <Gamepad2 size={28} strokeWidth={1.7} />;
  }
}

export function BlockLoader({ descriptor }: { descriptor: HomeBlockDescriptor }) {
  const [data, setData] = useState<HomeBlockResponse | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let cancelled = false;
    homeApi
      .getBlock(descriptor.endpoint_path)
      .then((res) => {
        if (!cancelled) setData(res);
      })
      .catch((err) => {
        if (!cancelled) setError(err?.message || 'Failed to load block');
      });
    return () => {
      cancelled = true;
    };
  }, [descriptor.endpoint_path]);

  if (error) {
    return (
      <section className="alert alert-error">
        Could not load section <strong>{descriptor.title}</strong> ({descriptor.endpoint_path}): {error}
      </section>
    );
  }

  if (!data) {
    if (descriptor.block_type === 'hero_carousel') {
      return <div className="skeleton" style={{ height: 420, borderRadius: 0 }} />;
    }
    if (descriptor.block_type === 'category_grid') {
      return (
        <div className="platform-icon-row">
          {Array.from({ length: 6 }).map((_, i) => (
            <div key={i} className="platform-icon-skeleton">
              <div className="skeleton" style={{ width: 32, height: 32, borderRadius: '50%' }} />
              <div className="skeleton" style={{ width: 52, height: 10 }} />
            </div>
          ))}
        </div>
      );
    }
    return (
      <section>
        <div className="skeleton" style={{ width: 220, height: 24, marginBottom: 14 }} />
        <div className={`product-grid${Number(descriptor.layout_config.columns) === 4 ? ' cols-4' : ''}`}>
          {Array.from({ length: Number(descriptor.layout_config.columns) || 5 }).map((_, i) => (
            <div key={i} className="skeleton" style={{ height: 416 }} />
          ))}
        </div>
      </section>
    );
  }

  if (data.items.length === 0) return null;

  if (data.block_type === 'hero_carousel') {
    return (
      <HeroCarousel
        slides={data.items as HeroSlide[]}
        autoplayMs={Number(data.layout_config.autoplay_ms) || 6500}
      />
    );
  }

  // Minimal horizontal row of white icons with labels — no section heading or dark boxes
  if (data.block_type === 'category_grid') {
    return (
      <nav className="platform-icon-row" aria-label="Platforms">
        {(data.items as StaticBlockItem[]).map((item) => (
          <Link key={item.id} to={item.cta_url || '/catalog'} className="platform-icon-item">
            <span className="platform-icon-glyph">
              <PlatformWhiteIcon iconKey={item.icon_key} />
            </span>
            <span className="platform-icon-label">{item.title}</span>
          </Link>
        ))}
      </nav>
    );
  }

  const cols = Number(data.layout_config.columns) || 5;

  return (
    <section>
      <div className="block-header">
        <div>
          <div className="block-title-row">
            <h2 className="block-title">{data.title}</h2>
            {data.block_type === 'flash_deals' && data.ends_at && <CountdownBadge endsAt={data.ends_at} />}
          </div>
          {data.subtitle && <p className="block-subtitle">{data.subtitle}</p>}
        </div>
        {data.cta_label && data.cta_url && (
          <Link to={data.cta_url} className="btn btn-secondary btn-sm">
            {data.cta_label} <ArrowRight size={14} />
          </Link>
        )}
      </div>

      {data.block_type === 'promo_banner_row' && (
        <div className="promo-grid">
          {(data.items as StaticBlockItem[]).map((item) => (
            <Link key={item.id} to={item.cta_url || '/catalog'} className="promo-card">
              {item.image_url && <img src={item.image_url} alt={item.title} loading="lazy" />}
              <div className="promo-card-content">
                {item.badge_text && (
                  <span className="badge badge-discount" style={{ background: item.accent_color || 'var(--accent-pink)' }}>
                    {item.badge_text}
                  </span>
                )}
                <h3>{item.title}</h3>
                <p>{item.subtitle}</p>
              </div>
            </Link>
          ))}
        </div>
      )}

      {data.block_type === 'trust_badges' && (
        <div className="trust-grid">
          {(data.items as StaticBlockItem[]).map((item) => (
            <div key={item.id} className="trust-card">
              <div className="trust-icon">
                <TrustIcon name={item.icon_key} color={item.accent_color || '#fad318'} />
              </div>
              <div>
                <h3>{item.title}</h3>
                <p>{item.subtitle}</p>
              </div>
            </div>
          ))}
        </div>
      )}

      {(data.block_type === 'product_rail' ||
        data.block_type === 'flash_deals' ||
        data.block_type === 'collection_strip') && (
        <div className={`product-grid${cols === 4 ? ' cols-4' : cols === 3 ? ' cols-3' : ''}`}>
          {(data.items as ProductCardType[]).map((product) => (
            <ProductCard key={product.id} product={product} />
          ))}
        </div>
      )}
    </section>
  );
}
