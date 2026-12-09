<script setup lang="ts">
import type { Category } from '~/types/shop';

const { user, fetchMe, logout } = useAuth();
const { cart, isCartOpen, fetchCart, updateQuantity, removeItem } = useCart();
const { request } = useShopApi();

const searchOpen = ref(false);
const searchQuery = ref('');
const router = useRouter();

const { data: navCategories } = await useAsyncData('nav-categories', () =>
  request<{ data: Category[] }>('/api/v1/categories'),
);

const topLinks = computed(() =>
  (navCategories.value?.data ?? [])
    .filter((c) => c.slug !== 'featured' && c.slug !== 'frontpage')
    .slice(0, 5),
);

onMounted(() => {
  fetchMe();
  fetchCart();
});

function submitSearch() {
  if (!searchQuery.value.trim()) return;
  searchOpen.value = false;
  router.push({ path: '/search', query: { q: searchQuery.value.trim() } });
}
</script>

<template>
  <div class="min-h-screen flex flex-col bg-white text-neutral-950">
    <!-- Exact 60px minimalist header matching nuxt-ui-templates/shop -->
    <header class="sticky top-0 z-40 h-[3.75rem] bg-white border-b border-[#ededed]">
      <div class="h-full px-6 flex items-center justify-between gap-4">
        <div class="flex-1 flex items-center">
          <NuxtLink to="/" class="inline-flex items-end gap-0.5 rounded-md">
            <AppMark class="w-auto h-8 shrink-0 text-neutral-950" />
            <span class="font-heading text-xl font-bold text-neutral-950">Shop</span>
          </NuxtLink>
        </div>

        <nav class="hidden md:flex items-center gap-7 text-[15px] font-medium text-neutral-950">
          <NuxtLink to="/collections/all" class="hover:text-[#5c5e62] transition-colors">
            Shop all
          </NuxtLink>
          <NuxtLink
            v-for="cat in topLinks"
            :key="cat.id"
            :to="`/collections/${cat.slug}`"
            class="hover:text-[#5c5e62] transition-colors"
          >
            {{ cat.name }}
          </NuxtLink>
        </nav>

        <div class="flex-1 flex items-center justify-end gap-1">
          <UButton
            color="neutral"
            variant="ghost"
            icon="i-lucide-search"
            square
            aria-label="Search"
            @click="searchOpen = true"
          />
          <UButton
            to="/account"
            color="neutral"
            variant="ghost"
            icon="i-lucide-user"
            square
            aria-label="Account"
          />
          <UButton
            color="neutral"
            variant="ghost"
            icon="i-lucide-shopping-bag"
            aria-label="Cart"
            @click="isCartOpen = true"
          >
            <span v-if="cart?.item_count" class="text-xs font-semibold">{{ cart.item_count }}</span>
          </UButton>
          <UButton
            v-if="user"
            color="neutral"
            variant="ghost"
            icon="i-lucide-log-out"
            square
            aria-label="Sign out"
            @click="logout"
          />
        </div>
      </div>
    </header>

    <main class="flex-1">
      <slot />
    </main>

    <!-- Exact dark monochrome footer matching nuxt-ui-templates/shop -->
    <footer class="bg-neutral-950 text-neutral-400 pt-20 pb-8">
      <div class="max-w-[90rem] mx-auto px-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 pb-16">
          <div class="lg:col-span-6 space-y-4">
            <div class="flex items-end gap-1">
              <AppMark class="w-auto h-7 shrink-0 text-[#00DC82]" />
              <span class="font-heading text-xl font-bold text-white">Shop</span>
            </div>
            <p class="max-w-sm text-sm leading-relaxed text-neutral-400">
              High-traffic e-commerce storefront crafted with Nuxt UI Shop, polyglot PostgreSQL + MySQL persistence, Redis caching, MinIO S3, and Stripe &amp; Adyen sandboxes.
            </p>
          </div>

          <div class="lg:col-span-2 space-y-3">
            <h3 class="text-sm font-medium text-white">Shop</h3>
            <ul class="space-y-2.5 text-sm">
              <li><NuxtLink to="/collections/all" class="hover:text-white transition-colors">All products</NuxtLink></li>
              <li><NuxtLink to="/collections/men" class="hover:text-white transition-colors">Men</NuxtLink></li>
              <li><NuxtLink to="/collections/women" class="hover:text-white transition-colors">Women</NuxtLink></li>
              <li><NuxtLink to="/search" class="hover:text-white transition-colors">Search</NuxtLink></li>
            </ul>
          </div>

          <div class="lg:col-span-2 space-y-3">
            <h3 class="text-sm font-medium text-white">Account</h3>
            <ul class="space-y-2.5 text-sm">
              <li><NuxtLink to="/account" class="hover:text-white transition-colors">Profile &amp; Orders</NuxtLink></li>
              <li><NuxtLink to="/checkout" class="hover:text-white transition-colors">Checkout</NuxtLink></li>
            </ul>
          </div>

          <div class="lg:col-span-2 space-y-3">
            <h3 class="text-sm font-medium text-white">Platform</h3>
            <ul class="space-y-2.5 text-sm">
              <li><a href="http://localhost:4001" target="_blank" class="hover:text-white transition-colors">Payment Sandbox</a></li>
              <li><a href="http://localhost:9001" target="_blank" class="hover:text-white transition-colors">MinIO S3 Console</a></li>
            </ul>
          </div>
        </div>

        <div class="border-t border-white/10 pt-6 flex flex-wrap items-center justify-between gap-4 text-[13px]">
          <p>Built with Nuxt UI Shop Template.</p>
          <p>USD · English</p>
        </div>
      </div>
    </footer>

    <!-- Search Modal -->
    <UModal v-model:open="searchOpen" title="Search products" :ui="{ content: 'bg-white text-neutral-950' }">
      <template #body>
        <form class="flex gap-2" @submit.prevent="submitSearch">
          <UInput v-model="searchQuery" icon="i-lucide-search" placeholder="Search hoodies, jackets, shoes..." class="flex-1" autofocus />
          <UButton type="submit" class="bg-neutral-950 text-white hover:bg-neutral-800">Search</UButton>
        </form>
      </template>
    </UModal>

    <!-- Slideover Cart Drawer -->
    <USlideover v-model:open="isCartOpen" title="Cart" :ui="{ content: 'bg-white text-neutral-950', header: 'border-b border-[#ededed]', footer: 'border-t border-[#ededed] bg-white' }">
      <template #body>
        <div v-if="!cart || cart.items.length === 0" class="py-16 text-center text-[#5c5e62]">
          Your cart is empty.
        </div>
        <div v-else class="divide-y divide-[#ededed]">
          <div v-for="item in cart.items" :key="item.id" class="py-4 flex items-center justify-between gap-4">
            <div class="min-w-0">
              <p class="font-medium text-neutral-950 truncate">{{ item.product_name }}</p>
              <p class="text-xs text-[#5c5e62]">{{ item.variant_name }} · {{ formatMoney(item.unit_price_cents, cart.currency) }}</p>
            </div>
            <div class="flex items-center gap-1.5">
              <UButton size="xs" variant="outline" color="neutral" class="text-neutral-950 border-[#d0d1d2]" @click="item.quantity > 1 ? updateQuantity(item.id, item.quantity - 1) : removeItem(item.id)">-</UButton>
              <span class="w-6 text-center text-sm font-medium text-neutral-950">{{ item.quantity }}</span>
              <UButton size="xs" variant="outline" color="neutral" class="text-neutral-950 border-[#d0d1d2]" @click="updateQuantity(item.id, item.quantity + 1)">+</UButton>
              <UButton size="xs" variant="ghost" color="neutral" icon="i-lucide-trash-2" class="text-neutral-600 hover:text-red-600" @click="removeItem(item.id)" />
            </div>
          </div>
        </div>
      </template>
      <template #footer>
        <div class="w-full space-y-3">
          <div class="flex justify-between text-base font-medium text-neutral-950">
            <span>Subtotal</span>
            <span>{{ formatMoney(cart?.subtotal_cents ?? 0, cart?.currency) }}</span>
          </div>
          <UButton
            to="/checkout"
            block
            size="xl"
            class="bg-neutral-950 text-white hover:bg-neutral-800"
            :disabled="!cart || cart.items.length === 0"
            @click="isCartOpen = false"
          >
            Checkout
          </UButton>
        </div>
      </template>
    </USlideover>
  </div>
</template>
