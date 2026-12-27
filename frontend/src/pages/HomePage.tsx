import { useEffect, useState } from 'react';
import { homeApi } from '../api';
import { BlockLoader } from '../components/home/BlockLoader';
import type { HomeBlockDescriptor } from '../types/domain';

export function HomePage() {
  const [blocks, setBlocks] = useState<HomeBlockDescriptor[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    homeApi
      .getLayout()
      .then((res) => setBlocks(res.blocks))
      .catch((err) => setError(err?.message || 'Unable to load homepage layout.'))
      .finally(() => setLoading(false));
  }, []);

  return (
    <div className="home-stack">
      {error && (
        <div className="container">
          <div className="alert alert-error">{error}</div>
        </div>
      )}

      {loading && (
        <>
          <div className="hero-wide-wrap">
            <div className="skeleton" style={{ height: 420, borderRadius: 0 }} />
          </div>
          <div className="container">
            <div className="product-grid">
              {Array.from({ length: 5 }).map((_, i) => (
                <div key={i} className="skeleton" style={{ height: 416 }} />
              ))}
            </div>
          </div>
        </>
      )}

      {!loading &&
        blocks.map((block) =>
          block.block_type === 'hero_carousel' ? (
            <div key={block.block_key} className="hero-wide-wrap">
              <BlockLoader descriptor={block} />
            </div>
          ) : (
            <div key={block.block_key} className="container">
              <BlockLoader descriptor={block} />
            </div>
          )
        )}
    </div>
  );
}
