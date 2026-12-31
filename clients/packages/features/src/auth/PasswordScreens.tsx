import { t } from '@collabhub/i18n';
import { Banner, Button, CodeInput, TextField, useToast } from '@collabhub/ui';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { errorMessage } from '../errors';
import { useForgotPassword, useResetCode, useResetPassword } from '../session';
import { AuthHeading, AuthPage } from './AuthPage';

function TextLink({ onClick, disabled, children }: { onClick: () => void; disabled?: boolean; children: ReactNode }) {
  return (
    <button type="button" onClick={onClick} disabled={disabled} className="self-center text-sm text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
      {children}
    </button>
  );
}

/** The new password, twice. Saving it signs in, so there is nothing after this. */
function NewPasswordForm({ token, email: known, onDone, onForgot }: { token: string; email: string; onDone: () => void; onForgot: () => void }) {
  const reset = useResetPassword();
  const [email, setEmail] = useState(known);
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const mismatch = confirm.length > 0 && password !== confirm;

  return (
    <form
      className="ch-step-in flex flex-col gap-8"
      onSubmit={(e) => {
        e.preventDefault();
        if (password === confirm) reset.mutate({ token, email, password, password_confirmation: confirm }, { onSuccess: onDone });
      }}
    >
      <AuthHeading title={t('password.resetTitle')}>{known ? t('password.resetSubtitle', { email: known }) : t('password.resetSubtitlePlain')}</AuthHeading>
      {reset.error ? <Banner>{errorMessage(reset.error)}</Banner> : null}
      {known ? (
        // Rides along hidden, so password managers save the password for the right account.
        <input type="email" name="email" autoComplete="username" value={email} readOnly hidden />
      ) : (
        <TextField label={t('auth.email')} type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
      )}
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
        {reset.isPending ? t('auth.signingIn') : t('password.save')}
      </Button>
      <TextLink onClick={onForgot}>{t('password.newLink')}</TextLink>
    </form>
  );
}

/**
 * /password/forgot: the email, then the emailed 6-digit code (as when logging
 * in), then the new password, which signs in. The email's link skips to the
 * last step. Never says whether the email has an account.
 */
export function ForgotPasswordScreen({ onBack, onDone }: { onBack: () => void; onDone: () => void }) {
  const forgot = useForgotPassword();
  const check = useResetCode();
  const toast = useToast();
  const [step, setStep] = useState<'email' | 'code' | 'password'>('email');
  const [email, setEmail] = useState('');
  const [code, setCode] = useState('');
  const [token, setToken] = useState('');
  const [wait, setWait] = useState(0);
  const [wrong, setWrong] = useState(0);

  useEffect(() => {
    if (wait <= 0) return;
    const id = window.setTimeout(() => setWait((w) => w - 1), 1000);
    return () => window.clearTimeout(id);
  }, [wait]);

  const send = (then?: () => void) =>
    forgot.mutate(
      { email },
      {
        onSuccess: (data) => {
          setWait(data.resend_after ?? 30);
          setCode('');
          setStep('code');
          then?.();
        },
      },
    );

  const complete = useCallback(
    (value: string) =>
      check.mutate(
        { email, code: value },
        {
          onSuccess: (data) => {
            setToken(data.token);
            setStep('password');
          },
          onError: () => {
            setWrong((n) => n + 1);
            setCode('');
          },
        },
      ),
    [email, check],
  );

  const startOver = () => {
    check.reset();
    setCode('');
    setStep('email');
  };

  return (
    <AuthPage film="wide">
      {step === 'email' ? (
        <form
          className="flex flex-col gap-8"
          onSubmit={(e) => {
            e.preventDefault();
            send();
          }}
        >
          <AuthHeading title={t('password.forgotTitle')}>{t('password.forgotSubtitle')}</AuthHeading>
          {forgot.error ? <Banner>{errorMessage(forgot.error)}</Banner> : null}
          <TextField label={t('auth.email')} type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
          <Button type="submit" size="lg" disabled={forgot.isPending}>
            {t('password.sendCode')}
          </Button>
          <TextLink onClick={onBack}>{t('password.backToLogin')}</TextLink>
        </form>
      ) : null}

      {step === 'code' ? (
        <div className="ch-step-in flex flex-col gap-8">
          <AuthHeading title={t('auth.codeTitle')}>{t('password.codeSent', { email })}</AuthHeading>
          {check.error || forgot.error ? <Banner>{errorMessage(check.error ?? forgot.error)}</Banner> : null}
          <div className="flex flex-col gap-4">
            <CodeInput
              key={wrong}
              label={t('password.codeLabel')}
              value={code}
              onChange={setCode}
              onComplete={complete}
              disabled={check.isPending}
              invalid={wrong > 0 && code === ''}
              focusOnMount
            />
            <div className="flex justify-center text-center text-sm text-fg-muted" aria-live="polite">
              {check.isPending ? (
                <span className="text-accent">{t('password.checking')}</span>
              ) : wait > 0 ? (
                t('auth.resendIn', { time: `0:${String(wait).padStart(2, '0')}` })
              ) : (
                <TextLink disabled={forgot.isPending} onClick={() => send(() => toast.show(t('auth.resent')))}>
                  {t('auth.resend')}
                </TextLink>
              )}
            </div>
          </div>
          <TextLink onClick={startOver}>{t('auth.otherEmail')}</TextLink>
        </div>
      ) : null}

      {step === 'password' ? <NewPasswordForm token={token} email={email} onDone={onDone} onForgot={startOver} /> : null}
    </AuthPage>
  );
}

/** /password/reset/:token?email= — the link from the reset email. */
export function ResetPasswordScreen({ token, email, onDone, onForgot }: { token: string; email: string; onDone: () => void; onForgot: () => void }) {
  return (
    <AuthPage film="wide">
      <NewPasswordForm token={token} email={email} onDone={onDone} onForgot={onForgot} />
    </AuthPage>
  );
}
