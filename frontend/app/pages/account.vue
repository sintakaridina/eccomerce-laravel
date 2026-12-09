<script setup lang="ts">
import type { Address, Order } from '~/types/shop';

const { user, login, register, fetchMe, logout } = useAuth();
const { request } = useShopApi();

const mode = ref<'login' | 'register'>('login');
const activeTab = ref<'orders' | 'profile' | 'addresses'>('orders');

const email = ref('');
const password = ref('');
const fullName = ref('');
const authLoading = ref(false);
const errorMsg = ref('');

const orders = ref<Order[]>([]);
const addresses = ref<Address[]>([]);

// Profile editing
const editingProfile = ref(false);
const profileSaved = ref(false);
const profileForm = reactive({ full_name: '', phone: '' });

// Address creation
const addingAddress = ref(false);
const addressForm = reactive({
  label: 'Home',
  recipient_name: '',
  phone: '',
  line1: '',
  line2: '',
  city: '',
  state: '',
  postal_code: '',
  country_code: 'US',
  is_default_shipping: true,
});

async function loadAccountData() {
  if (!user.value) return;
  profileForm.full_name = user.value.full_name;
  profileForm.phone = user.value.phone ?? '';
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
  authLoading.value = true;
  try {
    if (mode.value === 'login') {
      await login(email.value, password.value);
    } else {
      await register(email.value, password.value, fullName.value);
    }
    await loadAccountData();
  } catch (e: unknown) {
    errorMsg.value = e instanceof Error ? e.message : 'Authentication failed. Please check your credentials.';
  } finally {
    authLoading.value = false;
  }
}

async function saveProfile() {
  await request('/api/v1/me', {
    method: 'PUT',
    body: { full_name: profileForm.full_name, phone: profileForm.phone || null },
  });
  await fetchMe();
  editingProfile.value = false;
  profileSaved.value = true;
}

async function saveAddress() {
  await request<Address>('/api/v1/me/addresses', {
    method: 'POST',
    body: { ...addressForm },
  });
  addingAddress.value = false;
  addressForm.recipient_name = '';
  addressForm.line1 = '';
  addressForm.line2 = '';
  addressForm.city = '';
  addressForm.postal_code = '';
  await loadAccountData();
}

async function deleteAddress(id: string) {
  await request(`/api/v1/me/addresses/${id}`, { method: 'DELETE' });
  await loadAccountData();
}

async function cancelOrder(orderNumber: string) {
  await request(`/api/v1/orders/${orderNumber}/cancel`, { method: 'POST' });
  await loadAccountData();
}
</script>

<template>
  <!-- Signed-out: Clean minimalist Sign In / Create Account matching shop-template.nuxt.dev -->
  <div v-if="!user" class="max-w-[90rem] mx-auto px-6 pb-28">
    <div class="pt-14 pb-8 text-center">
      <p class="text-[13px] text-[#5c5e62] mb-2">Customer Account</p>
      <h1 class="text-[40px]/[1.1] font-medium text-neutral-950">
        {{ mode === 'login' ? 'Sign in' : 'Create account' }}
      </h1>
      <p class="mx-auto mt-3 max-w-md text-[15px]/[1.6] text-[#5c5e62]">
        {{
          mode === 'login'
            ? 'Access your order history, saved addresses, and faster checkout.'
            : 'Create an account to track orders and manage shipping addresses.'
        }}
      </p>
    </div>

    <div class="max-w-md mx-auto rounded-lg border border-[#ededed] bg-white p-6 sm:p-8">
      <form class="space-y-5" @submit.prevent="submitAuth">
        <div v-if="mode === 'register'" class="space-y-2">
          <label class="block text-sm font-medium text-[#393c41]">Full name</label>
          <UInput v-model="fullName" placeholder="Alex Mercer" autocomplete="name" required />
        </div>

        <div class="space-y-2">
          <label class="block text-sm font-medium text-[#393c41]">Email address</label>
          <UInput v-model="email" type="email" placeholder="alex@example.com" autocomplete="email" required />
        </div>

        <div class="space-y-2">
          <label class="block text-sm font-medium text-[#393c41]">Password</label>
          <UInput
            v-model="password"
            type="password"
            placeholder="Minimum 8 characters"
            :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
            required
          />
        </div>

        <p v-if="errorMsg" class="rounded-md bg-red-50 px-3.5 py-2.5 text-sm text-red-700">
          {{ errorMsg }}
        </p>

        <UButton
          type="submit"
          size="xl"
          block
          :loading="authLoading"
          class="bg-neutral-950 text-white hover:bg-neutral-800"
        >
          {{ mode === 'login' ? 'Sign in' : 'Create account' }}
        </UButton>
      </form>

      <div class="mt-6 pt-5 border-t border-[#ededed] text-center text-sm text-[#5c5e62]">
        <button
          type="button"
          class="text-neutral-950 font-medium underline underline-offset-4 decoration-neutral-950/30 hover:decoration-neutral-950 transition"
          @click="mode = mode === 'login' ? 'register' : 'login'; errorMsg = ''"
        >
          {{ mode === 'login' ? "Don't have an account? Create one" : 'Already have an account? Sign in' }}
        </button>
      </div>
    </div>
  </div>

  <!-- Signed-in: Exact shop-template.nuxt.dev Account Shell (Orders | Profile | Addresses) -->
  <div v-else class="max-w-[90rem] mx-auto px-6 pb-24">
    <div class="pt-12 pb-7 text-center">
      <h1 class="text-[40px]/[1.1] font-medium text-neutral-950">
        Hello, {{ user.full_name }}
      </h1>
      <div class="mt-4">
        <UButton
          color="error"
          variant="soft"
          size="sm"
          icon="i-lucide-log-out"
          label="Sign out"
          @click="logout"
        />
      </div>
    </div>

    <!-- Underlined Tab Bar -->
    <div class="flex items-center justify-center gap-8 border-b border-[#ededed]">
      <button
        v-for="tab in ([
          { key: 'orders', label: 'Orders' },
          { key: 'profile', label: 'Profile' },
          { key: 'addresses', label: 'Addresses' },
        ] as const)"
        :key="tab.key"
        type="button"
        class="py-3.5 text-sm font-medium border-b-2 transition-colors"
        :class="
          activeTab === tab.key
            ? 'border-neutral-950 text-neutral-950'
            : 'border-transparent text-[#5c5e62] hover:text-neutral-950'
        "
        @click="activeTab = tab.key"
      >
        {{ tab.label }}
      </button>
    </div>

    <div class="max-w-4xl mx-auto pt-12">
      <!-- ORDERS TAB -->
      <section v-if="activeTab === 'orders'">
        <h2 class="mb-6 text-2xl/[1.25] font-medium text-neutral-950">Orders</h2>

        <div v-if="orders.length" class="flex flex-col gap-4">
          <div
            v-for="o in orders"
            :key="o.id"
            class="rounded-lg border border-[#ededed] bg-white p-6 flex flex-wrap items-center justify-between gap-4"
          >
            <div>
              <div class="flex items-center gap-3">
                <p class="font-medium text-neutral-950">{{ o.order_number }}</p>
                <span class="inline-flex h-6 items-center rounded-full bg-[#f4f4f4] px-2.5 text-xs font-medium text-[#393c41] capitalize">
                  {{ o.status.replace('_', ' ') }}
                </span>
              </div>
              <p class="mt-1 text-xs text-[#5c5e62]">{{ new Date(o.created_at).toLocaleString() }}</p>
            </div>
            <div class="flex items-center gap-4">
              <p class="text-base font-medium text-neutral-950">
                {{ formatMoney(o.total_cents, o.currency) }}
              </p>
              <UButton
                v-if="o.status === 'pending_payment'"
                size="sm"
                color="neutral"
                variant="soft"
                label="Cancel"
                @click="cancelOrder(o.order_number)"
              />
            </div>
          </div>
        </div>

        <div v-else class="py-16 text-center space-y-4">
          <UIcon name="i-lucide-package-open" class="size-10 mx-auto text-neutral-400" />
          <p class="text-[15px] text-[#5c5e62]">You haven't placed any orders yet.</p>
          <UButton to="/collections/all" size="xl" class="min-w-60 bg-neutral-950 text-white hover:bg-neutral-800">
            Browse products
          </UButton>
        </div>
      </section>

      <!-- PROFILE TAB -->
      <section v-else-if="activeTab === 'profile'">
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
          <h2 class="text-2xl/[1.25] font-medium text-neutral-950">Profile</h2>
          <UButton
            v-if="!editingProfile"
            color="neutral"
            variant="soft"
            size="lg"
            icon="i-lucide-pencil"
            label="Edit profile"
            @click="editingProfile = true; profileSaved = false"
          />
        </div>

        <form v-if="editingProfile" class="border-t border-[#ededed] pt-6 space-y-5" @submit.prevent="saveProfile">
          <div class="grid gap-5 md:grid-cols-2">
            <div class="space-y-2">
              <label class="block text-sm text-[#393c41]">Full name</label>
              <UInput v-model="profileForm.full_name" required />
            </div>
            <div class="space-y-2">
              <label class="block text-sm text-[#393c41]">Phone</label>
              <UInput v-model="profileForm.phone" placeholder="+1 555-0100" />
            </div>
          </div>
          <div class="flex gap-3 pt-2">
            <UButton type="submit" size="xl" class="min-w-40 bg-neutral-950 text-white">Save changes</UButton>
            <UButton color="neutral" variant="soft" size="xl" class="min-w-30" @click="editingProfile = false">Cancel</UButton>
          </div>
        </form>

        <dl v-else class="border-t border-[#ededed]">
          <div class="grid gap-1 border-b border-[#ededed] py-5 md:grid-cols-[220px_minmax(0,1fr)] md:gap-4">
            <dt class="text-sm text-[#5c5e62]">Name</dt>
            <dd class="text-[15px] text-neutral-950">{{ user.full_name }}</dd>
          </div>
          <div class="grid gap-1 border-b border-[#ededed] py-5 md:grid-cols-[220px_minmax(0,1fr)] md:gap-4">
            <dt class="text-sm text-[#5c5e62]">Email</dt>
            <dd class="text-[15px] text-neutral-950">{{ user.email }}</dd>
          </div>
          <div class="grid gap-1 border-b border-[#ededed] py-5 md:grid-cols-[220px_minmax(0,1fr)] md:gap-4">
            <dt class="text-sm text-[#5c5e62]">Phone</dt>
            <dd class="text-[15px]" :class="user.phone ? 'text-neutral-950' : 'text-[#5c5e62]'">
              {{ user.phone || 'Not provided' }}
            </dd>
          </div>
        </dl>

        <p v-if="profileSaved" class="mt-5 flex items-center gap-2 text-sm text-[#393c41]">
          <span class="size-1.5 rounded-full bg-green-600" />
          Profile updated.
        </p>
      </section>

      <!-- ADDRESSES TAB -->
      <section v-else>
        <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
          <div>
            <h2 class="text-2xl/[1.25] font-medium text-neutral-950">Addresses</h2>
            <p class="mt-1.5 text-[15px] text-[#5c5e62]">Manage your saved shipping addresses for faster checkout.</p>
          </div>
          <UButton
            size="lg"
            icon="i-lucide-plus"
            label="Add address"
            class="bg-neutral-950 text-white hover:bg-neutral-800"
            @click="addingAddress = !addingAddress"
          />
        </div>

        <form
          v-if="addingAddress"
          class="mb-8 rounded-lg border border-[#ededed] bg-white p-6 sm:p-8 grid gap-5 md:grid-cols-2"
          @submit.prevent="saveAddress"
        >
          <div class="space-y-2">
            <label class="block text-sm text-[#393c41]">Label</label>
            <UInput v-model="addressForm.label" placeholder="Home / Office" required />
          </div>
          <div class="space-y-2">
            <label class="block text-sm text-[#393c41]">Recipient name</label>
            <UInput v-model="addressForm.recipient_name" placeholder="Alex Mercer" required />
          </div>
          <div class="space-y-2 md:col-span-2">
            <label class="block text-sm text-[#393c41]">Address line 1</label>
            <UInput v-model="addressForm.line1" placeholder="123 Market St" required />
          </div>
          <div class="space-y-2">
            <label class="block text-sm text-[#393c41]">City</label>
            <UInput v-model="addressForm.city" placeholder="San Francisco" required />
          </div>
          <div class="space-y-2">
            <label class="block text-sm text-[#393c41]">Postal code</label>
            <UInput v-model="addressForm.postal_code" placeholder="94105" required />
          </div>
          <div class="md:col-span-2 flex justify-end gap-3 pt-2">
            <UButton color="neutral" variant="soft" size="xl" @click="addingAddress = false">Cancel</UButton>
            <UButton type="submit" size="xl" class="bg-neutral-950 text-white">Save address</UButton>
          </div>
        </form>

        <div v-if="addresses.length" class="grid gap-4 md:grid-cols-2">
          <div
            v-for="a in addresses"
            :key="a.id"
            class="rounded-lg border border-[#ededed] bg-white p-6 flex flex-col justify-between gap-4"
          >
            <div>
              <div class="flex items-center gap-2 mb-2">
                <p class="font-medium text-neutral-950">{{ a.label }}</p>
                <span v-if="a.is_default_shipping" class="inline-flex h-5 items-center rounded-full bg-[#f4f4f4] px-2 text-xs text-[#393c41]">
                  Default
                </span>
              </div>
              <p class="text-sm text-[#393c41]">{{ a.recipient_name }}</p>
              <p class="text-sm text-[#5c5e62]">{{ a.line1 }}</p>
              <p class="text-sm text-[#5c5e62]">{{ a.city }}, {{ a.postal_code }} · {{ a.country_code }}</p>
            </div>
            <div class="flex justify-end">
              <UButton size="sm" color="neutral" variant="ghost" icon="i-lucide-trash-2" label="Delete" @click="deleteAddress(a.id)" />
            </div>
          </div>
        </div>

        <div v-else-if="!addingAddress" class="py-16 text-center space-y-3">
          <UIcon name="i-lucide-map-pin-off" class="size-10 mx-auto text-neutral-400" />
          <p class="text-[15px] text-[#5c5e62]">No saved addresses yet.</p>
        </div>
      </section>
    </div>
  </div>
</template>
