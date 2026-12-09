<script setup lang="ts">
import type { Address, Order } from '~/types/shop';

const { user, login, register, fetchMe } = useAuth();
const { request } = useShopApi();

const mode = ref<'login' | 'register'>('login');
const email = ref('');
const password = ref('');
const fullName = ref('');
const errorMsg = ref('');

const orders = ref<Order[]>([]);
const addresses = ref<Address[]>([]);

async function loadAccountData() {
  if (!user.value) return;
  const [ordRes, addrRes] = await Promise.all([
    request<{ data: Order[] }>('/api/v1/orders'),
    request<{ data: Address[] }>('/api/v1/me/addresses'),
  ]);
  orders.value = ordRes.data;
  addresses.value = addrRes.data;
}

onMounted(async () => {
  await fetchMe();
  await loadAccountData();
});

async function submitAuth() {
  errorMsg.value = '';
  try {
    if (mode.value === 'login') {
      await login(email.value, password.value);
    } else {
      await register(email.value, password.value, fullName.value);
    }
    await loadAccountData();
  } catch (e: unknown) {
    errorMsg.value = e instanceof Error ? e.message : 'Authentication failed';
  }
}
</script>

<template>
  <div v-if="!user" class="max-w-md mx-auto">
    <UCard>
      <template #header>
        <h1 class="text-xl font-bold">{{ mode === 'login' ? 'Sign In' : 'Create Account' }}</h1>
      </template>
      <form class="space-y-4" @submit.prevent="submitAuth">
        <UInput v-if="mode === 'register'" v-model="fullName" placeholder="Full Name" required />
        <UInput v-model="email" type="email" placeholder="Email Address" required />
        <UInput v-model="password" type="password" placeholder="Password (min 8 chars)" required />
        <p v-if="errorMsg" class="text-sm text-red-500">{{ errorMsg }}</p>
        <UButton type="submit" block>{{ mode === 'login' ? 'Sign In' : 'Register' }}</UButton>
      </form>
      <template #footer>
        <UButton variant="link" block @click="mode = mode === 'login' ? 'register' : 'login'">
          {{ mode === 'login' ? 'Need an account? Register' : 'Already have an account? Sign In' }}
        </UButton>
      </template>
    </UCard>
  </div>

  <div v-else class="space-y-8">
    <UCard>
      <h1 class="text-2xl font-bold">Welcome, {{ user.full_name }}</h1>
      <p class="text-neutral-500">{{ user.email }}</p>
    </UCard>

    <div class="space-y-3">
      <h2 class="text-xl font-semibold">Order History</h2>
      <div v-if="!orders.length" class="text-neutral-500">No orders placed yet.</div>
      <UCard v-for="o in orders" :key="o.id">
        <div class="flex justify-between items-center">
          <div>
            <p class="font-semibold">{{ o.order_number }}</p>
            <p class="text-xs text-neutral-500">{{ o.created_at }}</p>
          </div>
          <div class="text-right">
            <UBadge>{{ o.status }}</UBadge>
            <p class="font-bold mt-1">{{ formatMoney(o.total_cents, o.currency) }}</p>
          </div>
        </div>
      </UCard>
    </div>
  </div>
</template>
