import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { AlertTriangle, Trash2 } from 'lucide-react';
import { cartApi } from '../api';
import { useAuth } from '../context/AuthContext';
import { useCart } from '../context/CartContext';
import { useCurrency } from '../context/CurrencyContext';
import { useToast } from '../context/ToastContext';
import { localCoverFallback, onImageErrorFallback } from '../utils/media';

export function CartPage() {
  const navigate = useNavigate();
  const { user } = useAuth();
  const { cart, updateQuantity, removeItem, clearCart } = useCart();
  const { format } = useCurrency();
  const toast = useToast();

  const [couponInput, setCouponInput] = useState('');
  const [couponApplied, setCouponApplied] = useState<{ code: string; discount_cents: number; description: string } | null>(null);
  const [couponError, setCouponError] = useState<string | null>(null);

  const applyCoupon = async (e: React.FormEvent) => {
    e.preventDefault();
    setCouponError(null);
    try {
      const res = await cartApi.validateCoupon(couponInput);
      setCouponApplied({
        code: res.coupon.code,
        discount_cents: res.discount_cents,
        description: res.coupon.description,
      });
      toast.push(`Coupon ${res.coupon.code} applied!`);
    } catch (err: unknown) {
      setCouponApplied(null);
      setCouponError(err instanceof Error ? err.message : 'Invalid coupon.');
    }
  };

  const goCheckout = () => {
    const qs = couponApplied ? `?coupon=${encodeURIComponent(couponApplied.code)}` : '';
    if (!user) {
      navigate(`/auth?next=${encodeURIComponent(`/checkout${qs}`)}`);
    } else {
      navigate(`/checkout${qs}`);
    }
  };

  if (cart.items.length === 0) {
    return (
      <div className="container" style={{ paddingTop: 48 }}>
        <div className="empty-state">
          <h1 style={{ marginTop: 0 }}>Your Shopping Cart is Empty</h1>
          <p style={{ color: 'var(--text-muted)', marginBottom: 20 }}>
            Add digital keys as a guest or signed-in member — your cart stays synced automatically.
          </p>
          <Link to="/catalog" className="btn btn-primary btn-lg">
            Browse Games
          </Link>
        </div>
      </div>
    );
  }

  const estimatedTotal = Math.max(0, cart.subtotal_cents - (couponApplied?.discount_cents ?? 0));

  return (
    <div className="container">
      <div className="page-header" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end', flexWrap: 'wrap', gap: 12 }}>
        <div>
          <h1>Shopping Cart ({cart.item_count})</h1>
          <p style={{ margin: 0, color: 'var(--text-muted)' }}>
            {user ? 'Ready for instant key checkout.' : 'Guest cart active — sign in at checkout to complete purchase.'}
          </p>
        </div>
        <button type="button" className="btn btn-secondary btn-sm" onClick={() => clearCart()}>
          <Trash2 size={14} /> Clear Cart
        </button>
      </div>

      {cart.warnings.length > 0 && (
        <div className="alert alert-warn" style={{ marginBottom: 16 }}>
          {cart.warnings.map((w) => (
            <div key={w} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
              <AlertTriangle size={14} /> {w}
            </div>
          ))}
        </div>
      )}

      <div className="two-col-layout" style={{ paddingTop: 0 }}>
        <div style={{ display: 'grid', gap: 12 }}>
          {cart.items.map((item) => (
            <div key={item.id} className="cart-row">
              <img
                src={item.product.cover_image_url}
                alt={item.product.title}
                onError={onImageErrorFallback(localCoverFallback(item.product.slug))}
              />
              <div>
                <Link to={`/product/${item.product.slug}`} style={{ fontWeight: 800, fontSize: 16 }}>
                  {item.product.title}
                </Link>
                <div style={{ fontSize: 12, color: 'var(--text-muted)', marginTop: 4 }}>
                  {item.platform.name} • {item.region.name}
                  {item.product.edition_name ? ` • ${item.product.edition_name}` : ''}
                </div>
                <div style={{ fontSize: 12, color: 'var(--text-secondary)', marginTop: 4 }}>
                  Seller: <Link to={`/seller/${item.seller.slug}`} style={{ fontWeight: 700 }}>{item.seller.name}</Link>
                  {' '}• <span style={{ color: 'var(--accent-emerald)' }}>{item.stock_count} in stock</span>
                </div>
              </div>

              <div className="qty-control">
                <button type="button" onClick={() => updateQuantity(item.id, item.quantity - 1).catch((e) => toast.push(e.message, 'error'))}>−</button>
                <span>{item.quantity}</span>
                <button type="button" onClick={() => updateQuantity(item.id, item.quantity + 1).catch((e) => toast.push(e.message, 'error'))}>+</button>
              </div>

              <div style={{ textAlign: 'right' }}>
                <div style={{ fontSize: 18, fontWeight: 900, color: 'var(--accent-yellow)' }}>
                  {format(item.line_total_cents)}
                </div>
                <div style={{ fontSize: 11, color: 'var(--text-muted)' }}>
                  {format(item.unit_price_cents)} each
                </div>
                <button
                  type="button"
                  onClick={() => removeItem(item.id)}
                  style={{ background: 'none', border: 'none', color: '#ff8fa3', fontSize: 12, cursor: 'pointer', marginTop: 4, padding: 0 }}
                >
                  Remove
                </button>
              </div>
            </div>
          ))}
        </div>

        <aside className="panel" style={{ position: 'sticky', top: 130 }}>
          <h3 style={{ margin: '0 0 14px', fontSize: 18, fontWeight: 900 }}>Order Summary</h3>

          <form onSubmit={applyCoupon} style={{ display: 'flex', gap: 8, marginBottom: 10 }}>
            <input
              className="input"
              placeholder="Promo code (e.g. SAVE10)"
              value={couponInput}
              onChange={(e) => setCouponInput(e.target.value)}
            />
            <button type="submit" className="btn btn-secondary btn-sm">
              Apply
            </button>
          </form>
          {couponError && <div style={{ fontSize: 12, color: '#ff8fa3', marginBottom: 8 }}>{couponError}</div>}
          {couponApplied && (
            <div style={{ fontSize: 12, color: 'var(--accent-emerald)', marginBottom: 10 }}>
              ✓ <strong>{couponApplied.code}</strong>: {couponApplied.description}
            </div>
          )}

          <div className="summary-row">
            <span>Subtotal</span>
            <strong>{format(cart.subtotal_cents)}</strong>
          </div>
          {couponApplied && (
            <div className="summary-row" style={{ color: 'var(--accent-emerald)' }}>
              <span>Promo ({couponApplied.code})</span>
              <strong>-{format(couponApplied.discount_cents)}</strong>
            </div>
          )}
          <div className="summary-row">
            <span>Payment fee</span>
            <span>Calculated at checkout</span>
          </div>
          <div className="summary-row summary-total">
            <span>Estimated Total</span>
            <span style={{ color: 'var(--accent-yellow)' }}>{format(estimatedTotal)}</span>
          </div>

          <button type="button" className="btn btn-primary btn-lg btn-block" style={{ marginTop: 16 }} onClick={goCheckout}>
            {user ? 'Continue to Checkout' : 'Sign In to Checkout'}
          </button>
        </aside>
      </div>
    </div>
  );
}
