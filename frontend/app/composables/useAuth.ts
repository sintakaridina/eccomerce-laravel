import type { User } from '~/types/shop';

export function useAuth() {
  const { request, accessToken, cartSession } = useShopApi();
  const refreshToken = useCookie<string | null>('shop_refresh_token', { default: () => null });
  const user = useState<User | null>('auth_user', () => null);

  async function fetchMe() {
    if (!accessToken.value) return null;
    try {
      user.value = await request<User>('/api/v1/me');
      return user.value;
    } catch {
      user.value = null;
      return null;
    }
  }

  async function mergeGuestCartIfPresent() {
    if (!cartSession.value) return;
    try {
      await request('/api/v1/cart/merge', {
        method: 'POST',
        body: { session_token: cartSession.value },
      });
      cartSession.value = null;
    } catch {
      // Ignore if guest cart is empty
    }
  }

  async function login(email: string, password: string) {
    const res = await request<{
      access_token: string;
      refresh_token: string;
      user: User;
    }>('/api/v1/auth/login', {
      method: 'POST',
      body: { email, password },
    });
    accessToken.value = res.access_token;
    refreshToken.value = res.refresh_token;
    user.value = res.user;
    await mergeGuestCartIfPresent();
    return res.user;
  }

  async function register(email: string, password: string, fullName: string) {
    const res = await request<{
      access_token: string;
      refresh_token: string;
      user: User;
    }>('/api/v1/auth/register', {
      method: 'POST',
      body: { email, password, full_name: fullName },
    });
    accessToken.value = res.access_token;
    refreshToken.value = res.refresh_token;
    user.value = res.user;
    await mergeGuestCartIfPresent();
    return res.user;
  }

  async function logout() {
    if (refreshToken.value) {
      try {
        await request('/api/v1/auth/logout', {
          method: 'POST',
          body: { refresh_token: refreshToken.value },
        });
      } catch {
        // Best-effort revoke
      }
    }
    accessToken.value = null;
    refreshToken.value = null;
    user.value = null;
  }

  return { user, fetchMe, login, register, logout };
}
