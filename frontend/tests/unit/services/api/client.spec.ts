import { AxiosError, AxiosHeaders, type InternalAxiosRequestConfig } from 'axios';
import { afterEach, describe, expect, it, vi } from 'vitest';
import {
  apiClient,
  normalizeApiError,
  registerUnauthorizedHandler,
  withIdempotencyKey,
} from '@/services/api/client';
import { FinoraApiError } from '@/types/api';

function makeAxiosError(
  status: number,
  data: unknown,
  headers: Record<string, string> = {},
): AxiosError {
  const config = {
    url: '/transactions',
    method: 'post',
    headers: new AxiosHeaders(),
  } as InternalAxiosRequestConfig;

  return new AxiosError(
    `Request failed with status code ${status}`,
    'ERR_BAD_REQUEST',
    config,
    {},
    {
      status,
      statusText: 'Error',
      headers,
      config,
      data,
    },
  );
}

describe('Finora Typed Axios /api/v1 Client (FIN-P04-S10)', () => {
  afterEach(() => {
    registerUnauthorizedHandler(null);
  });

  it('configures baseURL, credentials, and XSRF token defaults', () => {
    expect(apiClient.defaults.baseURL).toBe('/api/v1');
    expect(apiClient.defaults.withCredentials).toBe(true);
    expect(apiClient.defaults.withXSRFToken).toBe(true);
  });

  it('injects a unique UUID Idempotency-Key header via withIdempotencyKey()', () => {
    const configA = withIdempotencyKey();
    const configB = withIdempotencyKey();

    const keyA = (configA.headers as Record<string, string>)['Idempotency-Key'];
    const keyB = (configB.headers as Record<string, string>)['Idempotency-Key'];

    expect(keyA).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i);
    expect(keyB).not.toBe(keyA);

    const explicit = withIdempotencyKey({ params: { dry_run: true } }, 'custom-idem-123');
    expect((explicit.headers as Record<string, string>)['Idempotency-Key']).toBe('custom-idem-123');
    expect(explicit.params).toEqual({ dry_run: true });
  });

  it('extracts 422 validationErrors bag and request_id into FinoraApiError', () => {
    const axiosErr = makeAxiosError(
      422,
      {
        status: 'error',
        error: {
          code: 'VALIDATION_FAILED',
          message: 'The given data was invalid.',
          details: {
            amount: ['Amount must be greater than 0.0000.'],
            currency: ['Currency must be an ISO 4217 code.'],
          },
        },
        meta: { request_id: 'req-422-abc' },
      },
      { 'x-request-id': 'req-422-header' },
    );

    const normalized = normalizeApiError(axiosErr);
    expect(normalized).toBeInstanceOf(FinoraApiError);
    expect(normalized.httpStatus).toBe(422);
    expect(normalized.code).toBe('VALIDATION_FAILED');
    expect(normalized.requestId).toBe('req-422-abc');
    expect(normalized.isRetryable).toBe(false);
    expect(normalized.validationErrors).toEqual({
      amount: ['Amount must be greater than 0.0000.'],
      currency: ['Currency must be an ISO 4217 code.'],
    });
  });

  it('invokes registered unauthorized handler on 401 responses', () => {
    const onUnauthorized = vi.fn();
    registerUnauthorizedHandler(onUnauthorized);

    const axiosErr = makeAxiosError(
      401,
      {
        status: 'error',
        error: { code: 'UNAUTHENTICATED', message: 'Session expired.' },
      },
      { 'x-request-id': 'req-401-xyz' },
    );

    const normalized = normalizeApiError(axiosErr);
    expect(normalized.httpStatus).toBe(401);
    expect(normalized.code).toBe('UNAUTHENTICATED');
    expect(normalized.requestId).toBe('req-401-xyz');
    expect(onUnauthorized).toHaveBeenCalledTimes(1);
  });

  it('parses Retry-After header on 429 and normalizes network errors as retryable', () => {
    const throttled = normalizeApiError(
      makeAxiosError(
        429,
        { status: 'error', error: { code: 'RATE_LIMITED', message: 'Slow down.' } },
        { 'retry-after': '45' },
      ),
    );
    expect(throttled.httpStatus).toBe(429);
    expect(throttled.retryAfterSeconds).toBe(45);
    expect(throttled.isRetryable).toBe(true);

    const networkErr = new AxiosError('Network Error', 'ERR_NETWORK');
    const normalizedNet = normalizeApiError(networkErr);
    expect(normalizedNet.httpStatus).toBe(0);
    expect(normalizedNet.code).toBe('NETWORK_ERROR');
    expect(normalizedNet.isNetworkError).toBe(true);
    expect(normalizedNet.isRetryable).toBe(true);
  });
});
