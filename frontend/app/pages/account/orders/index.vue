<script setup lang="ts">
import type { Order } from '~/types/shop';

const { request } = useShopApi();
const orders = ref<Order[]>([]);
const loading = ref(true);

async function loadOrders() {
  loading.value = true;
  try {
    const res = await request<{ data: Order[] }>('/api/v1/orders');
    orders.value = res.data;
  } finally {
    loading.value = false;
  }
}

onMounted(loadOrders);

function formatDate(iso: string) {
  return new Intl.DateTimeFormat('en-US', { dateStyle: 'medium' }).format(new Date(iso));
}

function statusPillClass(status: string) {
  if (status === 'paid' || status === 'delivered') return 'bg-green-50 text-green-700';
  if (status === 'cancelled' || status === 'refunded') return 'bg-red-50 text-red-700';
  return 'bg-[#f4f4f4] text-[#393c41]';
}
</script>

<template>
  <section>
    <h2 class="mb-6 text-2xl/[1.25] font-medium text-neutral-950">Orders</h2>

    <div v-if="loading" class="py-12 text-center text-sm text-[#5c5e62]">Loading orders...</div>

    <div v-else-if="orders.length" class="flex flex-col gap-3">
      <article
        v-for="order in orders"
        :key="order.id"
        class="relative grid grid-cols-1 items-center gap-6 rounded-lg border border-[#ededed] bg-white px-6 py-5 transition hover:border-[#d0d1d2] md:grid-cols-[auto_minmax(0,1fr)_auto]"
      >
        <div class="flex items-center gap-2">
          <div class="flex size-16 items-center justify-center rounded-md bg-[#f4f4f4] text-neutral-500">
            <UIcon name="i-lucide-package" class="size-6" />
          </div>
        </div>

        <div class="min-w-0">
          <h3 class="text-[15px] font-medium text-neutral-950">
            <NuxtLink :to="`/account/orders/${order.order_number}`" class="outline-none after:absolute after:inset-0">
              {{ order.order_number }}
            </NuxtLink>
          </h3>
          <p class="mt-1 text-sm text-[#5c5e62]">
            {{ formatDate(order.created_at) }} &middot; {{ order.items?.length ?? 0 }}
            {{ (order.items?.length ?? 0) === 1 ? 'item' : 'items' }}
          </p>
          <div class="mt-2.5 flex flex-wrap gap-2">
            <span
              class="inline-flex h-6 items-center rounded-full px-2.5 text-xs font-medium capitalize"
              :class="statusPillClass(order.status)"
            >
              {{ order.status.replace('_', ' ') }}
            </span>
          </div>
        </div>

        <div class="flex items-center justify-between gap-6 md:justify-end">
          <span class="text-[15px] font-medium text-neutral-950">
            {{ formatMoney(order.total_cents, order.currency) }}
          </span>
          <UButton
            :to="`/account/orders/${order.order_number}`"
            color="neutral"
            variant="soft"
            size="lg"
            label="View order"
            trailing-icon="i-lucide-arrow-right"
            class="relative z-10 h-10 px-4 bg-[#f4f4f4] text-neutral-950 hover:bg-[#eeeeee]"
          />
        </div>
      </article>
    </div>

    <div v-else class="py-16 text-center space-y-4">
      <UIcon name="i-lucide-package-open" class="size-10 mx-auto text-neutral-400" />
      <p class="text-[15px] text-[#5c5e62]">You haven't placed any orders yet.</p>
      <UButton to="/collections/all" size="xl" class="mt-2 min-w-60 bg-neutral-950 text-white hover:bg-neutral-800">
        Browse products
      </UButton>
    </div>
  </section>
</template>
