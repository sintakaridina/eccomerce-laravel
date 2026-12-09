<script setup lang="ts">
const { user, fetchMe, logout } = useAuth();
const { cart, isCartOpen, fetchCart, updateQuantity, removeItem } = useCart();
const searchQuery = ref('');
const router = useRouter();

onMounted(() => {
  fetchMe();
  fetchCart();
});

function onSearch() {
  if (!searchQuery.value.trim()) return;
  router.push({ path: '/search', query: { q: searchQuery.value.trim() } });
}
</script>

<template>
  <div class="min-h-screen flex flex-col bg-neutral-50 dark:bg-neutral-950">
    <header class="sticky top-0 z-40 border-b border-neutral-200 dark:border-neutral-800 bg-white/90 dark:bg-neutral-900/90 backdrop-blur">
      <div class="max-w-7xl mx-auto px-4 h-16 flex items-center justify-between gap-4">
        <NuxtLink to="/" class="flex items-center gap-2 font-bold text-lg tracking-tight">
          <UIcon name="i-lucide-shopping-bag" class="w-6 h-6 text-primary" />
          <span>Nuxt UI Shop</span>
        </NuxtLink>

        <form class="flex-1 max-w-md hidden sm:flex" @submit.prevent="onSearch">
          <UInput
            v-model="searchQuery"
            icon="i-lucide-search"
            placeholder="Search products, brands..."
            class="w-full"
          />
        </form>

        <div class="flex items-center gap-2">
          <UButton to="/search" variant="ghost" color="neutral" icon="i-lucide-compass">
            Catalog
          </UButton>
          <UButton v-if="user" to="/account" variant="ghost" color="neutral" icon="i-lucide-user">
            {{ user.full_name }}
          </UButton>
          <UButton v-else to="/account" variant="ghost" color="neutral" icon="i-lucide-log-in">
            Account
          </UButton>
          <UButton
            variant="soft"
            color="primary"
            icon="i-lucide-shopping-cart"
            @click="isCartOpen = true"
          >
            <span>{{ cart?.item_count ?? 0 }}</span>
          </UButton>
          <UButton v-if="user" variant="ghost" color="neutral" icon="i-lucide-log-out" @click="logout" />
        </div>
      </div>
    </header>

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 py-8">
      <slot />
    </main>

    <footer class="border-t border-neutral-200 dark:border-neutral-800 py-8 text-center text-sm text-neutral-500">
      Nuxt UI Shop Storefront — Powered by Polyglot PostgreSQL + MySQL + Redis Architecture
    </footer>

    <USlideover v-model:open="isCartOpen" title="Shopping Cart">
      <template #body>
        <div v-if="!cart || cart.items.length === 0" class="py-12 text-center text-neutral-500">
          Your cart is currently empty.
        </div>
        <div v-else class="space-y-4">
          <div
            v-for="item in cart.items"
            :key="item.id"
            class="flex items-center justify-between gap-3 border-b border-neutral-200 dark:border-neutral-800 pb-3"
          >
            <div class="min-w-0">
              <p class="font-medium truncate">{{ item.product_name }}</p>
              <p class="text-xs text-neutral-500">{{ item.variant_name }} · {{ formatMoney(item.unit_price_cents, cart.currency) }}</p>
            </div>
            <div class="flex items-center gap-1">
              <UButton size="xs" variant="outline" @click="item.quantity > 1 ? updateQuantity(item.id, item.quantity - 1) : removeItem(item.id)">-</UButton>
              <span class="w-6 text-center text-sm">{{ item.quantity }}</span>
              <UButton size="xs" variant="outline" @click="updateQuantity(item.id, item.quantity + 1)">+</UButton>
              <UButton size="xs" color="error" variant="ghost" icon="i-lucide-trash-2" @click="removeItem(item.id)" />
            </div>
          </div>
        </div>
      </template>
      <template #footer>
        <div class="w-full space-y-3">
          <div class="flex justify-between font-semibold">
            <span>Subtotal</span>
            <span>{{ formatMoney(cart?.subtotal_cents ?? 0, cart?.currency) }}</span>
          </div>
          <UButton
            to="/checkout"
            block
            size="lg"
            :disabled="!cart || cart.items.length === 0"
            @click="isCartOpen = false"
          >
            Proceed to Checkout
          </UButton>
        </div>
      </template>
    </USlideover>
  </div>
</template>
