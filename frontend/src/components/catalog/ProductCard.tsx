import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Heart, Tag } from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import { useCart } from '../../context/CartContext';
import { useCurrency } from '../../context/CurrencyContext';
import { useToast } from '../../context/ToastContext';
import { localCoverFallback, onImageErrorFallback } from '../../utils/media';
import type { ProductCard as ProductCardType } from '../../types/domain';

export function ProductCard({ product }: { product: ProductCardType }) {
  const navigate = useNavigate();
  const { user, wishlistIds, toggleWishlist } = useAuth();
  const { addToCart } = useCart();
  const { format } = useCurrency();
  const toast = useToast();
  const [adding, setAdding] = useState(false);

  const saved = wishlistIds.includes(product.id);
  const fullTitle = `${product.title}${product.best_offer?.platform ? ` ${product.best_offer.platform.name} Key` : ''}`;
  const savingsCents =
    product.lowest_price_cents !== null && product.original_price_cents > product.lowest_price_cents
      ? product.original_price_cents - product.lowest_price_cents
      : 0;
  const canQuickAdd = Boolean(product.best_offer && product.in_stock);

  const handleWishlist = async (e: React.MouseEvent) => {
    e.preventDefault();
    e.stopPropagation();
    if (!user) {
      toast.push('Sign in to save items to your wishlist.', 'info');
      navigate('/auth');
      return;
    }
    const added = await toggleWishlist(product.id);
    toast.push(added ? `Saved ${product.title} to wishlist.` : `Removed ${product.title} from wishlist.`, 'info');
  };

  const handleQuickAdd = async (e: React.MouseEvent) => {
    e.preventDefault();
    e.stopPropagation();
    if (!product.best_offer || !product.in_stock || adding) return;
    setAdding(true);
    try {
      await addToCart(product.best_offer.id, 1, true);
      toast.push(`Added ${product.title} (${product.best_offer.seller.name}) to cart.`);
    } catch (err: unknown) {
      toast.push(err instanceof Error ? err.message : 'Unable to add item to cart.', 'error');
    } finally {
      setAdding(false);
    }
  };

  return (
    <article
      className="product-card"
      onClick={() => navigate(`/product/${product.slug}`)}
    >
      <div className="product-card-media">
        <img
          src={product.cover_image_url}
          alt={product.title}
          loading="lazy"
          onError={onImageErrorFallback(localCoverFallback(product.slug))}
        />
      </div>

      {/* Vertical bookmark wishlist ribbon (reveals on hover, stays visible when saved) */}
      <button
        type="button"
        className={`card-wishlist-ribbon${saved ? ' active' : ''}`}
        onClick={handleWishlist}
        aria-label={saved ? 'Remove from wishlist' : 'Add to wishlist'}
        title={saved ? 'Remove from wishlist' : 'Save to wishlist'}
      >
        <svg className="ribbon-svg" viewBox="0 0 36 48" aria-hidden="true">
          <path
            d="M1 0 H35 V46 L18 36 L1 46 Z"
            fill={saved ? 'rgba(255, 46, 99, 0.28)' : 'rgba(24, 8, 60, 0.68)'}
            stroke={saved ? '#ff2e63' : 'rgba(255, 255, 255, 0.45)'}
            strokeWidth="1.5"
          />
        </svg>
        <Heart
          size={15}
          strokeWidth={2.2}
          className="ribbon-heart"
          fill={saved ? '#ff2e63' : 'none'}
          color={saved ? '#ff2e63' : '#ffffff'}
        />
      </button>

      {/* Bottom panel slides up smoothly over the artwork on hover */}
      <div className="card-sliding-panel">
        <div className="card-panel-crest">
          {product.discount_percent > 0 && (
            <div className="card-deal-pill">
              <Tag size={11} strokeWidth={2.6} />
              <span>-{product.discount_percent}% OFF</span>
            </div>
          )}

          {product.best_offer?.platform && (
            <div className="card-platform-strip">
              <span
                className="card-platform-dot"
                style={{ background: product.best_offer.platform.color_hex }}
              />
              <span>{product.best_offer.platform.name}</span>
            </div>
          )}
        </div>

        <div className="card-info-body">
          <Link
            to={`/product/${product.slug}`}
            className="card-title"
            title={fullTitle}
            onClick={(e) => e.stopPropagation()}
          >
            {fullTitle}
          </Link>

          <div className="card-region-line">
            {(product.best_offer?.region?.name ?? 'Global').toUpperCase()}
          </div>

          <div className="card-price-block">
            <div className="card-from">From</div>
            <div className="card-price-now">{format(product.lowest_price_cents)}</div>
            <div className="card-savings-line">
              {savingsCents > 0
                ? `Save ${format(savingsCents)}`
                : product.best_offer?.delivery_type === 'instant'
                  ? 'Instant delivery'
                  : `${product.offer_count} seller offer${product.offer_count === 1 ? '' : 's'}`}
            </div>
          </div>

          <div className="card-hover-actions" onClick={(e) => e.stopPropagation()}>
            <button
              type="button"
              className="card-btn-cart"
              disabled={!canQuickAdd || adding}
              onClick={handleQuickAdd}
            >
              {!canQuickAdd ? 'Out of stock' : adding ? 'Adding...' : 'Add to cart'}
            </button>
            <Link to={`/product/${product.slug}`} className="card-btn-offers">
              View offers
            </Link>
          </div>
        </div>
      </div>
    </article>
  );
}
