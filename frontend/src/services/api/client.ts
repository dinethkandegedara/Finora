import axios, {
  AxiosError,
  type AxiosInstance,
  type AxiosRequestConfig,
  type AxiosResponseHeaders,
  type RawAxiosResponseHeaders,
} from 'axios';
import {
  FinoraApiError,
  type ApiErrorResponse,
  type ValidationErrors,
} from '@/types/api';

type UnauthorizedHandler = () => void;

let unauthorizedHandler: UnauthorizedHandler | null = null;

export function registerUnauthorizedHandler(handler: UnauthorizedHandler | null): void {
  unauthorizedHandler = handler;
}

export function generateIdempotencyKey(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }

  // RFC4122 v4 fallback for environments without crypto.randomUUID
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
    const rand = Math.floor(Math.random() * 16);
    const value = char === 'x' ? rand : (rand & 0x3) | 0x8;
    return value.toString(16);
  });
}

export function withIdempotencyKey<D = unknown>(
  config: AxiosRequestConfig<D> = {},
  explicitKey?: string,
): AxiosRequestConfig<D> {
  const key = explicitKey ?? generateIdempotencyKey();
  return {
    ...config,
    headers: {
      ...(config.headers ?? {}),
      'Idempotency-Key': key,
    },
  };
}

function readHeader(
  headers: RawAxiosResponseHeaders | AxiosResponseHeaders | undefined,
  name: string,
): string | null {
  if (!headers) {
    return null;
  }

  const lower = name.toLowerCase();
  for (const [key, value] of Object.entries(headers)) {
    if (key.toLowerCase() === lower && typeof value === 'string' && value.trim() !== '') {
      return value.trim();
    }
  }
  return null;
}

function extractValidationErrors(payload: unknown): ValidationErrors {
  if (!payload || typeof payload !== 'object') {
    return {};
  }

  const record = payload as Record<string, unknown>;
  const candidates: unknown[] = [];

  if (record.error && typeof record.error === 'object') {
    const errObj = record.error as Record<string, unknown>;
    if (errObj.details && typeof errObj.details === 'object') {
      candidates.push(errObj.details);
    }
  }

  if (record.errors && typeof record.errors === 'object') {
    candidates.push(record.errors);
  }

  for (const candidate of candidates) {
    const bag: ValidationErrors = {};
    for (const [field, messages] of Object.entries(candidate as Record<string, unknown>)) {
      if (Array.isArray(messages)) {
        const stringMessages = messages.filter((m): m is string => typeof m === 'string');
        if (stringMessages.length > 0) {
          bag[field] = stringMessages;
        }
      } else if (typeof messages === 'string') {
        bag[field] = [messages];
      }
    }
    if (Object.keys(bag).length > 0) {
      return bag;
    }
  }

  return {};
}

export function normalizeApiError(error: unknown): FinoraApiError {
  if (error instanceof FinoraApiError) {
    return error;
  }

  if (axios.isAxiosError(error)) {
    const axiosErr = error as AxiosError<Partial<ApiErrorResponse> & { message?: string }>;
    const response = axiosErr.response;

    if (!response) {
      return new FinoraApiError({
        message: 'Unable to reach Finora servers. Please check your connection and try again.',
        httpStatus: 0,
        code: 'NETWORK_ERROR',
        isNetworkError: true,
        cause: error,
      });
    }

    const status = response.status;
    const data = response.data;
    const requestId =
      (typeof data?.meta?.request_id === 'string' ? data.meta.request_id : null) ??
      readHeader(response.headers, 'x-request-id');

    const validationErrors = status === 422 ? extractValidationErrors(data) : {};

    const retryAfterRaw = readHeader(response.headers, 'retry-after');
    const retryAfterSeconds =
      retryAfterRaw && /^\d+$/.test(retryAfterRaw) ? Number.parseInt(retryAfterRaw, 10) : null;

    const defaultCode =
      status === 401
        ? 'UNAUTHENTICATED'
        : status === 403
          ? 'FORBIDDEN'
          : status === 404
            ? 'NOT_FOUND'
            : status === 422
              ? 'VALIDATION_FAILED'
              : status === 429
                ? 'RATE_LIMITED'
                : status >= 500
                  ? 'INTERNAL_ERROR'
                  : 'HTTP_ERROR';

    const code =
      typeof data?.error?.code === 'string' && data.error.code.trim() !== ''
        ? data.error.code
        : defaultCode;

    const message =
      (typeof data?.error?.message === 'string' && data.error.message.trim() !== ''
        ? data.error.message
        : null) ??
      (typeof data?.message === 'string' && data.message.trim() !== '' ? data.message : null) ??
      (status === 429
        ? 'Too many requests. Please wait a moment before trying again.'
        : status >= 500
          ? 'An unexpected server error occurred. Please try again.'
          : 'Request failed.');

    if (status === 401) {
      unauthorizedHandler?.();
    }

    return new FinoraApiError({
      message,
      httpStatus: status,
      code,
      requestId,
      validationErrors,
      isNetworkError: false,
      retryAfterSeconds,
      cause: error,
    });
  }

  return new FinoraApiError({
    message: error instanceof Error ? error.message : 'An unexpected error occurred.',
    httpStatus: 0,
    code: 'UNKNOWN_ERROR',
    cause: error,
  });
}

export function createApiClient(baseURL = '/api/v1'): AxiosInstance {
  const instance = axios.create({
    baseURL,
    withCredentials: true,
    withXSRFToken: true,
    timeout: 30000,
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    },
  });

  instance.interceptors.response.use(
    (response) => response,
    (error: unknown) => Promise.reject(normalizeApiError(error)),
  );

  return instance;
}

export const apiClient: AxiosInstance = createApiClient('/api/v1');

export async function ensureCsrfCookie(): Promise<void> {
  await axios.get('/sanctum/csrf-cookie', {
    withCredentials: true,
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    },
  });
}
