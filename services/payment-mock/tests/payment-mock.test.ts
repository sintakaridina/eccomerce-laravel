import { describe, it, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer, type Server } from 'node:http';
import type { AddressInfo } from 'node:net';
import { createPaymentMockApp } from '../src/app.ts';
import { signStripePayload, verifyStripeSignature, signAdyenNotification } from '../src/signer.ts';

describe('Payment Sandbox Mock', () => {
  let mockServer: Server;
  let mockUrl: string;
  let webhookReceiver: Server;
  let webhookUrl: string;
  let lastWebhook: { path: string; headers: Record<string, string | string[] | undefined>; body: string } | null = null;

  const STRIPE_SECRET = 'whsec_test_stripe';
  const ADYEN_SECRET = 'whsec_test_adyen';

  before(async () => {
    webhookReceiver = createServer(async (req, res) => {
      const chunks: Buffer[] = [];
      for await (const c of req) chunks.push(Buffer.from(c));
      lastWebhook = {
        path: req.url ?? '',
        headers: req.headers,
        body: Buffer.concat(chunks).toString('utf8'),
      };
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ received: true }));
    });
    await new Promise<void>((resolve) => webhookReceiver.listen(0, '127.0.0.1', resolve));
    const whAddr = webhookReceiver.address() as AddressInfo;
    webhookUrl = `http://127.0.0.1:${whAddr.port}`;

    const app = createPaymentMockApp({
      stripeWebhookSecret: STRIPE_SECRET,
      adyenHmacSecret: ADYEN_SECRET,
      backendWebhookBaseUrl: webhookUrl,
      publicBaseUrl: 'http://localhost:4001',
    });
    mockServer = app.server;
    await new Promise<void>((resolve) => mockServer.listen(0, '127.0.0.1', resolve));
    const addr = mockServer.address() as AddressInfo;
    mockUrl = `http://127.0.0.1:${addr.port}`;
  });

  after(async () => {
    await new Promise<void>((resolve) => mockServer.close(() => resolve()));
    await new Promise<void>((resolve) => webhookReceiver.close(() => resolve()));
  });

  it('signs and verifies Stripe HMAC signatures', () => {
    const payload = JSON.stringify({ id: 'evt_1' });
    const header = signStripePayload(payload, STRIPE_SECRET, 1700000000);
    assert.equal(verifyStripeSignature(payload, header, STRIPE_SECRET), true);
    assert.equal(verifyStripeSignature(payload, header, 'wrong_secret'), false);
  });

  it('creates idempotent Stripe PaymentIntent and dispatches signed webhook', async () => {
    const reqInit = {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Idempotency-Key': 'idem-stripe-1' },
      body: JSON.stringify({ amount: 4990, currency: 'usd', metadata: { order_id: 'ord-123' } }),
    };
    const r1 = await (await fetch(`${mockUrl}/stripe/v1/payment_intents`, reqInit)).json();
    const r2 = await (await fetch(`${mockUrl}/stripe/v1/payment_intents`, reqInit)).json();
    assert.equal(r1.id, r2.id);
    assert.ok(r1.id.startsWith('pi_mock_'));

    const trig = await (
      await fetch(`${mockUrl}/sandbox/payments/${r1.id}/trigger`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ outcome: 'succeeded' }),
      })
    ).json();
    assert.equal(trig.webhook.httpStatus, 200);
    assert.ok(lastWebhook);
    assert.equal(lastWebhook.path, '/api/v1/webhooks/stripe');
    assert.equal(
      verifyStripeSignature(lastWebhook.body, String(lastWebhook.headers['stripe-signature']), STRIPE_SECRET),
      true,
    );
  });

  it('creates Adyen payment and dispatches HMAC-signed notification', async () => {
    const r1 = await (
      await fetch(`${mockUrl}/adyen/v71/payments`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Idempotency-Key': 'idem-adyen-1' },
        body: JSON.stringify({ amount: { value: 9900, currency: 'EUR' }, reference: 'ord-456' }),
      })
    ).json();
    assert.ok(r1.pspReference.startsWith('adyen_psp_'));

    const trig = await (
      await fetch(`${mockUrl}/sandbox/payments/${r1.pspReference}/trigger`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ outcome: 'succeeded' }),
      })
    ).json();
    assert.equal(trig.webhook.httpStatus, 200);
    const parsed = JSON.parse(lastWebhook!.body);
    const item = parsed.notificationItems[0].NotificationRequestItem;
    const expectedHmac = signAdyenNotification(
      {
        pspReference: item.pspReference,
        originalReference: item.originalReference,
        merchantAccountCode: item.merchantAccountCode,
        merchantReference: item.merchantReference,
        value: item.amount.value,
        currency: item.amount.currency,
        eventCode: item.eventCode,
        success: item.success,
      },
      ADYEN_SECRET,
    );
    assert.equal(item.additionalData.hmacSignature, expectedHmac);
  });
});
