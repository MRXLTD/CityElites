import { t } from '@collabhub/i18n';
import { Banner, Button, TextField } from '@collabhub/ui';
import { AuthHeading, AuthPage } from './AuthPage';
import { useState, type FormEvent, type ReactNode } from 'react';
import { errorMessage } from '../errors';
import { useForgotPassword, useResetPassword } from '../session';

function AuthFrame({ title, subtitle, children, onSubmit }: { title: string; subtitle: string; children: ReactNode; onSubmit: (e: FormEvent) => void }) {
  return (
    <AuthPage>
      <form onSubmit={onSubmit} className="flex flex-col gap-8">
        <AuthHeading title={title}>{subtitle}</AuthHeading>
        {children}
      </form>
    </AuthPage>
  );
}

function TextLink({ onClick, children }: { onClick: () => void; children: ReactNode }) {
  return (
    <button type="button" onClick={onClick} className="self-start text-sm text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
      {children}
    </button>
  );
}

/** /password/forgot — asks for a reset link. Never says whether the email has an account. */
export function ForgotPasswordScreen({ onBack }: { onBack: () => void }) {
  const forgot = useForgotPassword();
  const [email, setEmail] = useState('');

  return (
    <AuthFrame
      title={t('password.forgotTitle')}
      subtitle={t('password.forgotSubtitle')}
      onSubmit={(e) => {
        e.preventDefault();
        forgot.mutate({ email });
      }}
    >
      {forgot.isSuccess ? <Banner tone="positive">{t('password.sent', { email })}</Banner> : null}
      {forgot.error ? <Banner>{errorMessage(forgot.error)}</Banner> : null}
      <TextField label={t('auth.email')} type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
      <Button type="submit" size="lg" disabled={forgot.isPending}>
        {t('password.sendLink')}
      </Button>
      <TextLink onClick={onBack}>{t('password.backToLogin')}</TextLink>
    </AuthFrame>
  );
}

/** /password/reset/:token?email= — the link from the reset email. */
export function ResetPasswordScreen({ token, email: initialEmail, onDone, onForgot }: { token: string; email: string; onDone: () => void; onForgot: () => void }) {
  const reset = useResetPassword();
  const [email, setEmail] = useState(initialEmail);
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const mismatch = confirm.length > 0 && password !== confirm;

  if (reset.isSuccess) {
    return (
      <AuthFrame title={t('password.doneTitle')} subtitle={t('password.doneSubtitle')} onSubmit={(e) => { e.preventDefault(); onDone(); }}>
        <Button type="submit" size="lg">{t('auth.submit')}</Button>
      </AuthFrame>
    );
  }

  return (
    <AuthFrame
      title={t('password.resetTitle')}
      subtitle={t('password.resetSubtitle')}
      onSubmit={(e) => {
        e.preventDefault();
        if (!mismatch) reset.mutate({ token, email, password, password_confirmation: confirm });
      }}
    >
      {reset.error ? <Banner>{errorMessage(reset.error)}</Banner> : null}
      <TextField label={t('auth.email')} type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
      <TextField label={t('password.new')} type="password" autoComplete="new-password" required value={password} onChange={(e) => setPassword(e.target.value)} />
      <TextField
        label={t('password.confirm')}
        type="password"
        autoComplete="new-password"
        required
        value={confirm}
        onChange={(e) => setConfirm(e.target.value)}
        error={mismatch ? t('password.mismatch') : undefined}
      />
      <Button type="submit" size="lg" disabled={reset.isPending || mismatch}>
        {t('password.save')}
      </Button>
      <TextLink onClick={onForgot}>{t('password.newLink')}</TextLink>
    </AuthFrame>
  );
}
