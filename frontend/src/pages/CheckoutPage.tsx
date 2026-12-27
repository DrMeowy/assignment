import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { CreditCard, ShieldCheck, Wallet } from 'lucide-react';
import { checkoutApi, metaApi } from '../api';
import { useAuth } from '../context/AuthContext';
import { useCart } from '../context/CartContext';
import { useCurrency } from '../context/CurrencyContext';
import { useToast } from '../context/ToastContext';
import type { Order, PaymentMethod } from '../types/domain';

export function CheckoutPage() {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const { user, loading: authLoading } = useAuth();
  const { cart, refreshCart } = useCart();
  const { format } = useCurrency();
  const toast = useToast();

  const [methods, setMethods] = useState<PaymentMethod[]>([]);
  const [selectedMethod, setSelectedMethod] = useState('wallet');
  const [couponCode, setCouponCode] = useState(params.get('coupon') || '');
  const [appliedCoupon, setAppliedCoupon] = useState(params.get('coupon') || '');
  const [billingEmail, setBillingEmail] = useState('');
  const [preview, setPreview] = useState<Awaited<ReturnType<typeof checkoutApi.preview>> | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  // Simulator modal state
  const [pendingOrder, setPendingOrder] = useState<Order | null>(null);
  const [threeDsPending, setThreeDsPending] = useState(false);
  const [simBusy, setSimBusy] = useState(false);

  // Stable idempotency key per checkout snapshot (prevents duplicate orders on double-click / retry)
  const cartSignature = useMemo(
    () => cart.items.map((it) => `${it.offer_id}:${it.quantity}`).join('|'),
    [cart.items]
  );
  const idemKey = useMemo(
    () => `ord-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`,
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [cartSignature, selectedMethod, appliedCoupon]
  );

  useEffect(() => {
    if (!authLoading && !user) {
      navigate('/auth?next=/checkout');
    } else if (user && !billingEmail) {
      setBillingEmail(user.email);
    }
  }, [authLoading, user, billingEmail, navigate]);

  useEffect(() => {
    metaApi.getPaymentMethods().then((res) => {
      setMethods(res.payment_methods);
      if (res.payment_methods.length > 0) setSelectedMethod(res.payment_methods[0].code);
    });
  }, []);

  useEffect(() => {
    if (!user || cart.items.length === 0) return;
    setError(null);
    checkoutApi
      .preview(selectedMethod, appliedCoupon || undefined)
      .then(setPreview)
      .catch((err) => {
        setError(err?.message || 'Unable to compute checkout totals.');
        if (appliedCoupon) setAppliedCoupon('');
      });
  }, [user, cart.items.length, selectedMethod, appliedCoupon]);

  const handlePlaceOrder = async () => {
    setBusy(true);
    setError(null);
    try {
      const order = await checkoutApi.createOrder({
        payment_method: selectedMethod,
        coupon_code: appliedCoupon || undefined,
        billing_email: billingEmail,
        idempotency_key: idemKey,
      });
      await refreshCart();
      setPendingOrder(order);
      setThreeDsPending(false);
    } catch (err: unknown) {
      setError(err instanceof Error ? err.message : 'Order creation failed.');
    } finally {
      setBusy(false);
    }
  };

  const runSimulation = async (outcome: 'approve' | 'decline' | 'timeout' | '3ds_required', threeDsAction?: 'complete' | 'fail') => {
    if (!pendingOrder) return;
    setSimBusy(true);
    try {
      const res = await checkoutApi.pay(pendingOrder.order_number, outcome, threeDsAction);
      setPendingOrder(res.order);

      if (res.payment_result.status === 'requires_action') {
        setThreeDsPending(true);
        toast.push('3D Secure verification step triggered.', 'info');
        return;
      }

      if (res.payment_result.status === 'succeeded') {
        toast.push('Payment approved! Digital keys delivered to your Key Vault.');
      } else {
        toast.push(res.payment_result.failure_reason || 'Payment failed; reserved keys released.', 'error');
      }
      navigate(`/orders/${res.order.order_number}`);
    } catch (err: unknown) {
      toast.push(err instanceof Error ? err.message : 'Simulation error.', 'error');
    } finally {
      setSimBusy(false);
    }
  };

  if (authLoading) return <div className="container" style={{ paddingTop: 40 }}><div className="skeleton" style={{ height: 320 }} /></div>;

  if (!pendingOrder && cart.items.length === 0) {
    return (
      <div className="container" style={{ paddingTop: 48 }}>
        <div className="empty-state">
          <h2>Nothing to check out yet</h2>
          <Link to="/catalog" className="btn btn-primary">Explore Games</Link>
        </div>
      </div>
    );
  }

  return (
    <div className="container">
      <div className="page-header">
        <h1>Secure Checkout</h1>
        <p style={{ margin: 0, color: 'var(--text-muted)' }}>
          All totals are computed server-side. Keys are atomically reserved for 15 minutes during simulated payment.
        </p>
      </div>

      {error && <div className="alert alert-error" style={{ marginBottom: 16 }}>{error}</div>}

      <div className="two-col-layout" style={{ paddingTop: 0 }}>
        <div style={{ display: 'grid', gap: 18 }}>
          <section className="panel">
            <h3 style={{ margin: '0 0 12px', fontSize: 17, fontWeight: 800 }}>1. Delivery Email</h3>
            <input
              className="input"
              type="email"
              value={billingEmail}
              onChange={(e) => setBillingEmail(e.target.value)}
              placeholder="you@example.com"
            />
          </section>

          <section className="panel">
            <h3 style={{ margin: '0 0 12px', fontSize: 17, fontWeight: 800 }}>2. Select Payment Method (Simulated)</h3>
            <div style={{ display: 'grid', gap: 10 }}>
              {methods.map((pm) => (
                <label
                  key={pm.code}
                  className={`payment-option${selectedMethod === pm.code ? ' selected' : ''}`}
                >
                  <input
                    type="radio"
                    name="payment_method"
                    checked={selectedMethod === pm.code}
                    onChange={() => setSelectedMethod(pm.code)}
                  />
                  {pm.code === 'wallet' ? <Wallet size={20} color="#fad318" /> : <CreditCard size={20} color="#38bdf8" />}
                  <div style={{ flex: 1 }}>
                    <div style={{ fontWeight: 800 }}>{pm.name}</div>
                    <div style={{ fontSize: 12, color: 'var(--text-muted)' }}>{pm.description}</div>
                  </div>
                  <span style={{ fontSize: 12, color: pm.fee_percent === 0 && pm.fee_fixed_cents === 0 ? 'var(--accent-emerald)' : 'var(--text-secondary)', fontWeight: 700 }}>
                    {pm.fee_percent === 0 && pm.fee_fixed_cents === 0 ? 'No fee' : `${pm.fee_percent}% + ${format(pm.fee_fixed_cents)}`}
                  </span>
                </label>
              ))}
            </div>
          </section>

          <section className="panel">
            <h3 style={{ margin: '0 0 12px', fontSize: 17, fontWeight: 800 }}>3. Promo Code</h3>
            <div style={{ display: 'flex', gap: 8 }}>
              <input
                className="input"
                placeholder="SAVE10, WELCOME5, ENEB20"
                value={couponCode}
                onChange={(e) => setCouponCode(e.target.value)}
              />
              <button
                type="button"
                className="btn btn-secondary"
                onClick={() => setAppliedCoupon(couponCode.trim())}
              >
                Apply
              </button>
            </div>
          </section>
        </div>

        <aside className="panel">
          <h3 style={{ margin: '0 0 14px', fontSize: 18, fontWeight: 900 }}>Order Summary</h3>
          <div style={{ display: 'grid', gap: 10, marginBottom: 14 }}>
            {(preview?.items ?? cart.items).map((it) => (
              <div key={it.id} style={{ display: 'flex', justifyContent: 'space-between', fontSize: 13 }}>
                <span style={{ color: 'var(--text-secondary)' }}>
                  {it.quantity}× {it.product.title}
                </span>
                <strong>{format(it.line_total_cents)}</strong>
              </div>
            ))}
          </div>

          <div className="summary-row">
            <span>Subtotal</span>
            <strong>{format(preview?.subtotal_cents ?? cart.subtotal_cents)}</strong>
          </div>
          {(preview?.discount_cents ?? 0) > 0 && (
            <div className="summary-row" style={{ color: 'var(--accent-emerald)' }}>
              <span>Discount ({preview?.coupon?.code})</span>
              <strong>-{format(preview?.discount_cents ?? 0)}</strong>
            </div>
          )}
          <div className="summary-row">
            <span>Service fee</span>
            <strong>{format(preview?.service_fee_cents ?? 0)}</strong>
          </div>
          <div className="summary-row summary-total">
            <span>Total</span>
            <span style={{ color: 'var(--accent-yellow)' }}>{format(preview?.total_cents ?? cart.subtotal_cents)}</span>
          </div>

          <button
            type="button"
            className="btn btn-primary btn-lg btn-block"
            style={{ marginTop: 16 }}
            disabled={busy || Boolean(preview?.has_issues)}
            onClick={handlePlaceOrder}
          >
            <ShieldCheck size={18} /> {busy ? 'Reserving keys...' : 'Place Order & Simulate Payment'}
          </button>
        </aside>
      </div>

      {/* Simulated Payment Gateway Modal */}
      {pendingOrder && (
        <div className="overlay-backdrop">
          <div className="modal-card">
            <span className="badge badge-platform" style={{ marginBottom: 10 }}>Simulated Payment Gateway</span>
            <h2 style={{ margin: '0 0 6px', fontSize: 22, fontWeight: 900 }}>
              Order {pendingOrder.order_number}
            </h2>
            <p style={{ margin: '0 0 18px', color: 'var(--text-secondary)', fontSize: 14 }}>
              Your digital keys are reserved for 15 minutes. Amount due:{' '}
              <strong style={{ color: 'var(--accent-yellow)' }}>{format(pendingOrder.total_cents)}</strong>.
              Choose a simulated gateway response below:
            </p>

            {!threeDsPending ? (
              <div style={{ display: 'grid', gap: 10 }}>
                <button type="button" className="btn btn-emerald btn-lg btn-block" disabled={simBusy} onClick={() => runSimulation('approve')}>
                  Approve Payment (Fulfill & Deliver Keys)
                </button>
                <button type="button" className="btn btn-primary btn-block" disabled={simBusy} onClick={() => runSimulation('3ds_required')}>
                  Trigger 3D Secure Verification Step
                </button>
                <button type="button" className="btn btn-danger btn-block" disabled={simBusy} onClick={() => runSimulation('decline')}>
                  Decline (Insufficient Funds — Releases Keys)
                </button>
                <button type="button" className="btn btn-secondary btn-block" disabled={simBusy} onClick={() => runSimulation('timeout')}>
                  Simulate Gateway Timeout (Releases Keys)
                </button>
              </div>
            ) : (
              <div className="alert alert-warn" style={{ display: 'grid', gap: 12 }}>
                <strong>3D Secure Verification Challenge</strong>
                <p style={{ margin: 0, fontSize: 13 }}>
                  Confirm the mock OTP verification to finalize your order, or fail the challenge to test rollback.
                </p>
                <div style={{ display: 'flex', gap: 10 }}>
                  <button type="button" className="btn btn-emerald" disabled={simBusy} onClick={() => runSimulation('3ds_required', 'complete')}>
                    Approve 3DS
                  </button>
                  <button type="button" className="btn btn-danger" disabled={simBusy} onClick={() => runSimulation('3ds_required', 'fail')}>
                    Fail 3DS
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
}
