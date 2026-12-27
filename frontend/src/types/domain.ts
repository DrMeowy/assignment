export interface PlatformRef {
  slug: string;
  name: string;
  color_hex: string;
  count?: number;
}

export interface RegionRef {
  code: string;
  name: string;
  is_global?: boolean;
  flag_code?: string;
  count?: number;
}

export interface GenreRef {
  slug: string;
  name: string;
  count?: number;
}

export interface ProductTypeRef {
  slug: string;
  name: string;
  count?: number;
}

export interface SellerSummary {
  id?: number;
  slug: string;
  name: string;
  is_verified?: boolean;
  total_sales?: number;
  avg_rating: number;
  rating_count?: number;
  response_time_label?: string;
}

export interface ProductOffer {
  id: number;
  product_id: number;
  price_cents: number;
  original_price_cents: number;
  discount_percent: number;
  delivery_type: 'instant' | 'manual';
  activation_instructions: string;
  is_promoted: boolean;
  stock_count: number;
  in_stock: boolean;
  edition: { slug: string; name: string } | null;
  platform: PlatformRef;
  region: RegionRef;
  seller: SellerSummary;
}

export interface ProductCard {
  id: number;
  slug: string;
  title: string;
  subtitle: string;
  short_description: string;
  cover_image_url: string;
  hero_image_url: string;
  product_type: ProductTypeRef;
  release_date: string | null;
  metacritic_score: number | null;
  msrp_cents: number;
  lowest_price_cents: number | null;
  original_price_cents: number;
  discount_percent: number;
  offer_count: number;
  total_stock: number;
  in_stock: boolean;
  sales_count: number;
  popularity_score: number;
  platforms: PlatformRef[];
  genres: GenreRef[];
  best_offer: {
    id: number;
    price_cents: number;
    original_price_cents: number;
    delivery_type: 'instant' | 'manual';
    stock_count: number;
    platform: PlatformRef;
    region: RegionRef;
    seller: SellerSummary;
  } | null;
  search_score?: number;
  match_type?: string;
}

export interface ProductDetail extends ProductCard {
  description: string;
  age_rating: string | null;
  publisher: { slug: string; name: string } | null;
  developer: { slug: string; name: string } | null;
  media: { id: number; media_type: string; url: string; thumbnail_url: string | null; alt_text: string }[];
  editions: { id: number; slug: string; name: string }[];
  tags: { slug: string; name: string }[];
  system_requirements: Record<string, { os: string; processor: string; memory: string; graphics: string; storage: string }>;
  offers: ProductOffer[];
  related: ProductCard[];
}

export interface Currency {
  code: string;
  name: string;
  symbol: string;
  rate_from_eur: number;
  decimal_places: number;
  is_default: boolean;
}

export interface PaymentMethod {
  id: number;
  code: string;
  name: string;
  description: string;
  icon_key: string;
  fee_percent: number;
  fee_fixed_cents: number;
}

export interface User {
  id: number;
  email: string;
  display_name: string;
  role: string;
  avatar_url: string | null;
  created_at: string;
}

export interface CartItem {
  id: number;
  offer_id: number;
  quantity: number;
  unit_price_cents: number;
  unit_price_snapshot_cents: number;
  original_price_cents: number;
  line_total_cents: number;
  delivery_type: 'instant' | 'manual';
  stock_count: number;
  is_available: boolean;
  price_changed: boolean;
  stock_issue: boolean;
  product: {
    id: number;
    slug: string;
    title: string;
    cover_image_url: string;
    edition_name: string | null;
  };
  platform: PlatformRef;
  region: RegionRef;
  seller: SellerSummary;
}

export interface Cart {
  id: number | null;
  currency_code: string;
  items: CartItem[];
  item_count: number;
  subtotal_cents: number;
  has_issues: boolean;
  warnings: string[];
}

export interface HomeBlockDescriptor {
  block_key: string;
  block_type:
    | 'hero_carousel'
    | 'product_rail'
    | 'flash_deals'
    | 'promo_banner_row'
    | 'category_grid'
    | 'collection_strip'
    | 'trust_badges'
    | 'newsletter_banner';
  title: string;
  subtitle: string;
  endpoint_path: string;
  layout_config: Record<string, unknown>;
  cta_label: string | null;
  cta_url: string | null;
  sort_order: number;
}

export interface HomeBlockResponse extends HomeBlockDescriptor {
  items: unknown[];
  ends_at?: string;
}

export interface SiteBrand {
  name: string;
  tagline: string;
  announcement: string;
  announcement_cta_label: string;
  announcement_cta_url: string;
}

export interface NavData {
  brand: SiteBrand;
  navigation: {
    primary: { label: string; url: string; highlight: boolean }[];
    mega_menu: { title: string; links: { label: string; url: string }[] }[];
  };
}

export interface FooterData {
  columns: { title: string; links: { label: string; url: string }[] }[];
  payment_badges: string[];
  copyright: string;
}

export interface OrderKeyMasked {
  id: number;
  masked_key: string;
  status: string;
  sold_at: string | null;
  revealed_count: number;
}

export interface OrderItem {
  id: number;
  offer_id: number;
  product_id: number;
  product_title_snapshot: string;
  product_slug_snapshot: string;
  product_cover_snapshot: string;
  seller_name_snapshot: string;
  seller_slug_snapshot: string;
  platform_name_snapshot: string;
  region_name_snapshot: string;
  edition_name: string | null;
  unit_price_cents: number;
  quantity: number;
  line_total_cents: number;
  status: string;
  has_review: boolean;
  keys: OrderKeyMasked[];
}

export interface OrderEvent {
  id: number;
  event_type: string;
  message: string;
  created_at: string;
}

export interface Order {
  id: number;
  order_number: string;
  status: 'pending_payment' | 'processing' | 'fulfilled' | 'payment_failed' | 'cancelled' | 'refunded';
  currency_code: string;
  subtotal_cents: number;
  service_fee_cents: number;
  discount_cents: number;
  total_cents: number;
  coupon_code: string | null;
  payment_method_code: string;
  payment_method_name: string;
  billing_email: string;
  created_at: string;
  updated_at: string;
  paid_at: string | null;
  items: OrderItem[];
  payments: Record<string, unknown>[];
  events: OrderEvent[];
}

export interface CatalogFacets {
  platforms: PlatformRef[];
  genres: GenreRef[];
  regions: RegionRef[];
  product_types: ProductTypeRef[];
  price_bounds: { min_cents: number; max_cents: number };
  sort_options: { value: string; label: string }[];
}
