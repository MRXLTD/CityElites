import { t } from '@collabhub/i18n';
import { DateField, TimeField, type DateFieldProps, type TimeFieldProps } from '@collabhub/ui';

const NAMES = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;
/** 1 is Monday. */
export const dayName = (day: number) => t(`about.days.${NAMES[day - 1] ?? 'mon'}`);

/** The kit's fields with our words. */
export function DayField(props: Omit<DateFieldProps, 'wrong' | 'days'>) {
  return <DateField wrong={t('common.dateWrong')} days={[1, 2, 3, 4, 5, 6, 7].map((d) => dayName(d).slice(0, 2))} {...props} />;
}

export function HourField(props: Omit<TimeFieldProps, 'wrong'>) {
  return <TimeField wrong={t('common.timeWrong')} {...props} />;
}
