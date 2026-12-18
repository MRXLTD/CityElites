import { t } from "@collabhub/i18n";
import { Banner, Button, CodeInput, TextField, useToast } from "@collabhub/ui";
import { AuthHeading, AuthPage } from "./AuthPage";
import {
    useCallback,
    useEffect,
    useRef,
    useState,
    type FormEvent,
} from "react";
import { errorMessage } from "../errors";
import { useLogin, useLoginWithCode, useSendLoginCode } from "../session";

type Step = "email" | "choose" | "code" | "password";

/**
 * Log in in three steps: the email, then the emailed 6-digit code (it signs
 * in by itself once the last digit is in, and the phone can offer it above
 * the keyboard), or the password instead. The email also carries a one-time
 * sign-in button (LoginLinkScreen).
 */
export function LoginScreen({
    onDone,
    onJoin,
    onForgot,
    onActivate,
}: {
    onDone: () => void;
    onJoin?: () => void;
    onForgot?: () => void;
    onActivate?: () => void;
}) {
    const [step, setStep] = useState<Step>("email");
    const [email, setEmail] = useState("");
    const [code, setCode] = useState("");
    const [password, setPassword] = useState("");
    const [wait, setWait] = useState(0);
    const [wrong, setWrong] = useState(0);
    const send = useSendLoginCode();
    const verify = useLoginWithCode();
    const login = useLogin();
    const toast = useToast();
    const frame = useRef<HTMLDivElement>(null);

    // Each step puts the cursor in its field (not on first load: the page title reads first).
    const moved = useRef(false);
    useEffect(() => {
        if (moved.current && step !== "code")
            frame.current
                ?.querySelector<HTMLInputElement>("input:not([hidden])")
                ?.focus();
        moved.current = true;
    }, [step]);

    useEffect(() => {
        if (wait <= 0) return;
        const id = window.setTimeout(() => setWait((w) => w - 1), 1000);
        return () => window.clearTimeout(id);
    }, [wait]);

    const sendCode = (then?: () => void) =>
        send.mutate(
            { email },
            {
                onSuccess: (data) => {
                    setWait(data.resend_after ?? 30);
                    setCode("");
                    setStep("code");
                    then?.();
                },
            },
        );

    /** After the email comes the choice: a code or the password. No code is
     *  sent unless asked for (user decision 2026-12-18). */
    const submitEmail = (e: FormEvent) => {
        e.preventDefault();
        setStep("choose");
    };

    const complete = useCallback(
        (value: string) =>
            verify.mutate(
                { email, code: value },
                {
                    onSuccess: onDone,
                    onError: () => {
                        setWrong((n) => n + 1);
                        setCode("");
                    },
                },
            ),
        [email, verify, onDone],
    );

    const submitPassword = (e: FormEvent) => {
        e.preventDefault();
        login.mutate({ email, password }, { onSuccess: onDone });
    };

    const link =
        "text-sm text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2";

    return (
        <AuthPage>
            <div ref={frame}>
                {step === "email" ? (
                    <form
                        key="email"
                        onSubmit={submitEmail}
                        className="ch-step-in flex flex-col gap-8"
                    >
                        <AuthHeading title={t("auth.title")}>
                            {t("auth.subtitle")}
                        </AuthHeading>
                        {send.error ? (
                            <Banner>{errorMessage(send.error)}</Banner>
                        ) : null}
                        <TextField
                            label={t("auth.email")}
                            type="email"
                            autoComplete="email"
                            required
                            value={email}
                            onChange={(e) => setEmail(e.target.value)}
                        />
                        <Button type="submit" size="lg">
                            {t("common.continue")}
                        </Button>
                        {/* Links, not buttons (user decision 2026-12-18): beside Forgot password. */}
                        {onActivate || onForgot ? (
                            <div className="flex items-center justify-between">
                                {onActivate ? (
                                    <button type="button" onClick={onActivate} className={link}>
                                        {t("auth.activateCard")}
                                    </button>
                                ) : <span />}
                                {onForgot ? (
                                    <button type="button" onClick={onForgot} className={link}>
                                        {t("auth.forgot")}
                                    </button>
                                ) : null}
                            </div>
                        ) : null}
                        {onJoin ? (
                            <p className="text-sm text-fg-muted">
                                {t("auth.newHere")}{" "}
                                <button
                                    type="button"
                                    onClick={onJoin}
                                    className={link}
                                >
                                    {t("auth.requestMembership")}
                                </button>
                            </p>
                        ) : null}
                    </form>
                ) : null}

                {step === "choose" ? (
                    <div key="choose" className="ch-step-in flex flex-col gap-8">
                        <AuthHeading title={t("auth.chooseTitle")}>
                            {t("auth.loggingInAs", { email })}
                        </AuthHeading>
                        {send.error ? (
                            <Banner>{errorMessage(send.error)}</Banner>
                        ) : null}
                        <div className="flex flex-col gap-3">
                            <Button
                                size="lg"
                                disabled={send.isPending}
                                onClick={() => sendCode()}
                            >
                                {t("auth.receiveCode")}
                            </Button>
                            <Button
                                variant="secondary"
                                size="lg"
                                arrow={false}
                                onClick={() => setStep("password")}
                            >
                                {t("auth.withPassword")}
                            </Button>
                        </div>
                        <button
                            type="button"
                            className={`${link} self-center`}
                            onClick={() => setStep("email")}
                        >
                            {t("auth.otherEmail")}
                        </button>
                    </div>
                ) : null}

                {step === "code" ? (
                    <div key="code" className="ch-step-in flex flex-col gap-8">
                        <AuthHeading title={t("auth.codeTitle")}>
                            {t("auth.codeSent", { email })}
                        </AuthHeading>
                        {verify.error ? (
                            <Banner>{errorMessage(verify.error)}</Banner>
                        ) : null}
                        <div className="flex flex-col gap-4">
                            <CodeInput
                                key={wrong}
                                label={t("auth.codeLabel")}
                                value={code}
                                onChange={setCode}
                                onComplete={complete}
                                disabled={verify.isPending}
                                invalid={wrong > 0 && code === ""}
                                focusOnMount
                            />
                            <p
                                className="text-center text-sm text-fg-muted"
                                aria-live="polite"
                            >
                                {verify.isPending ? (
                                    <span className="text-accent">
                                        {t("auth.signingIn")}
                                    </span>
                                ) : wait > 0 ? (
                                    t("auth.resendIn", {
                                        time: `0:${String(wait).padStart(2, "0")}`,
                                    })
                                ) : (
                                    <button
                                        type="button"
                                        className={link}
                                        disabled={send.isPending}
                                        onClick={() =>
                                            sendCode(() =>
                                                toast.show(t("auth.resent")),
                                            )
                                        }
                                    >
                                        {t("auth.resend")}
                                    </button>
                                )}
                            </p>
                        </div>
                        <Button
                            variant="secondary"
                            size="lg"
                            arrow={false}
                            onClick={() => setStep("password")}
                        >
                            {t("auth.withPassword")}
                        </Button>
                        <button
                            type="button"
                            className={`${link} self-center`}
                            onClick={() => setStep("email")}
                        >
                            {t("auth.otherEmail")}
                        </button>
                    </div>
                ) : null}

                {step === "password" ? (
                    <form
                        key="password"
                        onSubmit={submitPassword}
                        className="ch-step-in flex flex-col gap-8"
                    >
                        <AuthHeading title={t("auth.passwordTitle")}>
                            {t("auth.loggingInAs", { email })}
                        </AuthHeading>
                        {login.error ? (
                            <Banner>{errorMessage(login.error)}</Banner>
                        ) : null}
                        <TextField
                            label={t("auth.password")}
                            type="password"
                            autoComplete="current-password"
                            required
                            value={password}
                            onChange={(e) => {
                                const value = e.target.value;
                                // A saved password arrives whole (typing adds one character at a
                                // time): log in at once, no separate tap (user decision 2026-12-18).
                                const kind = (e.nativeEvent as InputEvent).inputType;
                                const filled = password === "" && value.length > 1 && kind !== "insertFromPaste";
                                setPassword(value);
                                if (filled && !login.isPending)
                                    login.mutate({ email, password: value }, { onSuccess: onDone });
                            }}
                        />
                        {/* The email rides along hidden, so password managers match the account. */}
                        <input
                            type="email"
                            name="email"
                            autoComplete="username"
                            value={email}
                            readOnly
                            hidden
                        />
                        <Button
                            type="submit"
                            size="lg"
                            disabled={login.isPending}
                        >
                            {login.isPending
                                ? t("auth.signingIn")
                                : t("auth.submit")}
                        </Button>
                        <div className="flex items-center justify-between">
                            <button
                                type="button"
                                className={link}
                                disabled={send.isPending}
                                onClick={() =>
                                    wait > 0 ? setStep("code") : sendCode()
                                }
                            >
                                {t("auth.emailCode")}
                            </button>
                            {onForgot ? (
                                <button
                                    type="button"
                                    onClick={onForgot}
                                    className={link}
                                >
                                    {t("auth.forgot")}
                                </button>
                            ) : null}
                        </div>
                    </form>
                ) : null}
            </div>
        </AuthPage>
    );
}
