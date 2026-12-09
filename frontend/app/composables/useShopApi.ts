export function formatMoney(cents: number, currency = 'USD'): string {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: currency.toUpperCase(),
  }).format((cents || 0) / 100);
}

export function useShopApi() {
  const config = useRuntimeConfig();
  const accessToken = useCookie<string | null>('shop_access_token', { default: () => null });
  const cartSession = useCookie<string | null>('shop_cart_session', { default: () => null });

  async function request<T>(
    path: string,
    options: {
      method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
      body?: Record<string, unknown>;
      query?: Record<string, unknown>;
      headers?: Record<string, string>;
    } = {},
  ): Promise<T> {
    const headers: Record<string, string> = {
      Accept: 'application/json',
      ...(options.headers || {}),
    };
    if (accessToken.value) {
      headers.Authorization = `Bearer ${accessToken.value}`;
    }
    if (cartSession.value) {
      headers['X-Cart-Session'] = cartSession.value;
    }

    const baseUrl = import.meta.server && config.apiInternalUrl
      ? String(config.apiInternalUrl)
      : String(config.public.apiBaseUrl);

    return await $fetch<T>(`${baseUrl}${path}`, {
      method: options.method || 'GET',
      body: options.body,
      query: options.query,
      headers,
    });
  }

  return { request, accessToken, cartSession };
}
