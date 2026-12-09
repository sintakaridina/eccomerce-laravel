<script setup lang="ts">
import type { Category } from '~/types/shop';

const { user, fetchMe, logout } = useAuth();
const { cart, isCartOpen, fetchCart, updateQuantity, removeItem } = useCart();
const { request } = useShopApi();

const searchOpen = ref(false);
const searchQuery = ref('');
const router = useRouter();

// Promo / Discount code state in Cart Drawer
const promoInput = ref('');
const appliedPromo = ref<{ code: string; percentOff: number; label: string } | null>(null);
const promoError = ref('');

const PROMO_CODES: Record<string, { percentOff: number; label: string }> = {
  WELCOME10: { percentOff: 10, label: '10% off' },
  SAVE20: { percentOff: 20, label: '20% off' },
  NUXT15: { percentOff: 15, label: '15% off' },
};

function applyPromoCode() {
  promoError.value = '';
  const code = promoInput.value.trim().toUpperCase();
  if (!code) return;
  const match = PROMO_CODES[code];
  if (!match) {
    promoError.value = `Promo code "${code}" is not valid. Try WELCOME10 or SAVE20.`;
    return;
  }
  appliedPromo.value = { code, ...match };
  promoInput.value = '';
}

const discountCents = computed(() => {
  if (!appliedPromo.value || !cart.value) return 0;
  return Math.round((cart.value.subtotal_cents * appliedPromo.value.percentOff) / 100);
});

const cartTotalCents = computed(() =>
  Math.max(0, (cart.value?.subtotal_cents ?? 0) - discountCents.value),
);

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
              Modern everyday essentials crafted for comfort, durability, and timeless style.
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
            <h3 class="text-sm font-medium text-white">Support</h3>
            <ul class="space-y-2.5 text-sm">
              <li><NuxtLink to="/collections/featured" class="hover:text-white transition-colors">Featured</NuxtLink></li>
              <li><NuxtLink to="/collections/accessories" class="hover:text-white transition-colors">Accessories</NuxtLink></li>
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

    <!-- Slideover Cart Drawer matching nuxt-ui-templates/shop (image thumbnail + pill stepper + promo code) -->
    <USlideover
      v-model:open="isCartOpen"
      title="Cart"
      :ui="{
        content: 'bg-white text-neutral-950 max-w-md',
        header: 'border-b border-[#ededed] px-6 py-4',
        body: 'px-6 py-0',
        footer: 'border-t border-[#ededed] bg-white px-6 py-5',
      }"
    >
      <template #body>
        <div v-if="!cart || cart.items.length === 0" class="py-20 text-center space-y-4">
          <UIcon name="i-lucide-shopping-bag" class="size-10 mx-auto text-neutral-400" />
          <p class="text-[15px] text-[#5c5e62]">Your cart is empty.</p>
          <UButton to="/collections/all" size="xl" class="bg-neutral-950 text-white" @click="isCartOpen = false">
            Continue shopping
          </UButton>
        </div>

        <ul v-else class="divide-y divide-[#ededed]">
          <li
            v-for="item in cart.items"
            :key="item.id"
            class="grid grid-cols-[96px_minmax(0,1fr)] gap-4 py-5"
          >
            <div class="aspect-square overflow-hidden rounded-lg bg-[#f4f4f4]">
              <img
                v-if="item.image_url"
                :src="item.image_url"
                :alt="item.product_name"
                class="size-full object-cover"
              />
              <div v-else class="flex size-full items-center justify-center text-neutral-400">
                <UIcon name="i-lucide-package" class="size-7" />
              </div>
            </div>

            <div class="flex min-h-24 flex-col justify-between gap-3">
              <div class="flex justify-between gap-3">
                <div class="min-w-0">
                  <p class="text-[15px] font-medium text-neutral-950 truncate">{{ item.product_name }}</p>
                  <p class="mt-0.5 text-[13px] text-[#5c5e62]">{{ item.variant_name }}</p>
                </div>
                <span class="text-[15px] font-medium tabular-nums whitespace-nowrap text-neutral-950">
                  {{ formatMoney(item.line_total_cents, cart.currency) }}
                </span>
              </div>

              <div class="flex items-center justify-between gap-3">
                <div class="inline-flex h-10 items-center rounded-full bg-[#f4f4f4] p-0.5">
                  <button
                    type="button"
                    aria-label="Decrease quantity"
                    class="flex size-9 items-center justify-center rounded-full text-neutral-950 hover:bg-white transition"
                    @click="item.quantity > 1 ? updateQuantity(item.id, item.quantity - 1) : removeItem(item.id)"
                  >
                    <UIcon name="i-lucide-minus" class="size-3.5" />
                  </button>
                  <span class="w-7 text-center text-sm font-medium tabular-nums text-neutral-950">
                    {{ item.quantity }}
                  </span>
                  <button
                    type="button"
                    aria-label="Increase quantity"
                    class="flex size-9 items-center justify-center rounded-full text-neutral-950 hover:bg-white transition"
                    @click="updateQuantity(item.id, item.quantity + 1)"
                  >
                    <UIcon name="i-lucide-plus" class="size-3.5" />
                  </button>
                </div>

                <button
                  type="button"
                  aria-label="Remove item"
                  class="flex size-9 items-center justify-center rounded-full bg-[#f4f4f4] text-[#5c5e62] hover:text-neutral-950 hover:bg-[#eeeeee] transition"
                  @click="removeItem(item.id)"
                >
                  <UIcon name="i-lucide-trash-2" class="size-4" />
                </button>
              </div>
            </div>
          </li>
        </ul>
      </template>

      <template #footer>
        <div class="w-full space-y-4">
          <!-- Promo / Discount Code (matching cart/Discounts.vue) -->
          <div v-if="cart?.items?.length" class="space-y-2">
            <div v-if="appliedPromo" class="flex items-center gap-2">
              <span class="inline-flex h-7 items-center gap-1.5 rounded-full bg-green-50 px-2.5 text-[13px] font-semibold text-green-700">
                <UIcon name="i-lucide-tag" class="size-3.5" />
                {{ appliedPromo.code }} ({{ appliedPromo.label }})
                <button type="button" class="ms-1 hover:text-green-900" @click="appliedPromo = null">
                  <UIcon name="i-lucide-x" class="size-3.5" />
                </button>
              </span>
            </div>

            <form class="flex gap-2" @submit.prevent="applyPromoCode">
              <UInput
                v-model="promoInput"
                placeholder="Discount code (e.g. WELCOME10)"
                class="flex-1"
              />
              <UButton
                type="submit"
                color="neutral"
                variant="soft"
                label="Apply"
                class="h-11 px-5 bg-[#f4f4f4] text-neutral-950 hover:bg-[#eeeeee]"
              />
            </form>
            <p v-if="promoError" class="text-xs text-red-600">{{ promoError }}</p>
          </div>

          <div class="space-y-1.5 pt-1 text-sm">
            <div class="flex justify-between text-[#5c5e62]">
              <span>Subtotal</span>
              <span class="tabular-nums">{{ formatMoney(cart?.subtotal_cents ?? 0, cart?.currency) }}</span>
            </div>
            <div v-if="discountCents > 0" class="flex justify-between text-green-700">
              <span>Discount ({{ appliedPromo?.code }})</span>
              <span class="tabular-nums">-{{ formatMoney(discountCents, cart?.currency) }}</span>
            </div>
            <div class="flex justify-between pt-1 text-base font-medium text-neutral-950">
              <span>Estimated total</span>
              <span class="tabular-nums">{{ formatMoney(cartTotalCents, cart?.currency) }}</span>
            </div>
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
