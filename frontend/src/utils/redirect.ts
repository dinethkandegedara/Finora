/**
 * Sanitizes post-login redirect paths to prevent open-redirect vulnerabilities.
 * Only relative internal paths starting with a single "/" are permitted.
 */
export function sanitizeRedirectPath(candidate: unknown, fallback = '/'): string {
  if (typeof candidate !== 'string') {
    return fallback;
  }

  const trimmed = candidate.trim();
  if (!trimmed.startsWith('/') || trimmed.startsWith('//') || trimmed.startsWith('/\\')) {
    return fallback;
  }

  // Reject any embedded protocol scheme or control characters
  if (/[\r\n]/.test(trimmed) || /^\/[a-z][a-z0-9+.-]*:/i.test(trimmed)) {
    return fallback;
  }

  if (trimmed === '/login' || trimmed === '/register') {
    return fallback;
  }

  return trimmed;
}
