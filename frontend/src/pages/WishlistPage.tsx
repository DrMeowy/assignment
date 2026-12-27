import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { wishlistApi } from '../api';
import { ProductCard } from '../components/catalog/ProductCard';
import { useAuth } from '../context/AuthContext';
import type { ProductCard as ProductCardType } from '../types/domain';

export function WishlistPage() {
  const navigate = useNavigate();
  const { user, loading: authLoading, wishlistIds } = useAuth();
  const [items, setItems] = useState<ProductCardType[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    if (!authLoading && !user) {
      navigate('/auth?next=/wishlist');
      return;
    }
    if (!user) return;
    setLoading(true);
    wishlistApi
      .list()
      .then((res) => setItems(res.items))
      .catch(() => {})
      .finally(() => setLoading(false));
  }, [authLoading, user, wishlistIds, navigate]);

  return (
    <div className="container">
      <div className="page-header">
        <h1>My Wishlist</h1>
        <p style={{ margin: 0, color: 'var(--text-muted)' }}>Track your favorite keys and grab them when prices drop.</p>
      </div>

      {loading ? (
        <div className="product-grid cols-4">
          {Array.from({ length: 4 }).map((_, i) => <div key={i} className="skeleton" style={{ aspectRatio: '3 / 4' }} />)}
        </div>
      ) : items.length === 0 ? (
        <div className="empty-state">
          <h3>Your wishlist is empty</h3>
          <p style={{ color: 'var(--text-muted)' }}>Tap the heart icon on any game to save it here.</p>
          <Link to="/catalog" className="btn btn-primary">Explore Catalog</Link>
        </div>
      ) : (
        <div className="product-grid cols-4">
          {items.map((p) => <ProductCard key={p.id} product={p} />)}
        </div>
      )}
    </div>
  );
}
