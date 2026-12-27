import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { CheckCircle2, ShoppingCart, Star } from 'lucide-react';
import { metaApi } from '../api';
import { useCart } from '../context/CartContext';
import { useCurrency } from '../context/CurrencyContext';
import { useToast } from '../context/ToastContext';
import { formatDate } from '../utils/format';
import { localCoverFallback, onImageErrorFallback } from '../utils/media';

export function SellerPage() {
  const { slug = '' } = useParams();
  const { addToCart } = useCart();
  const { format } = useCurrency();
  const toast = useToast();

  const [data, setData] = useState<Awaited<ReturnType<typeof metaApi.getSeller>> | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    setLoading(true);
    metaApi
      .getSeller(slug)
      .then(setData)
      .catch(() => setData(null))
      .finally(() => setLoading(false));
  }, [slug]);

  if (loading) return <div className="container" style={{ paddingTop: 28 }}><div className="skeleton" style={{ height: 220 }} /></div>;
  if (!data) return <div className="container" style={{ paddingTop: 40 }}><div className="empty-state"><h2>Seller not found</h2></div></div>;

  return (
    <div className="container">
      <div className="panel" style={{ marginTop: 24, display: 'flex', justifyContent: 'space-between', flexWrap: 'wrap', gap: 18 }}>
        <div>
          <h1 style={{ margin: '0 0 6px', display: 'flex', alignItems: 'center', gap: 8 }}>
            {data.seller.name}
            {data.seller.is_verified && <CheckCircle2 size={22} color="#23c299" />}
          </h1>
          <p style={{ margin: 0, color: 'var(--text-secondary)', maxWidth: 620 }}>{data.seller.description}</p>
        </div>
        <div style={{ display: 'flex', gap: 24, alignItems: 'center' }}>
          <div>
            <div style={{ fontSize: 11, color: 'var(--text-muted)', textTransform: 'uppercase', fontWeight: 700 }}>Rating</div>
            <div style={{ fontSize: 24, fontWeight: 900, color: 'var(--accent-yellow)', display: 'flex', alignItems: 'center', gap: 6 }}>
              <Star size={20} fill="#fad318" /> {data.seller.avg_rating.toFixed(2)}
            </div>
          </div>
          <div>
            <div style={{ fontSize: 11, color: 'var(--text-muted)', textTransform: 'uppercase', fontWeight: 700 }}>Total Sales</div>
            <div style={{ fontSize: 24, fontWeight: 900 }}>{data.seller.total_sales?.toLocaleString()}</div>
          </div>
          <div>
            <div style={{ fontSize: 11, color: 'var(--text-muted)', textTransform: 'uppercase', fontWeight: 700 }}>Member Since</div>
            <div style={{ fontSize: 15, fontWeight: 700 }}>{formatDate(data.seller.joined_at)}</div>
          </div>
        </div>
      </div>

      <h2 className="block-title" style={{ margin: '32px 0 14px' }}>Active Offers ({data.offers.length})</h2>
      <div className="offers-list">
        {data.offers.map((offer) => (
          <div key={offer.id} className="offer-row">
            <Link to={`/product/${offer.product.slug}`} style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
              <img
                src={offer.product.cover_image_url}
                alt={offer.product.title}
                style={{ width: 46, height: 62, objectFit: 'cover', borderRadius: 5 }}
                onError={onImageErrorFallback(localCoverFallback(offer.product.slug))}
              />
              <strong>{offer.product.title}</strong>
            </Link>
            <div style={{ display: 'flex', gap: 6 }}>
              <span className="badge badge-platform">{offer.platform.name}</span>
              <span className="badge badge-region">{offer.region.code}</span>
            </div>
            <div style={{ fontSize: 12, color: 'var(--accent-emerald)', fontWeight: 700 }}>{offer.stock_count} in stock</div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
              <span className="offer-price">{format(offer.price_cents)}</span>
              <button
                type="button"
                className="btn btn-primary btn-sm"
                disabled={offer.stock_count <= 0}
                onClick={() => addToCart(offer.id, 1, true).then(() => toast.push('Added to cart.')).catch((err) => toast.push(err.message, 'error'))}
              >
                <ShoppingCart size={14} /> Add
              </button>
            </div>
          </div>
        ))}
      </div>

      {data.reviews.length > 0 && (
        <section style={{ marginTop: 36 }}>
          <h2 className="block-title" style={{ marginBottom: 14 }}>Buyer Reviews</h2>
          <div style={{ display: 'grid', gap: 12 }}>
            {data.reviews.map((rev) => (
              <div key={rev.id} className="panel">
                <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 6 }}>
                  <strong>{rev.buyer_name} • <span style={{ color: 'var(--text-muted)', fontWeight: 600 }}>{rev.product_title}</span></strong>
                  <span style={{ color: '#fad318', fontWeight: 800 }}>★ {rev.rating}/5</span>
                </div>
                <p style={{ margin: 0, color: 'var(--text-secondary)', fontSize: 14 }}>{rev.comment}</p>
              </div>
            ))}
          </div>
        </section>
      )}
    </div>
  );
}
