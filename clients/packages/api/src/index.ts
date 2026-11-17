import createClient, { type Middleware } from 'openapi-fetch';
import type { paths } from './schema';

export type { paths };

export interface ApiOptions {
  /** For example `/api/v1` on the web, or the full origin in a native shell. */
  baseUrl: string;
  /** Native shells pass a bearer token; the web app relies on its session cookie. */
  getToken?: () => string | null | undefined;
}

/** The one place that talks to the backend. Types come from the generated OpenAPI schema. */
export function createApi({ baseUrl, getToken }: ApiOptions) {
  const client = createClient<paths>({ baseUrl, credentials: 'include', headers: { Accept: 'application/json' } });
  if (getToken) {
    const auth: Middleware = {
      onRequest({ request }) {
        const token = getToken();
        if (token) request.headers.set('Authorization', `Bearer ${token}`);
        return request;
      },
    };
    client.use(auth);
  }
  return client;
}
