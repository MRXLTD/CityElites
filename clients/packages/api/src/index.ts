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
  /** The brand this window shows, for somebody who works for several (header `X-Brand`). */
  getBrand?: () => string | null | undefined;
  /** What was asked for belongs to another of their brands (`other_brand`), or they left the one shown (`brand_gone`). */
  onOtherBrand?: (error: ApiError) => void;
  /** After every request: whether the server answered at all. */
  onReached?: (reached: boolean) => void;
  /** The club is closed for a moment (`Site\Maintenance`): the server has a page of its own for it. */
  onClosed?: () => void;
  /** Which build of the web app the server has now. */
  onBuild?: (build: string) => void;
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
export function createApi({ baseUrl, getToken, csrfUrl = '/sanctum/csrf-cookie', getBrand, onOtherBrand, onReached, onClosed, onBuild }: ApiOptions) {
  const ask = async (request: Request): Promise<Response> => {
    try {
      const response = await fetch(request);
      const closed = response.headers.has('X-Closed');
      onReached?.(closed || ![502, 503, 504].includes(response.status));
      if (closed) onClosed?.();
      const build = response.headers.get('X-Web-Build');
      if (build) onBuild?.(build);
      return response;
    } catch (error) {
      // A page that was left stops its own requests: that says nothing about the server.
      if (!request.signal.aborted) onReached?.(false);
      throw error;
    }
  };
  const client = createClient<paths>({ baseUrl, credentials: 'include', headers: { Accept: 'application/json' }, fetch: ask });

  const auth: Middleware = {
    async onRequest({ request }) {
      const brand = getBrand?.();
      if (brand) request.headers.set('X-Brand', brand);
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
    async onResponse({ response }) {
      if (response.status !== 409 || !onOtherBrand) return;
      const error = toApiError(await response.clone().json().catch(() => null), 409);
      if (error.code === 'other_brand' || error.code === 'brand_gone') onOtherBrand(error);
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
