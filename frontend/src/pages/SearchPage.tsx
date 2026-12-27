import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Sparkles, TrendingUp } from 'lucide-react';
import { searchApi } from '../api';
import { ProductCard } from '../components/catalog/ProductCard';
import type { ProductCard as ProductCardType } from '../types/domain';

export function SearchPage() {
  const [params, setParams] = useSearchParams();
  const q = params.get('q') || '';

  const [items, setItems] = useState<ProductCardType[]>([]);
  const [didYouMean, setDidYouMean] = useState<string | null>(null);
  const [trending, setTrending] = useState<string[]>([]);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    searchApi.trending().then((r) => setTrending(r.queries)).catch(() => {});
  }, []);

  useEffect(() => {
    if (!q.trim()) {
      setItems([]);
      setDidYouMean(null);
      return;
    }
    let cancelled = false;
    setLoading(true);
    searchApi
      .search(q, 24)
      .then((res) => {
        if (cancelled) return;
        setItems(res.items);
        setDidYouMean(res.did_you_mean);
      })
      .catch(() => {})
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [q]);

  return (
    <div className="container">
      <div className="page-header">
        <h1>{q ? `Search results for “${q}”` : 'Fuzzy Search'}</h1>
        <p style={{ margin: 0, color: 'var(--text-muted)' }}>
          Powered by SQLite FTS5 BM25 + trigram matching + typo-tolerant Levenshtein ranking.
        </p>
      </div>

      {didYouMean && (
        <div className="alert alert-warn" style={{ marginBottom: 18, display: 'flex', alignItems: 'center', gap: 10 }}>
          <Sparkles size={16} />
          <span>Did you mean:</span>
          <button
            type="button"
            className="btn btn-primary btn-sm"
            onClick={() => setParams({ q: didYouMean })}
          >
            {didYouMean}
          </button>
        </div>
      )}

      {!q.trim() && trending.length > 0 && (
        <div className="panel" style={{ marginBottom: 24 }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, fontWeight: 800, marginBottom: 12 }}>
            <TrendingUp size={16} color="#fad318" /> Trending Searches
          </div>
          <div className="suggest-chip-row">
            {trending.map((term) => (
              <button key={term} type="button" className="suggest-chip" onClick={() => setParams({ q: term })}>
                {term}
              </button>
            ))}
          </div>
        </div>
      )}

      {loading ? (
        <div className="product-grid">
          {Array.from({ length: 5 }).map((_, i) => (
            <div key={i} className="skeleton" style={{ aspectRatio: '3 / 4' }} />
          ))}
        </div>
      ) : q.trim() !== '' && items.length === 0 ? (
        <div className="empty-state">
          <h3 style={{ marginTop: 0 }}>No matches found for “{q}”</h3>
          <p style={{ color: 'var(--text-muted)' }}>Try a shorter title, acronym (like BG3 or RDR2), or browse all games.</p>
          <Link to="/catalog" className="btn btn-primary">
            Browse Catalog
          </Link>
        </div>
      ) : (
        <div className="product-grid">
          {items.map((p) => (
            <ProductCard key={p.id} product={p} />
          ))}
        </div>
      )}
    </div>
  );
}
