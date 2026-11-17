import createClient, { type Middleware } from 'openapi-fetch';
import type { components, paths } from './schema';

export type { components, paths };

export interface ApiOptions {
  /** For example `/api/v1` on the web, or the full origin in a native shell. */
  baseUrl: string;
  /** Native shells pass a bearer token; the web app relies on its session cookie. */
  getToken?: () => string | null | undefined;
  /** Where Sanctum issues its CSRF cookie (web only). */
  csrfUrl?: string;
}

/** The error body every rule violation uses, see `bootstrap/app.php`. */
export interface ApiError {
  code: string;
  message: string;
  context?: Record<string, unknown>;
}

const readCookie = (name: string): string | null => {
  const m = document.cookie.split('; ').find((c) => c.startsWith(`${name}=`));
  return m ? decodeURIComponent(m.slice(name.length + 1)) : null;
};

/** The one place that talks to the backend. Types come from the generated OpenAPI schema. */
export function createApi({ baseUrl, getToken, csrfUrl = '/sanctum/csrf-cookie' }: ApiOptions) {
  const client = createClient<paths>({ baseUrl, credentials: 'include', headers: { Accept: 'application/json' } });

  const auth: Middleware = {
    async onRequest({ request }) {
      const token = getToken?.();
      if (token) {
        request.headers.set('Authorization', `Bearer ${token}`);
        return request;
      }
      // Cookie session: unsafe methods need Sanctum's CSRF token.
      if (!['GET', 'HEAD', 'OPTIONS'].includes(request.method)) {
        if (!readCookie('XSRF-TOKEN')) await fetch(csrfUrl, { credentials: 'include' });
        const xsrf = readCookie('XSRF-TOKEN');
        if (xsrf) request.headers.set('X-XSRF-TOKEN', xsrf);
      }
      return request;
    },
  };
  client.use(auth);
  return client;
}

export type Api = ReturnType<typeof createApi>;

/** Pulls the `{error: {...}}` body out of a failed response, if there is one. */
export function toApiError(error: unknown, status?: number): ApiError {
  const e = (error as { error?: ApiError } | undefined)?.error;
  if (e && typeof e.code === 'string') return e;
  // Laravel validation failure: {message, errors: {field: [messages]}}
  const v = error as { message?: string; errors?: Record<string, string[]> } | undefined;
  if (v?.errors) {
    const first = Object.values(v.errors)[0]?.[0] ?? v.message ?? 'Please check the form.';
    return { code: 'validation', message: first, context: { errors: v.errors } };
  }
  if (status === 401) return { code: 'unauthenticated', message: 'Please sign in.' };
  if (status === 429) return { code: 'too_many_attempts', message: 'Too many attempts.' };
  return { code: 'unknown', message: 'Something went wrong.' };
}
