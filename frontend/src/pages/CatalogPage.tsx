import { useEffect, useRef, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { SlidersHorizontal, X } from 'lucide-react';
import { catalogApi } from '../api';
import { ProductCard } from '../components/catalog/ProductCard';
import { useCurrency } from '../context/CurrencyContext';
import { useDebounce } from '../hooks/useDebounce';
import type { CatalogFacets, ProductCard as ProductCardType } from '../types/domain';

function toggleMulti(params: URLSearchParams, key: string, value: string, upper = false): URLSearchParams {
  const next = new URLSearchParams(params);
  const current = (next.get(key) || '')
    .split(',')
    .filter(Boolean)
    .map((v) => (upper ? v.toUpperCase() : v.toLowerCase()));
  const normalized = upper ? value.toUpperCase() : value.toLowerCase();
  const idx = current.indexOf(normalized);
  if (idx >= 0) current.splice(idx, 1);
  else current.push(normalized);
  if (current.length > 0) next.set(key, current.join(','));
  else next.delete(key);
  next.delete('page');
  return next;
}

export function CatalogPage() {
  const [params, setParams] = useSearchParams();
  const { currency } = useCurrency();

  const [items, setItems] = useState<ProductCardType[]>([]);
  const [facets, setFacets] = useState<CatalogFacets | null>(null);
  const [pagination, setPagination] = useState({ page: 1, per_page: 12, total: 0, total_pages: 0 });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const selectedPlatforms = (params.get('platform') || '').split(',').filter(Boolean).map((v) => v.toLowerCase());
  const selectedGenres = (params.get('genre') || '').split(',').filter(Boolean).map((v) => v.toLowerCase());
  const selectedRegions = (params.get('region') || '').split(',').filter(Boolean).map((v) => v.toUpperCase());
  const selectedTypes = (params.get('product_type') || '').split(',').filter(Boolean).map((v) => v.toLowerCase());
  const queryText = params.get('q') || '';
  const sort = params.get('sort') || (queryText ? 'relevance' : 'popular');
  const discountMin = params.get('discount_min') || '';
  const deliveryType = params.get('delivery_type') || '';
  const sellerFilter = params.get('seller') || '';
  const tagFilter = params.get('tag') || '';
  const inStockOnly = params.get('in_stock') === '1';

  // Local debounced price inputs (displayed in active currency, stored in URL as EUR)
  const eurParamToDisplay = (eurVal: string | null): string => {
    if (!eurVal || Number.isNaN(Number(eurVal))) return '';
    const converted = Number(eurVal) * currency.rate_from_eur;
    return Number.isInteger(converted) ? String(converted) : converted.toFixed(2);
  };

  const [minInput, setMinInput] = useState(() => eurParamToDisplay(params.get('price_min')));
  const [maxInput, setMaxInput] = useState(() => eurParamToDisplay(params.get('price_max')));
  const debouncedMin = useDebounce(minInput, 280);
  const debouncedMax = useDebounce(maxInput, 280);
  const lastRateRef = useRef(currency.rate_from_eur);

  // Sync local inputs when URL changes externally (e.g., clicking "Under €10" or "Reset")
  useEffect(() => {
    setMinInput(eurParamToDisplay(params.get('price_min')));
    setMaxInput(eurParamToDisplay(params.get('price_max')));
    lastRateRef.current = currency.rate_from_eur;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [params.get('price_min'), params.get('price_max'), currency.rate_from_eur]);

  // Push debounced price inputs back into URL as EUR
  useEffect(() => {
    if (lastRateRef.current !== currency.rate_from_eur) return;
    const toEur = (raw: string): string => {
      const trimmed = raw.trim();
      if (trimmed === '') return '';
      const num = Number(trimmed);
      if (Number.isNaN(num) || num < 0) return '';
      return (num / currency.rate_from_eur).toFixed(2).replace(/\.00$/, '');
    };
    const nextMin = toEur(debouncedMin);
    const nextMax = toEur(debouncedMax);
    const curMin = params.get('price_min') || '';
    const curMax = params.get('price_max') || '';
    if (nextMin === curMin && nextMax === curMax) return;

    const next = new URLSearchParams(params);
    if (nextMin) next.set('price_min', nextMin);
    else next.delete('price_min');
    if (nextMax) next.set('price_max', nextMax);
    else next.delete('price_max');
    next.delete('page');
    setParams(next, { replace: true });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedMin, debouncedMax]);

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    setError(null);
    catalogApi
      .list(params.toString())
      .then((res) => {
        if (cancelled) return;
        setItems(res.items);
        setFacets(res.facets);
        setPagination(res.pagination);
      })
      .catch((err) => {
        if (cancelled) return;
        setError(err instanceof Error ? err.message : 'Failed to load catalog results.');
        setItems([]);
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [params]);

  const updateParam = (key: string, value: string) => {
    const next = new URLSearchParams(params);
    if (value.trim() === '') next.delete(key);
    else next.set(key, value);
    if (key === 'q' && value.trim() === '' && next.get('sort') === 'relevance') {
      next.delete('sort');
    }
    if (key !== 'page') next.delete('page');
    setParams(next);
  };

  const resetAll = () => {
    setMinInput('');
    setMaxInput('');
    setParams(new URLSearchParams());
  };

  const activeChips: { label: string; onRemove: () => void }[] = [];
  if (queryText) {
    activeChips.push({ label: `Search: "${queryText}"`, onRemove: () => updateParam('q', '') });
  }
  selectedPlatforms.forEach((v) =>
    activeChips.push({ label: `Platform: ${v}`, onRemove: () => setParams(toggleMulti(params, 'platform', v)) })
  );
  selectedGenres.forEach((v) =>
    activeChips.push({ label: `Genre: ${v}`, onRemove: () => setParams(toggleMulti(params, 'genre', v)) })
  );
  selectedRegions.forEach((v) =>
    activeChips.push({ label: `Region: ${v}`, onRemove: () => setParams(toggleMulti(params, 'region', v, true)) })
  );
  selectedTypes.forEach((v) =>
    activeChips.push({ label: `Type: ${v}`, onRemove: () => setParams(toggleMulti(params, 'product_type', v)) })
  );
  if (sellerFilter) activeChips.push({ label: `Seller: ${sellerFilter}`, onRemove: () => updateParam('seller', '') });
  if (tagFilter) activeChips.push({ label: `Tag: ${tagFilter}`, onRemove: () => updateParam('tag', '') });
  if (deliveryType) {
    activeChips.push({ label: `Delivery: ${deliveryType}`, onRemove: () => updateParam('delivery_type', '') });
  }
  if (params.get('price_min')) {
    activeChips.push({
      label: `Min ${currency.symbol}${eurParamToDisplay(params.get('price_min'))}`,
      onRemove: () => {
        setMinInput('');
        updateParam('price_min', '');
      },
    });
  }
  if (params.get('price_max')) {
    activeChips.push({
      label: `Max ${currency.symbol}${eurParamToDisplay(params.get('price_max'))}`,
      onRemove: () => {
        setMaxInput('');
        updateParam('price_max', '');
      },
    });
  }
  if (discountMin) {
    activeChips.push({ label: `${discountMin}%+ off`, onRemove: () => updateParam('discount_min', '') });
  }
  if (inStockOnly) activeChips.push({ label: 'In stock only', onRemove: () => updateParam('in_stock', '') });

  return (
    <div className="container">
      <div className="page-header">
        <h1>Digital Marketplace Catalog</h1>
        <p className="page-subtitle">
          {loading ? 'Loading offers...' : `${pagination.total} result(s) across verified digital sellers`}
        </p>
      </div>

      <div className="catalog-layout">
        <aside className="filter-sidebar">
          <div className="filter-sidebar-head">
            <strong className="filter-sidebar-title">
              <SlidersHorizontal size={15} color="#fad318" /> Filters
            </strong>
            {activeChips.length > 0 && (
              <button type="button" className="filter-reset-link" onClick={resetAll}>
                Clear all
              </button>
            )}
          </div>

          <div className="filter-group">
            <h4>Price Range ({currency.symbol})</h4>
            <div className="price-range-row">
              <input
                type="number"
                min="0"
                step="1"
                placeholder="Min"
                className="input"
                value={minInput}
                onChange={(e) => setMinInput(e.target.value)}
              />
              <input
                type="number"
                min="0"
                step="1"
                placeholder="Max"
                className="input"
                value={maxInput}
                onChange={(e) => setMaxInput(e.target.value)}
              />
            </div>
            <label className="filter-option" style={{ marginTop: 8 }}>
              <input
                type="checkbox"
                checked={inStockOnly}
                onChange={(e) => updateParam('in_stock', e.target.checked ? '1' : '')}
              />
              <span>In stock only</span>
            </label>
            <label className="filter-option">
              <input
                type="checkbox"
                checked={deliveryType === 'instant'}
                onChange={(e) => updateParam('delivery_type', e.target.checked ? 'instant' : '')}
              />
              <span>Instant delivery only</span>
            </label>
          </div>

          <div className="filter-group">
            <h4>Minimum Discount</h4>
            <div className="discount-pill-row">
              {[
                { val: '', label: 'Any' },
                { val: '20', label: '20%+' },
                { val: '30', label: '30%+' },
                { val: '50', label: '50%+' },
              ].map((opt) => (
                <button
                  key={opt.label}
                  type="button"
                  className={`discount-pill-btn${discountMin === opt.val ? ' active' : ''}`}
                  onClick={() => updateParam('discount_min', opt.val)}
                >
                  {opt.label}
                </button>
              ))}
            </div>
          </div>

          {facets && (
            <>
              <div className="filter-group">
                <h4>Product Type</h4>
                {facets.product_types.map((pt) => (
                  <label key={pt.slug} className="filter-option">
                    <input
                      type="checkbox"
                      checked={selectedTypes.includes(pt.slug.toLowerCase())}
                      onChange={() => setParams(toggleMulti(params, 'product_type', pt.slug))}
                    />
                    <span>{pt.name}</span>
                    <span className="filter-count">{pt.count}</span>
                  </label>
                ))}
              </div>

              <div className="filter-group">
                <h4>Platform</h4>
                {facets.platforms.map((pl) => (
                  <label key={pl.slug} className="filter-option">
                    <input
                      type="checkbox"
                      checked={selectedPlatforms.includes(pl.slug.toLowerCase())}
                      onChange={() => setParams(toggleMulti(params, 'platform', pl.slug))}
                    />
                    <span>{pl.name}</span>
                    <span className="filter-count">{pl.count}</span>
                  </label>
                ))}
              </div>

              <div className="filter-group">
                <h4>Region</h4>
                {facets.regions.map((rg) => (
                  <label key={rg.code} className="filter-option">
                    <input
                      type="checkbox"
                      checked={selectedRegions.includes(rg.code.toUpperCase())}
                      onChange={() => setParams(toggleMulti(params, 'region', rg.code, true))}
                    />
                    <span>{rg.name}</span>
                    <span className="filter-count">{rg.count}</span>
                  </label>
                ))}
              </div>

              <div className="filter-group">
                <h4>Genre</h4>
                {facets.genres.map((g) => (
                  <label key={g.slug} className="filter-option">
                    <input
                      type="checkbox"
                      checked={selectedGenres.includes(g.slug.toLowerCase())}
                      onChange={() => setParams(toggleMulti(params, 'genre', g.slug))}
                    />
                    <span>{g.name}</span>
                    <span className="filter-count">{g.count}</span>
                  </label>
                ))}
              </div>
            </>
          )}
        </aside>

        <div>
          <div className="catalog-toolbar">
            <div className="catalog-count-label">
              Results found: <strong>{pagination.total}</strong>
              {pagination.total_pages > 1 && (
                <span> • Page <strong>{pagination.page}</strong> of <strong>{pagination.total_pages}</strong></span>
              )}
            </div>
            <div className="catalog-sort-wrap">
              <label htmlFor="sort-select" className="catalog-sort-label">
                Sort by
              </label>
              <select
                id="sort-select"
                className="select"
                style={{ width: 196 }}
                value={sort}
                onChange={(e) => updateParam('sort', e.target.value)}
              >
                {queryText && <option value="relevance">Relevance</option>}
                {(facets?.sort_options ?? [{ value: 'popular', label: 'Most Popular' }]).map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.label}
                  </option>
                ))}
              </select>
            </div>
          </div>

          {activeChips.length > 0 && (
            <div className="chip-bar">
              {activeChips.map((chip) => (
                <button key={chip.label} type="button" className="filter-chip" onClick={chip.onRemove}>
                  {chip.label} <X size={12} />
                </button>
              ))}
            </div>
          )}

          {error && (
            <div className="alert alert-error" style={{ marginBottom: 16 }}>
              {error}
            </div>
          )}

          {loading ? (
            <div className="product-grid cols-4">
              {Array.from({ length: 8 }).map((_, i) => (
                <div key={i} className="skeleton" style={{ aspectRatio: '3 / 4' }} />
              ))}
            </div>
          ) : items.length === 0 ? (
            <div className="empty-state">
              <h3 style={{ marginTop: 0 }}>No games match these filters</h3>
              <p style={{ color: 'var(--text-muted)' }}>Try clearing some filters or widening your price range.</p>
              <button type="button" className="btn btn-primary" onClick={resetAll}>
                Clear all filters
              </button>
            </div>
          ) : (
            <div className="product-grid cols-4">
              {items.map((p) => (
                <ProductCard key={p.id} product={p} />
              ))}
            </div>
          )}

          {pagination.total_pages > 1 && (
            <div className="pagination">
              {Array.from({ length: pagination.total_pages }).map((_, idx) => {
                const pNum = idx + 1;
                return (
                  <button
                    key={pNum}
                    type="button"
                    className={`page-btn${pNum === pagination.page ? ' active' : ''}`}
                    onClick={() => updateParam('page', String(pNum))}
                  >
                    {pNum}
                  </button>
                );
              })}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
