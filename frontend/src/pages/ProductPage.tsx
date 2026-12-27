import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { CheckCircle2, Globe, Heart, ShieldCheck, ShoppingCart, Star, Zap } from 'lucide-react';
import { catalogApi } from '../api';
import { ProductCard } from '../components/catalog/ProductCard';
import { useAuth } from '../context/AuthContext';
import { useCart } from '../context/CartContext';
import { useCurrency } from '../context/CurrencyContext';
import { useToast } from '../context/ToastContext';
import type { ProductDetail, ProductOffer } from '../types/domain';
import { formatDate } from '../utils/format';
import { localCoverFallback, onImageErrorFallback } from '../utils/media';

export function ProductPage() {
  const { slug = '' } = useParams();
  const navigate = useNavigate();
  const { user, wishlistIds, toggleWishlist } = useAuth();
  const { addToCart } = useCart();
  const { format } = useCurrency();
  const toast = useToast();

  const [product, setProduct] = useState<ProductDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [addingOfferId, setAddingOfferId] = useState<number | null>(null);

  const [filterPlatform, setFilterPlatform] = useState('');
  const [filterRegion, setFilterRegion] = useState('');
  const [filterEdition, setFilterEdition] = useState('');
  const [offerSort, setOfferSort] = useState('price_asc');

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    setError(null);
    catalogApi
      .getProduct(slug)
      .then((res) => {
        if (!cancelled) {
          setProduct(res);
          setFilterPlatform('');
          setFilterRegion('');
          setFilterEdition('');
        }
      })
      .catch((err) => {
        if (!cancelled) setError(err?.message || 'Product not found.');
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [slug]);

  const offerPlatforms = useMemo(() => {
    const map = new Map<string, string>();
    product?.offers.forEach((o) => map.set(o.platform.slug, o.platform.name));
    return Array.from(map.entries());
  }, [product]);

  const offerRegions = useMemo(() => {
    const map = new Map<string, string>();
    product?.offers.forEach((o) => map.set(o.region.code, o.region.name));
    return Array.from(map.entries());
  }, [product]);

  const offerEditions = useMemo(() => {
    const map = new Map<string, string>();
    product?.offers.forEach((o) => {
      if (o.edition) map.set(o.edition.slug, o.edition.name);
    });
    return Array.from(map.entries());
  }, [product]);

  const filteredOffers = useMemo(() => {
    if (!product) return [];
    const list = product.offers.filter((o) => {
      if (filterPlatform && o.platform.slug !== filterPlatform) return false;
      if (filterRegion && o.region.code !== filterRegion) return false;
      if (filterEdition && o.edition?.slug !== filterEdition) return false;
      return true;
    });
    return [...list].sort((a, b) => {
      if (offerSort === 'rating_desc') return b.seller.avg_rating - a.seller.avg_rating || a.price_cents - b.price_cents;
      if (offerSort === 'instant_first') {
        const ai = a.delivery_type === 'instant' ? 0 : 1;
        const bi = b.delivery_type === 'instant' ? 0 : 1;
        return ai - bi || a.price_cents - b.price_cents;
      }
      return (a.in_stock ? 0 : 1) - (b.in_stock ? 0 : 1) || a.price_cents - b.price_cents;
    });
  }, [product, filterPlatform, filterRegion, filterEdition, offerSort]);

  const handleAdd = async (offer: ProductOffer) => {
    setAddingOfferId(offer.id);
    try {
      await addToCart(offer.id, 1, true);
      toast.push(`Added ${product?.title} (${offer.seller.name}) to cart.`);
    } catch (err: unknown) {
      toast.push(err instanceof Error ? err.message : 'Unable to add item.', 'error');
    } finally {
      setAddingOfferId(null);
    }
  };

  if (loading) {
    return (
      <div className="container" style={{ paddingTop: 28 }}>
        <div className="skeleton" style={{ height: 380, borderRadius: 16 }} />
      </div>
    );
  }

  if (error || !product) {
    return (
      <div className="container" style={{ paddingTop: 40 }}>
        <div className="empty-state">
          <h2>{error || 'Product not found'}</h2>
          <Link to="/catalog" className="btn btn-primary">
            Back to Catalog
          </Link>
        </div>
      </div>
    );
  }

  const bestOffer = filteredOffers.find((o) => o.in_stock) || product.offers.find((o) => o.in_stock) || null;
  const saved = wishlistIds.includes(product.id);

  return (
    <div className="container">
      <div style={{ paddingTop: 18, fontSize: 13, color: 'var(--text-muted)' }}>
        <Link to="/">Home</Link> / <Link to="/catalog">Catalog</Link> / <span style={{ color: '#fff' }}>{product.title}</span>
      </div>

      <div className="product-hero-grid">
        <div>
          <img
            src={product.cover_image_url}
            alt={product.title}
            className="product-cover-large"
            onError={onImageErrorFallback(localCoverFallback(product.slug))}
          />
        </div>

        <div className="panel">
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
            <span className="badge badge-platform">{product.product_type.name}</span>
            {product.metacritic_score && (
              <span className="badge badge-instant">Metacritic {product.metacritic_score}</span>
            )}
            {product.age_rating && <span className="badge badge-platform">{product.age_rating}</span>}
          </div>

          <h1 style={{ margin: '10px 0 6px', fontSize: 32, fontWeight: 900, letterSpacing: '-0.02em' }}>
            {product.title}
          </h1>
          <p style={{ margin: '0 0 14px', color: 'var(--text-secondary)' }}>{product.short_description}</p>

          <div className="info-pills">
            {product.genres.map((g) => (
              <Link key={g.slug} to={`/catalog?genre=${g.slug}`} className="suggest-chip">
                {g.name}
              </Link>
            ))}
          </div>

          <p style={{ color: 'var(--text-secondary)', fontSize: 14, lineHeight: 1.65 }}>{product.description}</p>

          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12, marginTop: 18, fontSize: 13 }}>
            <div>
              <div style={{ color: 'var(--text-muted)', fontSize: 11, fontWeight: 700, textTransform: 'uppercase' }}>Release Date</div>
              <strong>{formatDate(product.release_date)}</strong>
            </div>
            {product.publisher && (
              <div>
                <div style={{ color: 'var(--text-muted)', fontSize: 11, fontWeight: 700, textTransform: 'uppercase' }}>Publisher</div>
                <strong>{product.publisher.name}</strong>
              </div>
            )}
            {product.developer && (
              <div>
                <div style={{ color: 'var(--text-muted)', fontSize: 11, fontWeight: 700, textTransform: 'uppercase' }}>Developer</div>
                <strong>{product.developer.name}</strong>
              </div>
            )}
          </div>
        </div>

        <aside className="panel product-buy-box" style={{ borderColor: 'rgba(250, 211, 24, 0.45)' }}>
          <div style={{ fontSize: 11, textTransform: 'uppercase', color: 'var(--text-muted)', fontWeight: 800 }}>
            Best Available Offer
          </div>
          {bestOffer ? (
            <>
              <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, marginTop: 6 }}>
                <span style={{ fontSize: 34, fontWeight: 900, color: 'var(--accent-yellow)' }}>
                  {format(bestOffer.price_cents)}
                </span>
                {bestOffer.discount_percent > 0 && (
                  <>
                    <span className="card-price-old">{format(bestOffer.original_price_cents)}</span>
                    <span className="badge badge-discount">-{bestOffer.discount_percent}%</span>
                  </>
                )}
              </div>

              <div style={{ display: 'grid', gap: 8, margin: '14px 0', fontSize: 13 }}>
                <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                  <span style={{ color: 'var(--text-muted)' }}>Seller</span>
                  <Link to={`/seller/${bestOffer.seller.slug}`} style={{ fontWeight: 800, color: '#fff' }}>
                    {bestOffer.seller.name}
                  </Link>
                </div>
                <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                  <span style={{ color: 'var(--text-muted)' }}>Platform</span>
                  <strong>{bestOffer.platform.name}</strong>
                </div>
                <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                  <span style={{ color: 'var(--text-muted)' }}>Region</span>
                  <strong style={{ color: 'var(--accent-cyan)' }}>{bestOffer.region.name}</strong>
                </div>
                <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                  <span style={{ color: 'var(--text-muted)' }}>Stock</span>
                  <strong style={{ color: 'var(--accent-emerald)' }}>{bestOffer.stock_count} key(s) ready</strong>
                </div>
              </div>

              <button
                type="button"
                className="btn btn-primary btn-lg btn-block"
                disabled={addingOfferId === bestOffer.id}
                onClick={() => handleAdd(bestOffer)}
              >
                <ShoppingCart size={18} />
                {addingOfferId === bestOffer.id ? 'Adding...' : 'Add Best Offer to Cart'}
              </button>
            </>
          ) : (
            <p style={{ color: 'var(--text-muted)' }}>Currently out of stock across all sellers.</p>
          )}

          <button
            type="button"
            className="btn btn-secondary btn-block"
            style={{ marginTop: 10 }}
            onClick={async () => {
              if (!user) {
                navigate('/auth');
                return;
              }
              const added = await toggleWishlist(product.id);
              toast.push(added ? 'Added to wishlist.' : 'Removed from wishlist.', 'info');
            }}
          >
            <Heart size={16} fill={saved ? '#ff4d6d' : 'none'} color={saved ? '#ff4d6d' : 'currentColor'} />
            {saved ? 'Saved in Wishlist' : 'Add to Wishlist'}
          </button>

          <div className="alert" style={{ marginTop: 14, fontSize: 12 }}>
            <Globe size={13} style={{ verticalAlign: 'middle', marginRight: 6 }} />
            Always verify the region tag matches your store account before purchasing.
          </div>
        </aside>
      </div>

      {/* Multi-seller offers comparison */}
      <section style={{ marginTop: 40 }}>
        <div className="block-header">
          <div>
            <h2 className="block-title">Compare {filteredOffers.length} Seller Offer(s)</h2>
            <p className="block-subtitle">Every seller holds live encrypted keys — pick the best price, platform, or rating.</p>
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
            <select className="select" style={{ width: 150 }} value={filterPlatform} onChange={(e) => setFilterPlatform(e.target.value)}>
              <option value="">All Platforms</option>
              {offerPlatforms.map(([sl, nm]) => (
                <option key={sl} value={sl}>{nm}</option>
              ))}
            </select>
            <select className="select" style={{ width: 145 }} value={filterRegion} onChange={(e) => setFilterRegion(e.target.value)}>
              <option value="">All Regions</option>
              {offerRegions.map(([code, nm]) => (
                <option key={code} value={code}>{nm}</option>
              ))}
            </select>
            {offerEditions.length > 1 && (
              <select className="select" style={{ width: 155 }} value={filterEdition} onChange={(e) => setFilterEdition(e.target.value)}>
                <option value="">All Editions</option>
                {offerEditions.map(([sl, nm]) => (
                  <option key={sl} value={sl}>{nm}</option>
                ))}
              </select>
            )}
            <select className="select" style={{ width: 170 }} value={offerSort} onChange={(e) => setOfferSort(e.target.value)}>
              <option value="price_asc">Lowest Price</option>
              <option value="rating_desc">Highest Seller Rating</option>
              <option value="instant_first">Instant Delivery First</option>
            </select>
            {(filterPlatform || filterRegion || filterEdition) && (
              <button
                type="button"
                className="btn btn-secondary btn-sm"
                onClick={() => {
                  setFilterPlatform('');
                  setFilterRegion('');
                  setFilterEdition('');
                }}
              >
                Reset
              </button>
            )}
          </div>
        </div>

        <div className="offers-list">
          {filteredOffers.length === 0 && (
            <div className="empty-state" style={{ padding: '28px 20px' }}>
              <p style={{ margin: '0 0 12px', color: 'var(--text-muted)' }}>
                No seller offers match that platform / region / edition combination.
              </p>
              <button
                type="button"
                className="btn btn-primary btn-sm"
                onClick={() => {
                  setFilterPlatform('');
                  setFilterRegion('');
                  setFilterEdition('');
                }}
              >
                Show all offers
              </button>
            </div>
          )}
          {filteredOffers.map((offer, idx) => (
            <div key={offer.id} className={`offer-row${idx === 0 ? ' promoted' : ''}`}>
              <div>
                <Link to={`/seller/${offer.seller.slug}`} className="offer-seller-name">
                  {offer.seller.name}
                  {offer.seller.is_verified && <CheckCircle2 size={15} color="#23c299" />}
                </Link>
                <div style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 12, color: 'var(--text-muted)', marginTop: 4 }}>
                  <span style={{ color: '#fad318', fontWeight: 800, display: 'inline-flex', alignItems: 'center', gap: 3 }}>
                    <Star size={12} fill="#fad318" /> {offer.seller.avg_rating.toFixed(2)}
                  </span>
                  <span>{offer.seller.total_sales?.toLocaleString()} sales</span>
                  <span>{offer.seller.response_time_label}</span>
                </div>
              </div>

              <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center' }}>
                <span className="badge badge-platform" style={{ borderLeft: `3px solid ${offer.platform.color_hex}` }}>
                  {offer.platform.name}
                </span>
                <span className="badge badge-region">{offer.region.code}</span>
                {offer.edition && <span className="badge badge-platform">{offer.edition.name}</span>}
                {offer.delivery_type === 'instant' && (
                  <span className="badge badge-instant">
                    <Zap size={11} /> Instant
                  </span>
                )}
              </div>

              <div style={{ fontSize: 12, color: offer.in_stock ? 'var(--accent-emerald)' : 'var(--accent-pink)', fontWeight: 700 }}>
                {offer.in_stock ? `${offer.stock_count} key(s) in stock` : 'Out of stock'}
              </div>

              <div style={{ display: 'flex', alignItems: 'center', gap: 16 }}>
                <div>
                  <div className="offer-price">{format(offer.price_cents)}</div>
                  {offer.discount_percent > 0 && (
                    <div className="card-price-old" style={{ textAlign: 'right' }}>
                      {format(offer.original_price_cents)}
                    </div>
                  )}
                </div>
                <button
                  type="button"
                  className="btn btn-primary btn-sm"
                  disabled={!offer.in_stock || addingOfferId === offer.id}
                  onClick={() => handleAdd(offer)}
                >
                  <ShoppingCart size={14} /> Add
                </button>
              </div>
            </div>
          ))}
        </div>
      </section>

      {/* System Requirements */}
      {Object.keys(product.system_requirements).length > 0 && (
        <section style={{ marginTop: 40 }}>
          <h2 className="block-title" style={{ marginBottom: 14 }}>System Requirements</h2>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(280px, 1fr))', gap: 16 }}>
            {Object.entries(product.system_requirements).map(([tier, req]) => (
              <div key={tier} className="panel">
                <h4 style={{ margin: '0 0 10px', textTransform: 'uppercase', color: 'var(--accent-yellow)', fontSize: 12 }}>
                  {tier}
                </h4>
                <div style={{ display: 'grid', gap: 6, fontSize: 13 }}>
                  <div><span style={{ color: 'var(--text-muted)' }}>OS:</span> {req.os}</div>
                  <div><span style={{ color: 'var(--text-muted)' }}>CPU:</span> {req.processor}</div>
                  <div><span style={{ color: 'var(--text-muted)' }}>RAM:</span> {req.memory}</div>
                  <div><span style={{ color: 'var(--text-muted)' }}>GPU:</span> {req.graphics}</div>
                  <div><span style={{ color: 'var(--text-muted)' }}>Storage:</span> {req.storage}</div>
                </div>
              </div>
            ))}
          </div>
        </section>
      )}

      {/* Activation info note */}
      <div className="alert" style={{ marginTop: 24, display: 'flex', alignItems: 'center', gap: 10 }}>
        <ShieldCheck size={18} color="#23c299" />
        <span>{bestOffer?.activation_instructions || 'Keys can be redeemed directly on the listed platform launcher after purchase.'}</span>
      </div>

      {/* Related products */}
      {product.related.length > 0 && (
        <section style={{ marginTop: 44 }}>
          <h2 className="block-title" style={{ marginBottom: 16 }}>You May Also Like</h2>
          <div className="product-grid cols-4">
            {product.related.map((p) => (
              <ProductCard key={p.id} product={p} />
            ))}
          </div>
        </section>
      )}
    </div>
  );
}
