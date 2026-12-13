export type ValidationErrors = Record<string, string[]>;

export interface ApiMeta {
  request_id: string;
  timestamp?: string;
  [key: string]: unknown;
}

export interface ApiPaginationMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
  from: number | null;
  to: number | null;
}

export interface ApiSuccessResponse<T> {
  success: true;
  data: T;
  meta: ApiMeta;
}

export interface ApiPaginatedResponse<T> {
  success: true;
  data: T[];
  meta: ApiMeta & {
    pagination: ApiPaginationMeta;
  };
}

export interface ApiErrorDetail {
  code: string;
  message: string;
  details?: ValidationErrors | Record<string, unknown> | null;
}

export interface ApiErrorResponse {
  success: false;
  error: ApiErrorDetail;
  meta?: Partial<ApiMeta>;
}

export interface FinoraApiErrorInit {
  message: string;
  httpStatus: number;
  code: string;
  requestId?: string | null;
  validationErrors?: ValidationErrors;
  isNetworkError?: boolean;
  retryAfterSeconds?: number | null;
  cause?: unknown;
}

export class FinoraApiError extends Error {
  public readonly httpStatus: number;
  public readonly code: string;
  public readonly requestId: string | null;
  public readonly validationErrors: ValidationErrors;
  public readonly isNetworkError: boolean;
  public readonly isRetryable: boolean;
  public readonly retryAfterSeconds: number | null;

  public constructor(init: FinoraApiErrorInit) {
    super(init.message);
    this.name = 'FinoraApiError';
    this.httpStatus = init.httpStatus;
    this.code = init.code;
    this.requestId = init.requestId ?? null;
    this.validationErrors = init.validationErrors ?? {};
    this.isNetworkError = init.isNetworkError ?? false;
    this.retryAfterSeconds = init.retryAfterSeconds ?? null;
    this.isRetryable =
      this.isNetworkError ||
      this.httpStatus === 429 ||
      this.httpStatus === 502 ||
      this.httpStatus === 503 ||
      this.httpStatus === 504;
  }
}
