import { createServer, type IncomingMessage, type ServerResponse, type Server } from 'node:http';
import { randomUUID } from 'node:crypto';
import { PaymentStore, type SandboxPayment } from './store.ts';
import { signAdyenNotification, signStripePayload } from './signer.ts';

export interface MockConfig {
  stripeWebhookSecret: string;
  adyenHmacSecret: string;
  backendWebhookBaseUrl: string;
  publicBaseUrl: string;
}

export interface FaultConfig {
  forceError500: boolean;
  delayMs: number;
}

async function readJsonBody(req: IncomingMessage): Promise<Record<string, unknown>> {
  const chunks: Buffer[] = [];
  for await (const chunk of req) {
    chunks.push(Buffer.isBuffer(chunk) ? chunk : Buffer.from(chunk));
  }
  const raw = Buffer.concat(chunks).toString('utf8').trim();
  if (!raw) return {};
  return JSON.parse(raw) as Record<string, unknown>;
}

function sendJson(res: ServerResponse, status: number, body: unknown): void {
  const payload = JSON.stringify(body);
  res.writeHead(status, {
    'Content-Type': 'application/json',
    'Access-Control-Allow-Origin': '*',
    'Access-Control-Allow-Headers': '*',
    'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
  });
  res.end(payload);
}

function sendHtml(res: ServerResponse, html: string): void {
  res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
  res.end(html);
}

const SIMULATOR_HTML = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8" />
<title>Payment Sandbox Simulator (Stripe &amp; Adyen)</title>
<style>
  body { font-family: system-ui, -apple-system, sans-serif; max-width: 960px; margin: 2rem auto; padding: 0 1rem; background: #0f172a; color: #e2e8f0; }
  h1 { font-size: 1.5rem; margin-bottom: 0.25rem; }
  .muted { color: #94a3b8; font-size: 0.9rem; margin-bottom: 1.5rem; }
  .card { background: #1e293b; border: 1px solid #334155; border-radius: 10px; padding: 1rem; margin-bottom: 1rem; }
  .row { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
  .badge { padding: 0.2rem 0.6rem; border-radius: 999px; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; }
  .stripe { background: #635bff; color: #fff; }
  .adyen { background: #0abf53; color: #052e16; }
  .status { background: #334155; color: #f8fafc; }
  button { cursor: pointer; border: 0; border-radius: 6px; padding: 0.45rem 0.85rem; font-weight: 600; }
  .btn-ok { background: #22c55e; color: #052e16; }
  .btn-fail { background: #ef4444; color: #fff; }
  .btn-refund { background: #f59e0b; color: #1e1b4b; }
  .btn-sec { background: #475569; color: #fff; }
  code { background: #0f172a; padding: 0.15rem 0.35rem; border-radius: 4px; }
</style>
</head>
<body>
  <h1>Payment Sandbox Simulator (Stripe &amp; Adyen)</h1>
  <p class="muted">Trigger signed HMAC-SHA256 webhooks directly to your E-Commerce backend.</p>
  <div class="card row">
    <div><strong>Fault Injection:</strong> <span id="faultState">OFF</span></div>
    <div>
      <button class="btn-sec" onclick="toggleFault(true)">Enable 500 Error</button>
      <button class="btn-sec" onclick="toggleFault(false)">Disable Faults</button>
      <button class="btn-sec" onclick="loadPayments()">Refresh</button>
    </div>
  </div>
  <div id="list"></div>
  <script>
    async function loadPayments() {
      const res = await fetch('/sandbox/payments');
      const data = await res.json();
      document.getElementById('faultState').textContent = data.faults.forceError500 ? '500 ERROR ACTIVE' : 'OFF';
      const el = document.getElementById('list');
      if (!data.payments.length) {
        el.innerHTML = '<div class="card muted">No payments yet. Checkout from the Nuxt storefront to create one.</div>';
        return;
      }
      el.innerHTML = data.payments.map(p => \`
        <div class="card">
          <div class="row">
            <div>
              <span class="badge \${p.provider}">\${p.provider}</span>
              <span class="badge status">\${p.status}</span>
              <strong>\${(p.amountCents/100).toFixed(2)} \${p.currency}</strong>
              <div class="muted">ID: <code>\${p.id}</code> | Order: <code>\${p.orderId}</code></div>
            </div>
            <div>
              <button class="btn-ok" onclick="trigger('\${p.id}', 'succeeded')">Approve</button>
              <button class="btn-fail" onclick="trigger('\${p.id}', 'failed')">Decline</button>
              <button class="btn-refund" onclick="trigger('\${p.id}', 'refunded')">Refund</button>
            </div>
          </div>
        </div>
      \`).join('');
    }
    async function trigger(id, outcome) {
      await fetch('/sandbox/payments/' + encodeURIComponent(id) + '/trigger', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ outcome })
      });
      await loadPayments();
    }
    async function toggleFault(forceError500) {
      await fetch('/sandbox/faults', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ forceError500, delayMs: 0 })
      });
      await loadPayments();
    }
    loadPayments();
  </script>
</body>
</html>`;

export function createPaymentMockApp(config: MockConfig): {
  server: Server;
  store: PaymentStore;
  faults: FaultConfig;
} {
  const store = new PaymentStore();
  const faults: FaultConfig = { forceError500: false, delayMs: 0 };

  async function dispatchWebhook(
    payment: SandboxPayment,
    outcome: 'succeeded' | 'failed' | 'refunded',
    overrideWebhookUrl?: string,
  ): Promise<{ eventId: string; eventType: string; httpStatus: number; targetUrl: string }> {
    const eventId = `evt_mock_${randomUUID().replace(/-/g, '').slice(0, 16)}`;
    let targetUrl = overrideWebhookUrl;
    let payloadStr = '';
    let headers: Record<string, string> = { 'Content-Type': 'application/json' };
    let eventType = '';

    if (payment.provider === 'stripe') {
      targetUrl = targetUrl ?? `${config.backendWebhookBaseUrl}/api/v1/webhooks/stripe`;
      eventType =
        outcome === 'succeeded'
          ? 'payment_intent.succeeded'
          : outcome === 'refunded'
            ? 'charge.refunded'
            : 'payment_intent.payment_failed';
      payloadStr = JSON.stringify({
        id: eventId,
        type: eventType,
        data: {
          object: {
            id: payment.id,
            amount: payment.amountCents,
            currency: payment.currency.toLowerCase(),
            status: outcome,
            metadata: { order_id: payment.orderId },
          },
        },
      });
      headers['Stripe-Signature'] = signStripePayload(payloadStr, config.stripeWebhookSecret);
    } else {
      targetUrl = targetUrl ?? `${config.backendWebhookBaseUrl}/api/v1/webhooks/adyen`;
      eventType = outcome === 'refunded' ? 'REFUND' : 'AUTHORISATION';
      const successStr = outcome === 'failed' ? 'false' : 'true';
      const hmacSignature = signAdyenNotification(
        {
          pspReference: payment.id,
          originalReference: '',
          merchantAccountCode: 'EcommerceSandbox',
          merchantReference: payment.orderId,
          value: payment.amountCents,
          currency: payment.currency,
          eventCode: eventType,
          success: successStr,
        },
        config.adyenHmacSecret,
      );
      payloadStr = JSON.stringify({
        live: 'false',
        notificationItems: [
          {
            NotificationRequestItem: {
              eventCode: eventType,
              eventDate: new Date().toISOString(),
              merchantAccountCode: 'EcommerceSandbox',
              merchantReference: payment.orderId,
              pspReference: payment.id,
              originalReference: '',
              amount: { currency: payment.currency, value: payment.amountCents },
              success: successStr,
              additionalData: { hmacSignature, eventId },
            },
          },
        ],
      });
    }

    let httpStatus = 0;
    try {
      const resp = await fetch(targetUrl, { method: 'POST', headers, body: payloadStr });
      httpStatus = resp.status;
    } catch {
      httpStatus = 599;
    }

    store.updateStatus(payment.id, outcome);
    const entry = {
      eventId,
      eventType,
      targetUrl,
      httpStatus,
      sentAt: new Date().toISOString(),
    };
    payment.webhooksSent.push(entry);
    return entry;
  }

  const server = createServer(async (req, res) => {
    const url = new URL(req.url ?? '/', 'http://localhost');
    const path = url.pathname;
    const method = req.method ?? 'GET';

    if (method === 'OPTIONS') {
      res.writeHead(204, {
        'Access-Control-Allow-Origin': '*',
        'Access-Control-Allow-Headers': '*',
        'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
      });
      res.end();
      return;
    }

    if (method === 'GET' && path === '/health') {
      sendJson(res, 200, { status: 'ok', service: 'payment-mock' });
      return;
    }

    if (method === 'GET' && path === '/') {
      sendHtml(res, SIMULATOR_HTML);
      return;
    }

    if (method === 'GET' && path === '/sandbox/payments') {
      sendJson(res, 200, { payments: store.list(), faults });
      return;
    }

    if (method === 'POST' && path === '/sandbox/faults') {
      const body = await readJsonBody(req);
      faults.forceError500 = Boolean(body.forceError500);
      faults.delayMs = Number(body.delayMs ?? 0);
      sendJson(res, 200, { faults });
      return;
    }

    // Trigger webhook for a sandbox payment (supports async delay_ms for realistic callback simulation)
    const triggerMatch = /^\/sandbox\/payments\/([^/]+)\/trigger$/.exec(path);
    if (method === 'POST' && triggerMatch) {
      const payment = store.get(decodeURIComponent(triggerMatch[1]));
      if (!payment) {
        sendJson(res, 404, { error: 'payment_not_found' });
        return;
      }
      const body = await readJsonBody(req);
      const outcome = (body.outcome as 'succeeded' | 'failed' | 'refunded') ?? 'succeeded';
      const delayMs = Math.max(0, Math.min(15000, Number(body.delay_ms ?? 0)));
      const overrideUrl = typeof body.webhook_url === 'string' ? body.webhook_url : undefined;

      if (delayMs > 0) {
        setTimeout(() => {
          void dispatchWebhook(payment, outcome, overrideUrl);
        }, delayMs);
        sendJson(res, 202, { status: 'scheduled', delay_ms: delayMs, payment_id: payment.id });
        return;
      }

      const result = await dispatchWebhook(payment, outcome, overrideUrl);
      sendJson(res, 200, { payment, webhook: result });
      return;
    }

    // Apply fault injection only to provider API routes
    if (path.startsWith('/stripe/') || path.startsWith('/adyen/')) {
      if (faults.delayMs > 0) {
        await new Promise((r) => setTimeout(r, faults.delayMs));
      }
      if (faults.forceError500) {
        sendJson(res, 500, { error: { message: 'Simulated provider 500 failure' } });
        return;
      }
    }

    // Stripe: POST /stripe/v1/payment_intents
    if (method === 'POST' && path === '/stripe/v1/payment_intents') {
      const body = await readJsonBody(req);
      const metadata = (body.metadata as Record<string, string> | undefined) ?? {};
      const payment = store.create({
        provider: 'stripe',
        orderId: String(metadata.order_id ?? body.order_id ?? 'unknown'),
        amountCents: Number(body.amount ?? 0),
        currency: String(body.currency ?? 'USD'),
        idempotencyKey: req.headers['idempotency-key']?.toString(),
      });
      sendJson(res, 200, {
        id: payment.id,
        object: 'payment_intent',
        amount: payment.amountCents,
        currency: payment.currency.toLowerCase(),
        status: payment.status,
        client_secret: payment.clientSecret,
        sandbox_url: `${config.publicBaseUrl}/?payment_id=${payment.id}`,
      });
      return;
    }

    // Stripe: GET /stripe/v1/payment_intents/:id
    const stripeGet = /^\/stripe\/v1\/payment_intents\/([^/]+)$/.exec(path);
    if (method === 'GET' && stripeGet) {
      const payment = store.get(stripeGet[1]);
      if (!payment) {
        sendJson(res, 404, { error: { message: 'No such payment_intent' } });
        return;
      }
      sendJson(res, 200, {
        id: payment.id,
        object: 'payment_intent',
        amount: payment.amountCents,
        currency: payment.currency.toLowerCase(),
        status: payment.status,
        client_secret: payment.clientSecret,
      });
      return;
    }

    // Stripe: POST /stripe/v1/refunds
    if (method === 'POST' && path === '/stripe/v1/refunds') {
      const body = await readJsonBody(req);
      const payment = store.get(String(body.payment_intent ?? ''));
      if (!payment) {
        sendJson(res, 404, { error: { message: 'No such payment_intent' } });
        return;
      }
      store.updateStatus(payment.id, 'refunded');
      sendJson(res, 200, {
        id: `re_mock_${randomUUID().slice(0, 10)}`,
        payment_intent: payment.id,
        status: 'succeeded',
      });
      return;
    }

    // Adyen: POST /adyen/v71/payments
    if (method === 'POST' && path === '/adyen/v71/payments') {
      const body = await readJsonBody(req);
      const amountObj = (body.amount as { value?: number; currency?: string } | undefined) ?? {};
      const payment = store.create({
        provider: 'adyen',
        orderId: String(body.reference ?? 'unknown'),
        amountCents: Number(amountObj.value ?? 0),
        currency: String(amountObj.currency ?? 'USD'),
        idempotencyKey: req.headers['idempotency-key']?.toString(),
      });
      sendJson(res, 200, {
        pspReference: payment.id,
        resultCode: 'Authorised',
        merchantReference: payment.orderId,
        amount: { value: payment.amountCents, currency: payment.currency },
        action: {
          type: 'redirect',
          url: `${config.publicBaseUrl}/?payment_id=${payment.id}`,
        },
      });
      return;
    }

    // Adyen: POST /adyen/v71/payments/:pspReference/refunds
    const adyenRefund = /^\/adyen\/v71\/payments\/([^/]+)\/refunds$/.exec(path);
    if (method === 'POST' && adyenRefund) {
      const payment = store.get(adyenRefund[1]);
      if (!payment) {
        sendJson(res, 404, { status: 404, message: 'Original pspReference not found' });
        return;
      }
      store.updateStatus(payment.id, 'refunded');
      sendJson(res, 200, {
        pspReference: `adyen_ref_${randomUUID().slice(0, 10)}`,
        status: 'received',
      });
      return;
    }

    sendJson(res, 404, { error: 'not_found' });
  });

  return { server, store, faults };
}
