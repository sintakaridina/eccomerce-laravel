import { randomBytes, randomUUID } from 'node:crypto';

export type Provider = 'stripe' | 'adyen';
export type PaymentStatus = 'requires_action' | 'initiated' | 'succeeded' | 'failed' | 'refunded';

export interface SandboxPayment {
  id: string;
  provider: Provider;
  orderId: string;
  amountCents: number;
  currency: string;
  status: PaymentStatus;
  clientSecret?: string;
  idempotencyKey?: string;
  createdAt: string;
  updatedAt: string;
  webhooksSent: Array<{
    eventId: string;
    eventType: string;
    targetUrl: string;
    httpStatus: number;
    sentAt: string;
  }>;
}

export class PaymentStore {
  private readonly payments = new Map<string, SandboxPayment>();
  private readonly byIdempotency = new Map<string, string>();

  create(input: {
    provider: Provider;
    orderId: string;
    amountCents: number;
    currency: string;
    idempotencyKey?: string;
  }): SandboxPayment {
    if (input.idempotencyKey) {
      const existingId = this.byIdempotency.get(`${input.provider}:${input.idempotencyKey}`);
      if (existingId) {
        const existing = this.payments.get(existingId);
        if (existing) return existing;
      }
    }

    const prefix = input.provider === 'stripe' ? 'pi_mock_' : 'adyen_psp_';
    const id = `${prefix}${randomBytes(10).toString('hex')}`;
    const now = new Date().toISOString();

    const record: SandboxPayment = {
      id,
      provider: input.provider,
      orderId: input.orderId,
      amountCents: input.amountCents,
      currency: input.currency.toUpperCase(),
      status: 'requires_action',
      clientSecret: input.provider === 'stripe' ? `${id}_secret_${randomUUID().slice(0, 12)}` : undefined,
      idempotencyKey: input.idempotencyKey,
      createdAt: now,
      updatedAt: now,
      webhooksSent: [],
    };

    this.payments.set(id, record);
    if (input.idempotencyKey) {
      this.byIdempotency.set(`${input.provider}:${input.idempotencyKey}`, id);
    }
    return record;
  }

  get(id: string): SandboxPayment | undefined {
    return this.payments.get(id);
  }

  list(): SandboxPayment[] {
    return Array.from(this.payments.values()).sort((a, b) =>
      b.createdAt.localeCompare(a.createdAt),
    );
  }

  updateStatus(id: string, status: PaymentStatus): SandboxPayment | undefined {
    const rec = this.payments.get(id);
    if (!rec) return undefined;
    rec.status = status;
    rec.updatedAt = new Date().toISOString();
    return rec;
  }
}
