import type { Cart } from '~/types/shop';

export function useCart() {
  const { request, cartSession } = useShopApi();
  const cart = useState<Cart | null>('shop_cart', () => null);
  const isCartOpen = useState<boolean>('shop_cart_open', () => false);

  async function fetchCart() {
    const data = await request<Cart>('/api/v1/cart');
    cart.value = data;
    if (data.session_token) {
      cartSession.value = data.session_token;
    }
    return data;
  }

  async function addItem(productId: string, variantId: string, quantity = 1) {
    const data = await request<Cart>('/api/v1/cart/items', {
      method: 'POST',
      body: { product_id: productId, variant_id: variantId, quantity },
    });
    cart.value = data;
    if (data.session_token) cartSession.value = data.session_token;
    isCartOpen.value = true;
    return data;
  }

  async function updateQuantity(itemId: string, quantity: number) {
    cart.value = await request<Cart>(`/api/v1/cart/items/${itemId}`, {
      method: 'PATCH',
      body: { quantity },
    });
  }

  async function removeItem(itemId: string) {
    cart.value = await request<Cart>(`/api/v1/cart/items/${itemId}`, {
      method: 'DELETE',
    });
  }

  return { cart, isCartOpen, fetchCart, addItem, updateQuantity, removeItem };
}
