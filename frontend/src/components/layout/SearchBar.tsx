import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Search, Sparkles, TrendingUp } from 'lucide-react';
import { searchApi } from '../../api';
import { useCurrency } from '../../context/CurrencyContext';
import { useDebounce } from '../../hooks/useDebounce';
import { localCoverFallback, onImageErrorFallback } from '../../utils/media';
import type { ProductCard } from '../../types/domain';

export function SearchBar() {
  const navigate = useNavigate();
  const { format } = useCurrency();
  const wrapRef = useRef<HTMLDivElement>(null);

  const [query, setQuery] = useState('');
  const [open, setOpen] = useState(false);
  const [loading, setLoading] = useState(false);
  const [products, setProducts] = useState<ProductCard[]>([]);
  const [platforms, setPlatforms] = useState<{ slug: string; name: string; color_hex: string }[]>([]);
  const [genres, setGenres] = useState<{ slug: string; name: string }[]>([]);
  const [trending, setTrending] = useState<string[]>([]);
  const [didYouMean, setDidYouMean] = useState<string | null>(null);

  const debounced = useDebounce(query, 200);

  useEffect(() => {
    const onDocClick = (e: MouseEvent) => {
      if (wrapRef.current && !wrapRef.current.contains(e.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener('mousedown', onDocClick);
    return () => document.removeEventListener('mousedown', onDocClick);
  }, []);

  useEffect(() => {
    if (!open) return;
    let cancelled = false;
    setLoading(true);
    searchApi
      .suggest(debounced)
      .then((res) => {
        if (cancelled) return;
        setProducts(res.products);
        setPlatforms(res.platforms);
        setGenres(res.genres);
        setTrending(res.trending);
        setDidYouMean(res.did_you_mean);
      })
      .catch(() => {})
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [debounced, open]);

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const trimmed = query.trim();
    if (!trimmed) {
      navigate('/catalog');
      return;
    }
    setOpen(false);
    navigate(`/search?q=${encodeURIComponent(trimmed)}`);
  };

  return (
    <div className="header-search-wrap" ref={wrapRef}>
      <form className="search-input-box" onSubmit={handleSubmit}>
        <button type="submit" className="search-submit-btn" aria-label="Search">
          <Search size={22} strokeWidth={1.8} />
        </button>
        <input
          type="search"
          value={query}
          onChange={(e) => setQuery(e.target.value)}
          onFocus={() => setOpen(true)}
          placeholder="Search for games, top-ups and more"
          aria-label="Search marketplace"
        />
      </form>

      {open && (
        <div className="search-dropdown">
          {loading && products.length === 0 && trending.length === 0 && (
            <div className="suggest-section" style={{ color: 'var(--text-muted)', fontSize: 13 }}>
              Searching catalog...
            </div>
          )}

          {didYouMean && (
            <div className="suggest-section" style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13 }}>
              <Sparkles size={14} color="#fad318" />
              <span style={{ color: 'var(--text-muted)' }}>Did you mean:</span>
              <button
                type="button"
                className="suggest-chip"
                onClick={() => {
                  setQuery(didYouMean);
                  setOpen(false);
                  navigate(`/search?q=${encodeURIComponent(didYouMean)}`);
                }}
              >
                {didYouMean}
              </button>
            </div>
          )}

          {!debounced.trim() && trending.length > 0 && (
            <div className="suggest-section">
              <div className="suggest-heading" style={{ display: 'flex', alignItems: 'center', gap: 6 }}>
                <TrendingUp size={12} /> Trending Searches
              </div>
              <div className="suggest-chip-row">
                {trending.map((term) => (
                  <button
                    key={term}
                    type="button"
                    className="suggest-chip"
                    onClick={() => {
                      setQuery(term);
                      setOpen(false);
                      navigate(`/search?q=${encodeURIComponent(term)}`);
                    }}
                  >
                    {term}
                  </button>
                ))}
              </div>
            </div>
          )}

          {products.length > 0 && (
            <div className="suggest-section">
              <div className="suggest-heading">Matching Products</div>
              {products.map((p) => (
                <Link
                  key={p.id}
                  to={`/product/${p.slug}`}
                  className="suggest-item"
                  onClick={() => setOpen(false)}
                >
                  <img
                    src={p.cover_image_url}
                    alt={p.title}
                    className="suggest-thumb"
                    onError={onImageErrorFallback(localCoverFallback(p.slug))}
                  />
                  <div className="suggest-meta">
                    <div className="suggest-title">{p.title}</div>
                    <div className="suggest-sub">
                      {p.best_offer?.platform.name ?? p.product_type.name} • {p.offer_count} offer(s)
                    </div>
                  </div>
                  <div className="suggest-price">{format(p.lowest_price_cents)}</div>
                </Link>
              ))}
            </div>
          )}

          {(platforms.length > 0 || genres.length > 0) && (
            <div className="suggest-section">
              <div className="suggest-heading">Quick Filters</div>
              <div className="suggest-chip-row">
                {platforms.map((pl) => (
                  <Link
                    key={pl.slug}
                    to={`/catalog?platform=${pl.slug}`}
                    className="suggest-chip"
                    onClick={() => setOpen(false)}
                  >
                    Platform: {pl.name}
                  </Link>
                ))}
                {genres.map((g) => (
                  <Link
                    key={g.slug}
                    to={`/catalog?genre=${g.slug}`}
                    className="suggest-chip"
                    onClick={() => setOpen(false)}
                  >
                    Genre: {g.name}
                  </Link>
                ))}
              </div>
            </div>
          )}

          {debounced.trim() !== '' && !loading && products.length === 0 && (
            <div className="suggest-section" style={{ color: 'var(--text-muted)', fontSize: 13 }}>
              No instant matches for “{debounced}”. Press Enter to view full fuzzy search.
            </div>
          )}
        </div>
      )}
    </div>
  );
}
