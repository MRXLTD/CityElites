import { createApi, toApiError, type Api, type ApiError } from '@collabhub/api';
import { createContext, useContext, useMemo, type ReactNode } from 'react';
import { refused, shownBrand } from './brand';
import { heardBuild } from './newBuild';
import { closed, reached } from './offline';

export class ApiFailure extends Error {
  constructor(
    public readonly error: ApiError,
    public readonly status: number,
  ) {
    super(error.message);
  }
}

/** Throws a typed failure unless the call returned data. */
export function unwrap<T>(res: { data?: T; error?: unknown; response: Response }): T {
  if (res.error !== undefined || res.data === undefined) {
    throw new ApiFailure(toApiError(res.error, res.response.status), res.response.status);
  }
  return res.data;
}

const ApiContext = createContext<Api | null>(null);

export function ApiProvider({ baseUrl, children }: { baseUrl: string; children: ReactNode }) {
  const api = useMemo(() => createApi({ baseUrl, getBrand: shownBrand, onOtherBrand: refused, onReached: reached, onClosed: closed, onBuild: heardBuild }), [baseUrl]);
  return <ApiContext.Provider value={api}>{children}</ApiContext.Provider>;
}

export function useApi(): Api {
  const api = useContext(ApiContext);
  if (!api) throw new Error('useApi must be used inside <ApiProvider>');
  return api;
}
