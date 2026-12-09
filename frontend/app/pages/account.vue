<script setup lang="ts">
const { user, login, register, fetchMe, logout } = useAuth();
const route = useRoute();

const mode = ref<'login' | 'register'>('login');
const email = ref('');
const password = ref('');
const fullName = ref('');
const authLoading = ref(false);
const errorMsg = ref('');

onMounted(async () => {
  await fetchMe();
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
    if (route.path === '/account') {
      await navigateTo('/account/orders');
    }
  } catch (e: unknown) {
    errorMsg.value = e instanceof Error ? e.message : 'Authentication failed. Please check your credentials.';
  } finally {
    authLoading.value = false;
  }
}

const navLinks = [
  { label: 'Orders', to: '/account/orders', match: '/account/orders' },
  { label: 'Profile', to: '/account/profile', match: '/account/profile' },
  { label: 'Addresses', to: '/account/addresses', match: '/account/addresses' },
];
</script>

<template>
  <!-- Signed-out view -->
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

  <!-- Signed-in shell matching https://shop-template.nuxt.dev/account/* -->
  <div v-else class="max-w-[90rem] mx-auto px-6 pb-24">
    <div class="pt-12 pb-7 text-center">
      <h1 class="text-[40px]/[1.1] font-medium text-neutral-950">
        Hello, {{ user.full_name }}
      </h1>
      <div class="mt-3.5">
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

    <nav aria-label="Account navigation" class="flex items-center justify-center gap-8 border-b border-[#ededed] overflow-x-auto">
      <NuxtLink
        v-for="item in navLinks"
        :key="item.to"
        :to="item.to"
        class="shrink-0 pt-3.5 pb-4 text-sm font-medium border-b-2 transition-colors"
        :class="
          route.path.startsWith(item.match)
            ? 'border-neutral-950 text-neutral-950'
            : 'border-transparent text-[#5c5e62] hover:text-neutral-950'
        "
      >
        {{ item.label }}
      </NuxtLink>
    </nav>

    <div class="max-w-[60rem] mx-auto pt-12">
      <NuxtPage />
    </div>
  </div>
</template>
