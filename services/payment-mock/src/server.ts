import { createPaymentMockApp } from './app.ts';

const port = Number(process.env.PORT ?? 4001);
const config = {
  stripeWebhookSecret: process.env.STRIPE_WEBHOOK_SECRET ?? 'whsec_mock_stripe_secret',
  adyenHmacSecret: process.env.ADYEN_HMAC_SECRET ?? 'whsec_mock_adyen_secret',
  backendWebhookBaseUrl: process.env.BACKEND_WEBHOOK_BASE_URL ?? 'http://api:8080',
  publicBaseUrl: process.env.PUBLIC_BASE_URL ?? `http://localhost:${port}`,
};

const { server } = createPaymentMockApp(config);

server.listen(port, '0.0.0.0', () => {
  console.log(
    JSON.stringify({
      level: 'info',
      service: 'payment-mock',
      msg: `Payment Sandbox Simulator listening on :${port}`,
    }),
  );
});

for (const sig of ['SIGINT', 'SIGTERM'] as const) {
  process.on(sig, () => {
    server.close(() => process.exit(0));
  });
}
