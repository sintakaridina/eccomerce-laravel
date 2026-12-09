export default defineNuxtConfig({
  compatibilityDate: '2025-05-01',
  future: {
    compatibilityVersion: 4,
  },
  devtools: { enabled: true },
  modules: ['@nuxt/ui'],
  css: ['~/assets/css/main.css'],
  runtimeConfig: {
    public: {
      apiBaseUrl: process.env.NUXT_PUBLIC_API_BASE_URL || 'http://localhost:8080',
      paymentSandboxUrl: process.env.NUXT_PUBLIC_PAYMENT_SANDBOX_URL || 'http://localhost:4001',
      sentryDsn: process.env.NUXT_PUBLIC_SENTRY_DSN || '',
      sentryEnvironment: process.env.NUXT_PUBLIC_SENTRY_ENVIRONMENT || 'development',
    },
  },
  app: {
    head: {
      title: 'Nuxt UI Shop — High-Traffic E-Commerce',
      meta: [
        { name: 'description', content: 'Modern E-Commerce Storefront powered by Nuxt UI Shop' },
      ],
    },
  },
});
