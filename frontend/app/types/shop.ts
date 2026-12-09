export interface User {
  id: string;
  email: string;
  full_name: string;
  phone?: string;
  role: 'customer' | 'admin';
  created_at: string;
}

export interface Address {
  id: string;
  label: string;
  recipient_name: string;
  phone?: string;
  line1: string;
  line2?: string;
  city: string;
  state?: string;
  postal_code: string;
  country_code: string;
  is_default_shipping: boolean;
  is_default_billing: boolean;
}

export interface Category {
  id: string;
  parent_id?: string | null;
  name: string;
  slug: string;
  description?: string;
  image_url?: string;
  children?: Category[];
}

export interface ProductVariant {
  id: string;
  sku: string;
  name: string;
  options: Record<string, string>;
  price_cents: number;
  compare_at_price_cents?: number | null;
  stock_available: number;
  is_active: boolean;
}

export interface ProductImage {
  id: string;
  url: string;
  alt_text: string;
  is_primary: boolean;
}

export interface ProductSummary {
  id: string;
  category_id: string;
  name: string;
  slug: string;
  brand: string;
  base_price_cents: number;
  currency: string;
  rating_avg: number;
  rating_count: number;
  primary_image?: string | null;
}

export interface ProductDetail extends ProductSummary {
  description: string;
  attributes: Record<string, unknown>;
  variants: ProductVariant[];
  images: ProductImage[];
}

export interface CartItem {
  id: string;
  product_id: string;
  variant_id: string;
  product_name: string;
  variant_name: string;
  sku: string;
  image_url?: string | null;
  quantity: number;
  unit_price_cents: number;
  line_total_cents: number;
}

export interface Cart {
  id: string;
  session_token?: string | null;
  currency: string;
  subtotal_cents: number;
  item_count: number;
  items: CartItem[];
}

export interface Order {
  id: string;
  order_number: string;
  status: string;
  currency: string;
  subtotal_cents: number;
  tax_cents: number;
  shipping_cents: number;
  total_cents: number;
  items: Array<{
    sku: string;
    product_name: string;
    variant_name: string;
    quantity: number;
    unit_price_cents: number;
    total_price_cents: number;
  }>;
  created_at: string;
}

export interface CheckoutResponse {
  order: Order;
  payment: {
    id: string;
    provider: 'stripe' | 'adyen';
    provider_payment_id: string;
    status: string;
    client_secret?: string;
    sandbox_url: string;
  };
}
