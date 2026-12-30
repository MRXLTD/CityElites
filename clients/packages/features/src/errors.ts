import { onlineManager } from '@tanstack/react-query';
import { toApiError, type ApiError } from '@collabhub/api';
import { en, t, type MessageKey } from '@collabhub/i18n';
import { ApiFailure } from './api';

/** Turns any API failure into words the person can act on. */
export function errorMessage(error: unknown, status?: number): string {
  if (!(error instanceof ApiFailure) && !onlineManager.isOnline()) return t('errors.offline');
  const e: ApiError = error instanceof ApiFailure ? error.error : toApiError(error, status);
  // The server knows the plan's name and how many it includes.
  if (e.code === 'validation' || e.code === 'plan_limit') return e.message;
  const why = typeof e.context?.why === 'string' ? e.context.why : undefined;
  for (const code of [why, e.code]) {
    if (code && code in en.errors) return t(`errors.${code}` as MessageKey);
  }
  return t('errors.unknown');
}

/** Refused because of what the brand's plan includes. */
export const isPlanLimit = (error: unknown): boolean => error instanceof ApiFailure && error.error.code === 'plan_limit';

/** The first validation message for one field, if the API returned one. */
export function fieldError(error: unknown, key: string): string | undefined {
  const ctx = (error as { error?: { context?: { errors?: Record<string, string[]> } } } | null)?.error?.context?.errors;
  return ctx?.[key]?.[0];
}
