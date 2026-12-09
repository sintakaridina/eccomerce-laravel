import * as Sentry from '@sentry/nuxt';

export default defineNuxtPlugin(() => {
  const config = useRuntimeConfig();
  if (!config.public.sentryDsn) return;

  Sentry.init({
    dsn: config.public.sentryDsn,
    environment: config.public.sentryEnvironment,
    tracesSampleRate: 0.2,
  });
});
