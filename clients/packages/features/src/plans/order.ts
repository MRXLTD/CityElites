import type { Plan } from './queries';

/**
 * One order for all plans, so that a feature stands on the same line in each: what every plan has
 * first, what only the largest has last. What a plan leaves out is at its foot (user decision 2026-12-31).
 */
export function inOneOrder<P extends { features: Plan['features'] }>(plans: readonly P[]): P[] {
  const having = (key: string) => plans.filter((p) => p.features.some((f) => f.key === key && f.included)).length;
  return plans.map((p) => ({ ...p, features: [...p.features].sort((a, b) => having(b.key) - having(a.key)) }));
}
