import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Copy, Eye, KeyRound, RotateCcw, Star } from 'lucide-react';
import { checkoutApi, ordersApi } from '../api';
import { useAuth } from '../context/AuthContext';
import { useCart } from '../context/CartContext';
import { useCurrency } from '../context/CurrencyContext';
import { useToast } from '../context/ToastContext';
import type { Order } from '../types/domain';
import { formatDateTime, statusLabel } from '../utils/format';
import { localCoverFallback, onImageErrorFallback } from '../utils/media';

export function OrderDetailPage() {
  const { orderNumber = '' } = useParams();
  const navigate = useNavigate();
  const { user, loading: authLoading } = useAuth();
  const { refreshCart } = useCart();
  const { format } = useCurrency();
  const toast = useToast();

  const [order, setOrder] = useState<Order | null>(null);
  const [loading, setLoading] = useState(true);
  const [revealed, setRevealed] = useState<Record<number, { id: number; key: string }[]>>({});
  const [reviewText, setReviewText] = useState<Record<number, string>>({});
  const [reviewRating, setReviewRating] = useState<Record<number, number>>({});

  const loadOrder = useCallback(async () => {
    setLoading(true);
    try {
      const data = await ordersApi.get(orderNumber);
      setOrder(data);
    } catch {
      setOrder(null);
    } finally {
      setLoading(false);
    }
  }, [orderNumber]);

  useEffect(() => {
    if (!authLoading && !user) {
      navigate(`/auth?next=/orders/${orderNumber}`);
      return;
    }
    if (user) void loadOrder();
  }, [authLoading, user, orderNumber, loadOrder, navigate]);

  const handleReveal = async (itemId: number) => {
    try {
      const res = await ordersApi.revealKeys(orderNumber, itemId);
      setRevealed((prev) => ({ ...prev, [itemId]: res.keys }));
      toast.push('Key decrypted and reveal logged.');
    } catch (err: unknown) {
      toast.push(err instanceof Error ? err.message : 'Unable to reveal key.', 'error');
    }
  };

  const handleRestoreCart = async () => {
    try {
      const res = await checkoutApi.restoreCart(orderNumber);
      await refreshCart();
      toast.push(`Restored ${res.restored_count} item(s) to cart.`);
      navigate('/cart');
    } catch (err: unknown) {
      toast.push(err instanceof Error ? err.message : 'Could not restore cart.', 'error');
    }
  };

  const handlePayNow = async (outcome: 'approve' | 'decline') => {
    try {
      const res = await checkoutApi.pay(orderNumber, outcome);
      setOrder(res.order);
      toast.push(res.payment_result.message, outcome === 'approve' ? 'success' : 'error');
    } catch (err: unknown) {
      toast.push(err instanceof Error ? err.message : 'Payment error.', 'error');
    }
  };

  const handleReview = async (itemId: number) => {
    try {
      await ordersApi.submitReview(orderNumber, itemId, reviewRating[itemId] ?? 5, reviewText[itemId] ?? '');
      toast.push('Thank you! Seller review submitted.');
      await loadOrder();
    } catch (err: unknown) {
      toast.push(err instanceof Error ? err.message : 'Unable to submit review.', 'error');
    }
  };

  if (loading || authLoading) return <div className="container" style={{ paddingTop: 28 }}><div className="skeleton" style={{ height: 320 }} /></div>;
  if (!order) return <div className="container" style={{ paddingTop: 40 }}><div className="empty-state"><h2>Order not found</h2></div></div>;

  return (
    <div className="container">
      <div className="page-header" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 12 }}>
        <div>
          <div style={{ fontSize: 13, color: 'var(--text-muted)', marginBottom: 4 }}>
            <Link to="/orders">← Back to Orders</Link>
          </div>
          <h1 style={{ fontFamily: 'var(--font-mono)' }}>{order.order_number}</h1>
          <div style={{ color: 'var(--text-muted)', fontSize: 13 }}>
            Placed {formatDateTime(order.created_at)} • {order.payment_method_name} • Receipt sent to {order.billing_email}
          </div>
        </div>
        <div style={{ display: 'flex', gap: 10, alignItems: 'center' }}>
          <span className={`badge badge-status-${order.status}`} style={{ fontSize: 13, padding: '6px 12px' }}>
            {statusLabel(order.status)}
          </span>
          {(order.status === 'payment_failed' || order.status === 'cancelled') && (
            <button type="button" className="btn btn-primary btn-sm" onClick={handleRestoreCart}>
              <RotateCcw size={14} /> Restore to Cart
            </button>
          )}
          {(order.status === 'pending_payment' || order.status === 'processing') && (
            <button type="button" className="btn btn-emerald btn-sm" onClick={() => handlePayNow('approve')}>
              Complete Payment
            </button>
          )}
        </div>
      </div>

      <div className="two-col-layout" style={{ paddingTop: 0 }}>
        <div style={{ display: 'grid', gap: 16 }}>
          {order.items.map((item) => {
            const plainKeys = revealed[item.id];
            return (
              <div key={item.id} className="panel">
                <div style={{ display: 'flex', gap: 14, alignItems: 'center', marginBottom: 14 }}>
                  <img
                    src={item.product_cover_snapshot}
                    alt={item.product_title_snapshot}
                    style={{ width: 64, height: 86, objectFit: 'cover', borderRadius: 6 }}
                    onError={onImageErrorFallback(localCoverFallback(item.product_slug_snapshot))}
                  />
                  <div style={{ flex: 1 }}>
                    <Link to={`/product/${item.product_slug_snapshot}`} style={{ fontWeight: 900, fontSize: 18 }}>
                      {item.product_title_snapshot}
                    </Link>
                    <div style={{ fontSize: 12, color: 'var(--text-muted)', marginTop: 3 }}>
                      {item.platform_name_snapshot} • {item.region_name_snapshot} • Seller: {item.seller_name_snapshot}
                    </div>
                    <div style={{ fontSize: 13, marginTop: 4 }}>
                      {item.quantity} × {format(item.unit_price_cents)} = <strong style={{ color: 'var(--accent-yellow)' }}>{format(item.line_total_cents)}</strong>
                    </div>
                  </div>
                </div>

                {order.status === 'fulfilled' && (
                  <div style={{ display: 'grid', gap: 8 }}>
                    {plainKeys ? (
                      plainKeys.map((k) => (
                        <div key={k.id} className="key-box">
                          <span>{k.key}</span>
                          <button
                            type="button"
                            className="btn btn-secondary btn-sm"
                            onClick={() => {
                              navigator.clipboard?.writeText(k.key);
                              toast.push('Key copied to clipboard!');
                            }}
                          >
                            <Copy size={13} /> Copy
                          </button>
                        </div>
                      ))
                    ) : (
                      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
                        <div style={{ fontFamily: 'var(--font-mono)', color: 'var(--text-muted)', fontSize: 14, display: 'flex', alignItems: 'center', gap: 8 }}>
                          <KeyRound size={15} />
                          {item.keys.map((k) => k.masked_key).join(', ')}
                        </div>
                        <button type="button" className="btn btn-primary btn-sm" onClick={() => handleReveal(item.id)}>
                          <Eye size={14} /> Reveal Digital Key{item.quantity > 1 ? 's' : ''}
                        </button>
                      </div>
                    )}

                    {!item.has_review && (
                      <div style={{ borderTop: '1px solid var(--border-subtle)', marginTop: 10, paddingTop: 12 }}>
                        <div style={{ fontSize: 12, fontWeight: 700, marginBottom: 6, color: 'var(--text-secondary)', display: 'flex', alignItems: 'center', gap: 6 }}>
                          <Star size={13} color="#fad318" /> Rate seller {item.seller_name_snapshot}
                        </div>
                        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                          <select
                            className="select"
                            style={{ width: 90 }}
                            value={reviewRating[item.id] ?? 5}
                            onChange={(e) => setReviewRating((prev) => ({ ...prev, [item.id]: Number(e.target.value) }))}
                          >
                            {[5, 4, 3, 2, 1].map((r) => (
                              <option key={r} value={r}>{r} ★</option>
                            ))}
                          </select>
                          <input
                            className="input"
                            style={{ flex: 1, minWidth: 180 }}
                            placeholder="Share feedback on delivery speed..."
                            value={reviewText[item.id] ?? ''}
                            onChange={(e) => setReviewText((prev) => ({ ...prev, [item.id]: e.target.value }))}
                          />
                          <button type="button" className="btn btn-secondary btn-sm" onClick={() => handleReview(item.id)}>
                            Submit Review
                          </button>
                        </div>
                      </div>
                    )}
                  </div>
                )}
              </div>
            );
          })}
        </div>

        <aside style={{ display: 'grid', gap: 16 }}>
          <div className="panel">
            <h3 style={{ margin: '0 0 12px', fontSize: 17, fontWeight: 900 }}>Payment Receipt</h3>
            <div className="summary-row"><span>Subtotal</span><strong>{format(order.subtotal_cents)}</strong></div>
            {order.discount_cents > 0 && (
              <div className="summary-row" style={{ color: 'var(--accent-emerald)' }}>
                <span>Discount ({order.coupon_code})</span><strong>-{format(order.discount_cents)}</strong>
              </div>
            )}
            <div className="summary-row"><span>Service Fee</span><strong>{format(order.service_fee_cents)}</strong></div>
            <div className="summary-row summary-total">
              <span>Total</span><span style={{ color: 'var(--accent-yellow)' }}>{format(order.total_cents)}</span>
            </div>
          </div>

          <div className="panel">
            <h3 style={{ margin: '0 0 12px', fontSize: 17, fontWeight: 900 }}>Order Timeline</h3>
            <div style={{ display: 'grid', gap: 12 }}>
              {order.events.map((ev) => (
                <div key={ev.id} style={{ borderLeft: '2px solid var(--accent-yellow)', paddingLeft: 12 }}>
                  <div style={{ fontSize: 13, fontWeight: 700 }}>{ev.message}</div>
                  <div style={{ fontSize: 11, color: 'var(--text-muted)' }}>{formatDateTime(ev.created_at)}</div>
                </div>
              ))}
            </div>
          </div>
        </aside>
      </div>
    </div>
  );
}
