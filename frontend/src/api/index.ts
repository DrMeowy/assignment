import { apiRequest } from './client';
import type {
  Cart,
  CatalogFacets,
  Currency,
  FooterData,
  HomeBlockDescriptor,
  HomeBlockResponse,
  NavData,
  Order,
  PaymentMethod,
  ProductCard,
  ProductDetail,
  ProductOffer,
  SellerSummary,
  SiteBrand,
  User,
} from '../types/domain';

export const homeApi = {
  getLayout: () => apiRequest<{ brand: SiteBrand; blocks: HomeBlockDescriptor[] }>('/api/home/layout'),
  getNavigation: () => apiRequest<NavData>('/api/home/navigation'),
  getFooter: () => apiRequest<FooterData>('/api/home/footer'),
  getBlock: (endpointPath: string) => apiRequest<HomeBlockResponse>(endpointPath),
};

export const metaApi = {
  getFilters: () => apiRequest<CatalogFacets>('/api/meta/filters'),
  getCurrencies: () => apiRequest<{ currencies: Currency[] }>('/api/meta/currencies'),
  getPaymentMethods: () => apiRequest<{ payment_methods: PaymentMethod[] }>('/api/meta/payment-methods'),
  getSeller: (slug: string) =>
    apiRequest<{
      seller: SellerSummary & { description: string; joined_at: string };
      reviews: { id: number; rating: number; comment: string; created_at: string; buyer_name: string; product_title: string; platform_name: string }[];
      offers: {
        id: number;
        price_cents: number;
        original_price_cents: number;
        discount_percent: number;
        delivery_type: string;
        stock_count: number;
        product: { slug: string; title: string; cover_image_url: string };
        platform: { slug: string; name: string; color_hex: string };
        region: { code: string; name: string };
      }[];
    }>(`/api/sellers/${encodeURIComponent(slug)}`),
};

export const catalogApi = {
  list: (queryString: string) =>
    apiRequest<{
      items: ProductCard[];
      pagination: { page: number; per_page: number; total: number; total_pages: number };
      facets: CatalogFacets;
    }>(`/api/catalog${queryString ? `?${queryString}` : ''}`),
  getProduct: (slug: string) => apiRequest<ProductDetail>(`/api/products/${encodeURIComponent(slug)}`),
  getProductOffers: (slug: string, qs = '') =>
    apiRequest<{ product_slug: string; offers: ProductOffer[] }>(
      `/api/products/${encodeURIComponent(slug)}/offers${qs ? `?${qs}` : ''}`
    ),
};

export const searchApi = {
  search: (q: string, limit = 24) =>
    apiRequest<{ query: string; did_you_mean: string | null; total: number; items: ProductCard[] }>(
      `/api/search?q=${encodeURIComponent(q)}&limit=${limit}`
    ),
  suggest: (q: string) =>
    apiRequest<{
      query: string;
      did_you_mean: string | null;
      products: ProductCard[];
      platforms: { slug: string; name: string; color_hex: string }[];
      genres: { slug: string; name: string }[];
      trending: string[];
    }>(`/api/search/suggest?q=${encodeURIComponent(q)}`),
  trending: () => apiRequest<{ queries: string[] }>('/api/search/trending'),
};

export const authApi = {
  me: () => apiRequest<{ user: User; wishlist_count: number } | null>('/api/auth/me'),
  login: (email: string, password: string) =>
    apiRequest<{ user: User; wishlist_count: number }>('/api/auth/login', {
      method: 'POST',
      json: { email, password },
    }),
  register: (display_name: string, email: string, password: string) =>
    apiRequest<{ user: User; wishlist_count: number }>('/api/auth/register', {
      method: 'POST',
      json: { display_name, email, password },
    }),
  logout: () => apiRequest<{ logged_out: boolean }>('/api/auth/logout', { method: 'POST' }),
};

export const wishlistApi = {
  list: () => apiRequest<{ items: ProductCard[]; product_ids: number[] }>('/api/wishlist'),
  add: (productId: number) =>
    apiRequest<{ product_ids: number[]; wishlist_count: number }>(`/api/wishlist/${productId}`, { method: 'POST' }),
  remove: (productId: number) =>
    apiRequest<{ product_ids: number[]; wishlist_count: number }>(`/api/wishlist/${productId}`, { method: 'DELETE' }),
};

export const cartApi = {
  get: () => apiRequest<Cart>('/api/cart'),
  addItem: (offer_id: number, quantity = 1) =>
    apiRequest<Cart>('/api/cart/items', { method: 'POST', json: { offer_id, quantity } }),
  updateItem: (itemId: number, quantity: number) =>
    apiRequest<Cart>(`/api/cart/items/${itemId}`, { method: 'PATCH', json: { quantity } }),
  removeItem: (itemId: number) => apiRequest<Cart>(`/api/cart/items/${itemId}`, { method: 'DELETE' }),
  clear: () => apiRequest<Cart>('/api/cart', { method: 'DELETE' }),
  validateCoupon: (code: string) =>
    apiRequest<{ coupon: { id: number; code: string; description: string; discount_type: string; discount_value: number }; discount_cents: number }>(
      '/api/cart/validate-coupon',
      { method: 'POST', json: { code } }
    ),
};

export const checkoutApi = {
  preview: (payment_method: string, coupon_code?: string) =>
    apiRequest<{
      currency_code: string;
      items: Cart['items'];
      has_issues: boolean;
      warnings: string[];
      payment_method: { code: string; name: string; fee_percent: number; fee_fixed_cents: number };
      coupon: { id: number; code: string; description: string } | null;
      subtotal_cents: number;
      discount_cents: number;
      service_fee_cents: number;
      total_cents: number;
    }>('/api/checkout/preview', { method: 'POST', json: { payment_method, coupon_code: coupon_code || undefined } }),
  createOrder: (payload: { payment_method: string; coupon_code?: string; billing_email?: string; idempotency_key: string }) =>
    apiRequest<Order>('/api/checkout/orders', {
      method: 'POST',
      headers: { 'Idempotency-Key': payload.idempotency_key },
      json: payload,
    }),
  pay: (orderNumber: string, simulation_outcome: 'approve' | 'decline' | 'timeout' | '3ds_required', three_ds_action?: 'complete' | 'fail') =>
    apiRequest<{ order: Order; payment_result: { status: string; message: string; failure_reason: string | null; provider_reference: string } }>(
      `/api/checkout/orders/${encodeURIComponent(orderNumber)}/pay`,
      { method: 'POST', json: { simulation_outcome, three_ds_action } }
    ),
  cancel: (orderNumber: string) =>
    apiRequest<Order>(`/api/checkout/orders/${encodeURIComponent(orderNumber)}/cancel`, { method: 'POST' }),
  restoreCart: (orderNumber: string) =>
    apiRequest<{ restored_count: number; cart: Cart }>(
      `/api/checkout/orders/${encodeURIComponent(orderNumber)}/restore-cart`,
      { method: 'POST' }
    ),
};

export const ordersApi = {
  list: (page = 1) =>
    apiRequest<{
      items: {
        id: number;
        order_number: string;
        status: Order['status'];
        currency_code: string;
        total_cents: number;
        payment_method_name: string;
        item_count: number;
        key_count: number;
        created_at: string;
        paid_at: string | null;
      }[];
      pagination: { page: number; per_page: number; total: number; total_pages: number };
    }>(`/api/orders?page=${page}`),
  get: (orderNumber: string) => apiRequest<Order>(`/api/orders/${encodeURIComponent(orderNumber)}`),
  revealKeys: (orderNumber: string, itemId: number) =>
    apiRequest<{ keys: { id: number; key: string; masked_key: string; sold_at: string | null }[] }>(
      `/api/orders/${encodeURIComponent(orderNumber)}/items/${itemId}/reveal`,
      { method: 'POST' }
    ),
  submitReview: (orderNumber: string, itemId: number, rating: number, comment: string) =>
    apiRequest(`/api/orders/${encodeURIComponent(orderNumber)}/items/${itemId}/review`, {
      method: 'POST',
      json: { rating, comment },
    }),
};
