import { clsx, type ClassValue } from 'clsx';

export const cx = (...v: ClassValue[]): string => clsx(v);
