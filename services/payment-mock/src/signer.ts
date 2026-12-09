import { createHmac, timingSafeEqual } from 'node:crypto';

export function signStripePayload(payload: string, secret: string, timestamp?: number): string {
  const ts = timestamp ?? Math.floor(Date.now() / 1000);
  const signedPayload = `${ts}.${payload}`;
  const sig = createHmac('sha256', secret).update(signedPayload, 'utf8').digest('hex');
  return `t=${ts},v1=${sig}`;
}

export function verifyStripeSignature(payload: string, header: string, secret: string): boolean {
  const parts = Object.fromEntries(
    header.split(',').map((kv) => {
      const [k, v] = kv.split('=');
      return [k?.trim(), v?.trim()];
    }),
  );
  if (!parts.t || !parts.v1) return false;
  const expected = createHmac('sha256', secret)
    .update(`${parts.t}.${payload}`, 'utf8')
    .digest('hex');
  const a = Buffer.from(parts.v1, 'utf8');
  const b = Buffer.from(expected, 'utf8');
  return a.length === b.length && timingSafeEqual(a, b);
}

export interface AdyenHmacFields {
  pspReference: string;
  originalReference: string;
  merchantAccountCode: string;
  merchantReference: string;
  value: number;
  currency: string;
  eventCode: string;
  success: string;
}

export function signAdyenNotification(fields: AdyenHmacFields, hexOrPlainSecret: string): string {
  const escapeVal = (v: string | number): string =>
    String(v).replace(/\\/g, '\\\\').replace(/:/g, '\\:');

  const signingString = [
    fields.pspReference,
    fields.originalReference,
    fields.merchantAccountCode,
    fields.merchantReference,
    fields.value,
    fields.currency,
    fields.eventCode,
    fields.success,
  ]
    .map(escapeVal)
    .join(':');

  return createHmac('sha256', hexOrPlainSecret)
    .update(signingString, 'utf8')
    .digest('base64');
}
