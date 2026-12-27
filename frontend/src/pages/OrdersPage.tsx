import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { KeyRound } from 'lucide-react';
import { ordersApi } from '../api';
import { useAuth } from '../context/AuthContext';
import { useCurrency } from '../context/CurrencyContext';
import { formatDateTime, statusLabel } from '../utils/format';

export function OrdersPage() {
  const navigate = useNavigate();
  const { user, loading: authLoading } = useAuth();
  const { format } = useCurrency();
  const [orders, setOrders] = useState<Awaited<ReturnType<typeof ordersApi.list>>['items']>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    if (!authLoading && !user) {
      navigate('/auth?next=/orders');
      return;
    }
    if (!user) return;
    ordersApi
      .list(1)
      .then((res) => setOrders(res.items))
      .catch(() => {})
      .finally(() => setLoading(false));
  }, [authLoading, user, navigate]);

  if (loading || authLoading) {
    return <div className="container" style={{ paddingTop: 28 }}><div className="skeleton" style={{ height: 220 }} /></div>;
  }

  return (
    <div className="container">
      <div className="page-header">
        <h1>My Orders & Key Vault</h1>
        <p style={{ margin: 0, color: 'var(--text-muted)' }}>
          Open any fulfilled order to decrypt and reveal your digital keys.
        </p>
      </div>

      {orders.length === 0 ? (
        <div className="empty-state">
          <h3>No orders yet</h3>
          <p style={{ color: 'var(--text-muted)' }}>Once you complete checkout, your digital keys appear here.</p>
          <Link to="/catalog" className="btn btn-primary">Shop Games</Link>
        </div>
      ) : (
        <div style={{ display: 'grid', gap: 12 }}>
          {orders.map((ord) => (
            <Link
              key={ord.order_number}
              to={`/orders/${ord.order_number}`}
              className="panel"
              style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', gap: 14 }}
            >
              <div>
                <div style={{ fontWeight: 900, fontSize: 16, fontFamily: 'var(--font-mono)' }}>{ord.order_number}</div>
                <div style={{ fontSize: 12, color: 'var(--text-muted)', marginTop: 3 }}>
                  {formatDateTime(ord.created_at)} • {ord.payment_method_name} • {ord.item_count} item(s)
                </div>
              </div>
              <div style={{ display: 'flex', alignItems: 'center', gap: 14 }}>
                <span className={`badge badge-status-${ord.status}`}>{statusLabel(ord.status)}</span>
                {ord.key_count > 0 && (
                  <span style={{ fontSize: 12, color: 'var(--accent-emerald)', fontWeight: 700, display: 'inline-flex', alignItems: 'center', gap: 4 }}>
                    <KeyRound size={14} /> {ord.key_count} key(s)
                  </span>
                )}
                <strong style={{ fontSize: 18, color: 'var(--accent-yellow)' }}>{format(ord.total_cents)}</strong>
              </div>
            </Link>
          ))}
        </div>
      )}
    </div>
  );
}
