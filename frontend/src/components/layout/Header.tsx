import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import {
  ChevronRight,
  Heart,
  KeyRound,
  LayoutGrid,
  LogOut,
  Menu,
  ShoppingCart,
  Tag,
  User as UserIcon,
  X,
  Zap,
} from 'lucide-react';
import { homeApi } from '../../api';
import { useAuth } from '../../context/AuthContext';
import { useCart } from '../../context/CartContext';
import { useCurrency } from '../../context/CurrencyContext';
import { useToast } from '../../context/ToastContext';
import type { NavData } from '../../types/domain';
import { CartPopover } from './CartPopover';
import { SearchBar } from './SearchBar';

export function Header() {
  const navigate = useNavigate();
  const { user, wishlistIds, logout } = useAuth();
  const { cart, drawerOpen, setDrawerOpen } = useCart();
  const { currencies, currency, setCurrencyCode } = useCurrency();
  const toast = useToast();

  const [navData, setNavData] = useState<NavData | null>(null);
  const [catDrawerOpen, setCatDrawerOpen] = useState(false);
  const cartAnchorRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    homeApi
      .getNavigation()
      .then(setNavData)
      .catch(() => {});
  }, []);

  // Lock background scroll and allow Escape key to close the Categories drawer
  useEffect(() => {
    if (!catDrawerOpen) return;
    const prevOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setCatDrawerOpen(false);
    };
    window.addEventListener('keydown', onKeyDown);
    return () => {
      document.body.style.overflow = prevOverflow;
      window.removeEventListener('keydown', onKeyDown);
    };
  }, [catDrawerOpen]);

  const handleCartClick = () => {
    if (window.innerWidth <= 860) {
      setDrawerOpen(false);
      navigate('/cart');
    } else {
      setDrawerOpen(!drawerOpen);
    }
  };

  const handleLogout = async () => {
    await logout();
    toast.push('Signed out successfully.', 'info');
    navigate('/');
  };

  return (
    <>
      {navData?.brand?.announcement && (
        <div className="announcement-bar">
          <div className="container announcement-inner">
            <span>{navData.brand.announcement}</span>
            {navData.brand.announcement_cta_label && (
              <Link to={navData.brand.announcement_cta_url || '/catalog'} className="announcement-cta">
                {navData.brand.announcement_cta_label}
              </Link>
            )}
          </div>
        </div>
      )}

      <header className="site-header">
        <div className="container header-top">
          <Link to="/" className="brand-logo" aria-label="ENEB Home">
            <span className="brand-mark">E</span>
            <span className="brand-wordmark">{navData?.brand?.name ?? 'eneba'}</span>
          </Link>

          <SearchBar />

          <div className="header-actions">
            <select
              className="currency-select"
              value={currency.code}
              onChange={(e) => setCurrencyCode(e.target.value)}
              aria-label="Currency selector"
            >
              {currencies.map((c) => (
                <option key={c.code} value={c.code}>
                  {c.code} ({c.symbol})
                </option>
              ))}
            </select>

            <Link to="/wishlist" className="icon-btn" title="Wishlist" aria-label="Wishlist">
              <Heart size={20} strokeWidth={1.5} />
              {wishlistIds.length > 0 && <span className="count-badge">{wishlistIds.length}</span>}
            </Link>

            <div className="cart-anchor" ref={cartAnchorRef}>
              <button
                type="button"
                className="icon-btn"
                onClick={handleCartClick}
                title="Open cart"
                aria-label="Open cart"
                aria-expanded={drawerOpen}
              >
                <ShoppingCart size={20} strokeWidth={1.5} />
                {cart.item_count > 0 && <span className="count-badge">{cart.item_count}</span>}
              </button>
              <CartPopover anchorRef={cartAnchorRef} />
            </div>

            {user ? (
              <div className="header-user-group">
                <Link to="/orders" className="icon-btn icon-btn-labeled" title="My Orders & Keys">
                  <KeyRound size={17} strokeWidth={1.5} />
                  <span>Orders</span>
                </Link>
                <button
                  type="button"
                  className="icon-btn"
                  onClick={handleLogout}
                  title="Sign out"
                  aria-label="Sign out"
                >
                  <LogOut size={17} strokeWidth={1.5} />
                </button>
              </div>
            ) : (
              <Link to="/auth" className="header-auth-link">
                <UserIcon size={19} strokeWidth={1.5} />
                <span>Log in</span>
              </Link>
            )}
          </div>
        </div>

        <nav className="header-nav" aria-label="Main navigation">
          <div className="container header-nav-inner">
            <button
              type="button"
              className="nav-categories-btn"
              onClick={() => setCatDrawerOpen(true)}
              aria-expanded={catDrawerOpen}
              aria-controls="categories-drawer"
            >
              <Menu size={22} strokeWidth={1.6} />
              <span>Categories</span>
            </button>

            {(navData?.navigation?.primary ?? []).map((item) => (
              <Link
                key={item.url}
                to={item.url}
                className={`nav-link${item.highlight ? ' highlight' : ''}`}
              >
                {item.label}
              </Link>
            ))}
          </div>
        </nav>
      </header>

      {/* Left slide-out Categories drawer (always mounted for smooth open/close transition) */}
      <div
        className={`cat-drawer-backdrop${catDrawerOpen ? ' open' : ''}`}
        onClick={() => setCatDrawerOpen(false)}
        aria-hidden={!catDrawerOpen}
      >
        <aside
          id="categories-drawer"
          className={`cat-drawer-panel${catDrawerOpen ? ' open' : ''}`}
          role="dialog"
          aria-modal="true"
          aria-label="Categories navigation"
          onClick={(e) => e.stopPropagation()}
        >
          <div className="cat-drawer-header">
            <div className="cat-drawer-brand">
              <span className="brand-mark brand-mark-sm">E</span>
              <span>Categories</span>
            </div>
            <button
              type="button"
              className="cat-drawer-close"
              onClick={() => setCatDrawerOpen(false)}
              aria-label="Close categories menu"
            >
              <X size={20} strokeWidth={2.3} />
            </button>
          </div>

          <div className="cat-drawer-scroll">
            <div className="cat-drawer-section cat-drawer-quick">
              <Link to="/catalog" className="cat-drawer-row featured" onClick={() => setCatDrawerOpen(false)}>
                <LayoutGrid size={17} />
                <span>Browse All Products</span>
                <ChevronRight size={15} className="cat-row-chevron" />
              </Link>
              <Link
                to="/catalog?discount_min=30&sort=discount_desc"
                className="cat-drawer-row featured"
                onClick={() => setCatDrawerOpen(false)}
              >
                <Zap size={17} color="#fad318" />
                <span>Hot Deals (30%+ Off)</span>
                <ChevronRight size={15} className="cat-row-chevron" />
              </Link>
              <Link
                to="/catalog?price_max=10&sort=popular"
                className="cat-drawer-row featured"
                onClick={() => setCatDrawerOpen(false)}
              >
                <Tag size={17} color="#23c299" />
                <span>Cheap Games Under €10</span>
                <ChevronRight size={15} className="cat-row-chevron" />
              </Link>
            </div>

            {(navData?.navigation?.mega_menu ?? []).map((group) => (
              <div key={group.title} className="cat-drawer-section">
                <h4 className="cat-drawer-heading">{group.title}</h4>
                <ul className="cat-drawer-list">
                  {group.links.map((lk) => (
                    <li key={lk.url}>
                      <Link
                        to={lk.url}
                        className="cat-drawer-row"
                        onClick={() => setCatDrawerOpen(false)}
                      >
                        <span>{lk.label}</span>
                        <ChevronRight size={15} className="cat-row-chevron" />
                      </Link>
                    </li>
                  ))}
                </ul>
              </div>
            ))}
          </div>

          <div className="cat-drawer-footer">
            {user ? (
              <>
                <Link to="/orders" className="cat-drawer-footer-link" onClick={() => setCatDrawerOpen(false)}>
                  <KeyRound size={15} /> My Keys & Orders
                </Link>
                <Link to="/wishlist" className="cat-drawer-footer-link" onClick={() => setCatDrawerOpen(false)}>
                  <Heart size={15} /> Wishlist ({wishlistIds.length})
                </Link>
              </>
            ) : (
              <Link
                to="/auth"
                className="btn btn-primary btn-block"
                onClick={() => setCatDrawerOpen(false)}
              >
                <UserIcon size={16} /> Sign in / Register
              </Link>
            )}
          </div>
        </aside>
      </div>
    </>
  );
}
