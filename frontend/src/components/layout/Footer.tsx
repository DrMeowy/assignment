import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { homeApi } from '../../api';
import type { FooterData } from '../../types/domain';

export function Footer() {
  const [footer, setFooter] = useState<FooterData | null>(null);

  useEffect(() => {
    homeApi
      .getFooter()
      .then(setFooter)
      .catch(() => {});
  }, []);

  return (
    <footer className="site-footer">
      <div className="container">
        <div className="footer-grid">
          <div>
            <Link to="/" className="brand-logo" style={{ marginBottom: 10 }}>
              <span className="brand-mark">E</span>
              <span>ENEB</span>
            </Link>
            <p style={{ color: 'var(--text-muted)', fontSize: 13, maxWidth: 280, margin: '8px 0 0' }}>
              Compare verified digital sellers, discover instant game keys, and unlock keys safely in your encrypted vault.
            </p>
          </div>

          {(footer?.columns ?? []).map((col) => (
            <div key={col.title} className="footer-col">
              <h4>{col.title}</h4>
              <ul>
                {col.links.map((lk) => (
                  <li key={lk.label}>
                    <Link to={lk.url}>{lk.label}</Link>
                  </li>
                ))}
              </ul>
            </div>
          ))}
        </div>

        <div className="footer-bottom">
          <span>{footer?.copyright ?? ''}</span>
          <div className="payment-pills">
            {(footer?.payment_badges ?? []).map((badge) => (
              <span key={badge} className="payment-pill">
                {badge}
              </span>
            ))}
          </div>
        </div>
      </div>
    </footer>
  );
}
