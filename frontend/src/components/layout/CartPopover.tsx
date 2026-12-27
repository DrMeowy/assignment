import { useEffect, useRef } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { HelpCircle, Trash2, X } from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import { useCart } from '../../context/CartContext';
import { useCurrency } from '../../context/CurrencyContext';
import { useToast } from '../../context/ToastContext';
import { localCoverFallback, onImageErrorFallback } from '../../utils/media';

export function CartPopover({ anchorRef }: { anchorRef: React.RefObject<HTMLDivElement | null> }) {
  const navigate = useNavigate();
  const { user } = useAuth();
  const { cart, drawerOpen, setDrawerOpen, updateQuantity, removeItem } = useCart();
  const { format } = useCurrency();
  const toast = useToast();
  const popRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!drawerOpen) return;

    const onDocClick = (e: MouseEvent) => {
      const target = e.target as Node;
      if (anchorRef.current?.contains(target)) return;
      if (popRef.current?.contains(target)) return;
      setDrawerOpen(false);
    };
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setDrawerOpen(false);
    };
    const onResize = () => {
      if (window.innerWidth <= 860) setDrawerOpen(false);
    };

    document.addEventListener('mousedown', onDocClick);
    window.addEventListener('keydown', onKeyDown);
    window.addEventListener('resize', onResize);
    return () => {
      document.removeEventListener('mousedown', onDocClick);
      window.removeEventListener('keydown', onKeyDown);
      window.removeEventListener('resize', onResize);
    };
  }, [drawerOpen, anchorRef, setDrawerOpen]);

  if (!drawerOpen) return null;

  const totalSavings = cart.items.reduce((sum, it) => {
    const orig = it.original_price_cents > it.unit_price_cents ? it.original_price_cents : it.unit_price_cents;
    return sum + (orig - it.unit_price_cents) * it.quantity;
  }, 0);

  const goCheckout = () => {
    setDrawerOpen(false);
    navigate(user ? '/checkout' : '/auth?next=/checkout');
  };

  return (
    <div ref={popRef} className="cart-popover" role="dialog" aria-label="Shopping cart">
      <div className="cart-popover-arrow" aria-hidden="true" />

      <div className="cart-popover-head">
        <h3>My shopping cart</h3>
        <button
          type="button"
          className="cart-popover-close"
          onClick={() => setDrawerOpen(false)}
          aria-label="Close cart"
        >
          <X size={20} strokeWidth={2.2} />
        </button>
      </div>

      {cart.items.length === 0 ? (
        <div className="cart-popover-empty">
          <p>Your shopping cart is empty.</p>
          <Link to="/catalog" className="btn btn-primary btn-block" onClick={() => setDrawerOpen(false)}>
            Browse games
          </Link>
        </div>
      ) : (
        <>
          <div className="cart-popover-items">
            {cart.items.map((item) => {
              const itemSavings =
                item.original_price_cents > item.unit_price_cents
                  ? (item.original_price_cents - item.unit_price_cents) * item.quantity
                  : 0;
              return (
                <div key={item.id} className="cart-pop-item">
                  <img
                    src={item.product.cover_image_url}
                    alt={item.product.title}
                    className="cart-pop-thumb"
                    onError={onImageErrorFallback(localCoverFallback(item.product.slug))}
                  />
                  <div className="cart-pop-body">
                    <div className="cart-pop-seller-row">
                      <span className="cart-pop-seller">
                        <span className="cart-pop-seller-dot" />
                        {item.seller.name}
                      </span>
                      <button
                        type="button"
                        className="cart-pop-trash"
                        onClick={() => removeItem(item.id)}
                        aria-label={`Remove ${item.product.title}`}
                      >
                        <Trash2 size={15} />
                      </button>
                    </div>

                    <Link
                      to={`/product/${item.product.slug}`}
                      className="cart-pop-title"
                      onClick={() => setDrawerOpen(false)}
                    >
                      {item.product.title} ({item.platform.name}) Key {item.region.code}
                    </Link>

                    <div className="cart-pop-kind">
                      Digital product <HelpCircle size={12} />
                    </div>

                    <div className="cart-pop-controls">
                      <div className="cart-pop-qty">
                        <button
                          type="button"
                          onClick={() =>
                            updateQuantity(item.id, item.quantity - 1).catch((err) =>
                              toast.push(err.message, 'error')
                            )
                          }
                          aria-label="Decrease quantity"
                        >
                          −
                        </button>
                        <span>{item.quantity}</span>
                        <button
                          type="button"
                          onClick={() =>
                            updateQuantity(item.id, item.quantity + 1).catch((err) =>
                              toast.push(err.message, 'error')
                            )
                          }
                          aria-label="Increase quantity"
                        >
                          +
                        </button>
                      </div>
                      <strong className="cart-pop-price">{format(item.line_total_cents)}</strong>
                    </div>

                    {itemSavings > 0 && (
                      <div className="cart-pop-savings">You save: {format(itemSavings)}</div>
                    )}
                  </div>
                </div>
              );
            })}
          </div>

          <div className="cart-popover-summary">
            <div className="cart-pop-fee-row">
              <span>Service fee:</span>
              <span className="cart-pop-fee-val">
                -- <HelpCircle size={12} />
              </span>
            </div>

            <div className="cart-pop-total-row">
              <span className="cart-pop-total-label">Total</span>
              <div className="cart-pop-total-right">
                <strong className="cart-pop-total-val">{format(cart.subtotal_cents)}</strong>
                {totalSavings > 0 && (
                  <div className="cart-pop-savings">You save: {format(totalSavings)}</div>
                )}
              </div>
            </div>

            <div className="cart-pop-actions">
              <Link to="/cart" className="btn btn-primary btn-lg btn-block" onClick={() => setDrawerOpen(false)}>
                View cart
              </Link>
              <button type="button" className="cart-pop-checkout-btn" onClick={goCheckout}>
                Checkout now
              </button>
            </div>
          </div>
        </>
      )}
    </div>
  );
}
