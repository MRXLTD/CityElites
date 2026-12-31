import { t } from "@collabhub/i18n";
import { Banner, Button, CodeInput, LogoMark, TextField, useToast } from "@collabhub/ui";
import { AuthHeading, AuthPage } from "./AuthPage";
import {
    useCallback,
    useEffect,
    useRef,
    useState,
    type FormEvent,
    type RefObject,
} from "react";
import { Link } from "react-router";
import { errorMessage } from "../errors";
import { useLogin, useLoginWithCode, useSendLoginCode, useStartLogin } from "../session";

type Step = "email" | "choose" | "code" | "password";

/**
 * Whether the browser itself filled the form in when the page opened (desktop
 * browsers do), rather than the member choosing a saved login: that waits for
 * Continue, or the first click anywhere would sign them in.
 */
function useFilledOnLoad(form: RefObject<HTMLFormElement | null>) {
    const filled = useRef(true);
    useEffect(() => {
        const look = () => {
            const field = form.current?.querySelector<HTMLInputElement>("input[type=password]");
            filled.current = !!field && (field.value !== "" || field.matches(":autofill"));
        };
        const once = { capture: true, once: true };
        window.addEventListener("pointerdown", look, once);
        window.addEventListener("keydown", look, once);
        return () => {
            window.removeEventListener("pointerdown", look, once);
            window.removeEventListener("keydown", look, once);
        };
    }, [form]);
    return filled;
}

/**
 * Log in in three steps: the email, then the emailed 6-digit code (it signs
 * in by itself once the last digit is in, and the phone can offer it above
 * the keyboard), or the password instead. The email also carries a one-time
 * sign-in button (LoginLinkScreen). A login the device has saved signs in at
 * the first step, with one look (user decision 2026-12-24).
 */
export function LoginScreen(props: LoginProps) {
    return (
        <AuthPage film>
            {/* The crown alone, above the title, as in the app; on no other page of these. It leads to the home page (user decisions 2026-12-31). */}
            <Link to="/" aria-label={t("notFound.home")} className="tap -m-2 mb-3 inline-flex rounded-control p-2 outline-focus focus-visible:outline-2">
                <LogoMark className="ch-mark-alone" />
            </Link>
            <LoginForm {...props} />
        </AuthPage>
    );
}

interface LoginProps {
    onDone: () => void;
    onForgot?: () => void;
    onAccess?: () => void;
}

/** The three steps without the page around them; `small`: in a window over another page (LoginSheet). */
export function LoginForm({ onDone, onForgot, onAccess, small }: LoginProps & { small?: boolean }) {
    const [step, setStep] = useState<Step>("email");
    const [email, setEmail] = useState("");
    const [code, setCode] = useState("");
    const [password, setPassword] = useState("");
    /** Filled in by the device together with the email, on the first step. */
    const [saved, setSaved] = useState("");
    const [wait, setWait] = useState(0);
    const [wrong, setWrong] = useState(0);
    /** Whether a password can be offered at all (user decision 2026-12-31). */
    const [hasPassword, setHasPassword] = useState(true);
    const start = useStartLogin();
    const send = useSendLoginCode();
    const verify = useLoginWithCode();
    const login = useLogin();
    /** Until the next page is there: the button never goes back to "Log in" on the way (2026-12-30). */
    const entering = login.isPending || login.isSuccess || verify.isPending || verify.isSuccess;
    const toast = useToast();
    const frame = useRef<HTMLDivElement>(null);
    const emailForm = useRef<HTMLFormElement>(null);
    const filledOnLoad = useFilledOnLoad(emailForm);

    // Each step puts the cursor in its field (not on first load: the page title reads first).
    // In the window they have just asked for it; phones wait for a tap, or the keyboard hides half of it.
    const moved = useRef(!!small && window.matchMedia("(pointer: fine)").matches);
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

    /** After the email comes the choice: a code or the password. No code is sent unless asked
     *  for (user decision 2026-12-18), but to somebody without a password, who has no choice. */
    const submitEmail = (e: FormEvent) => {
        e.preventDefault();
        if (saved) return signInWithSaved();
        login.reset();
        send.reset();
        verify.reset();
        start.mutate(
            { email },
            {
                onSuccess: (data) => {
                    setHasPassword(data.password);
                    if (!data.password) {
                        setWait(data.resend_after);
                        setCode("");
                    }
                    setStep(data.password ? "choose" : "code");
                },
            },
        );
    };

    /** Both fields as they stand now: the email may have been filled in a moment after the password. */
    const signInWithSaved = () => {
        if (!emailForm.current || login.isPending) return;
        const data = new FormData(emailForm.current);
        const [address, secret] = [data.get("email"), data.get("password")].map(String);
        if (!address || !secret) return;
        login.mutate(
            { email: address, password: secret },
            // Out of date: the next Continue offers a code or the password.
            { onSuccess: onDone, onError: () => setSaved("") },
        );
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
            <div ref={frame}>
                {step === "email" ? (
                    <form
                        key="email"
                        ref={emailForm}
                        onSubmit={submitEmail}
                        className="ch-step-in flex flex-col gap-8"
                    >
                        <AuthHeading small={small} title={t("auth.title")}>
                            {t("auth.subtitle")}
                        </AuthHeading>
                        {start.error || login.error ? (
                            <Banner>{errorMessage(start.error ?? login.error)}</Banner>
                        ) : null}
                        <div className="relative flex flex-col">
                            <TextField
                                label={t("auth.email")}
                                type="email"
                                name="email"
                                autoComplete="username"
                                required
                                value={email}
                                onChange={(e) => {
                                    // Another address typed: not the saved login any more.
                                    if (Math.abs(e.target.value.length - email.length) === 1) setSaved("");
                                    setEmail(e.target.value);
                                }}
                            />
                            {/* A real field, invisible behind the email until the keyboard reaches it: phones
                                fill in a saved login's email and password together only while the page has
                                both (never hidden, without a size or out of the tab order, or they skip it). */}
                            <TextField
                                label={t("auth.password")}
                                type="password"
                                name="password"
                                autoComplete="current-password"
                                className="pointer-events-none absolute inset-x-0 bottom-0 opacity-0 focus-within:pointer-events-auto focus-within:static focus-within:pt-5 focus-within:opacity-100"
                                value={saved}
                                onChange={(e) => {
                                    const value = e.target.value;
                                    const kind = (e.nativeEvent as InputEvent).inputType;
                                    const filled = saved === "" && value.length > 1 && kind !== "insertFromPaste";
                                    setSaved(value);
                                    if (filled && !filledOnLoad.current) window.setTimeout(signInWithSaved, 200);
                                }}
                            />
                        </div>
                        <Button type="submit" size="lg" disabled={entering || start.isPending}>
                            {entering ? t("auth.signingIn") : t("common.continue")}
                        </Button>
                        {/* Links, not buttons (user decision 2026-12-18): beside Forgot password. */}
                        {onAccess || onForgot ? (
                            <div className="flex items-center justify-between">
                                {onForgot ? (
                                    <button type="button" onClick={onForgot} className={link}>
                                        {t("auth.forgot")}
                                    </button>
                                ) : <span />}
                                {onAccess ? (
                                    <button type="button" onClick={onAccess} className={link}>
                                        {t("auth.requestAccess")}
                                    </button>
                                ) : null}
                            </div>
                        ) : null}
                    </form>
                ) : null}

                {step === "choose" ? (
                    <div key="choose" className="ch-step-in flex flex-col gap-8">
                        <AuthHeading small={small} title={t("auth.chooseTitle")}>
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
                        <AuthHeading small={small} title={t("auth.codeTitle")}>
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
                                disabled={entering}
                                invalid={wrong > 0 && code === ""}
                                focusOnMount
                            />
                            <p
                                className="text-center text-sm text-fg-muted"
                                aria-live="polite"
                            >
                                {entering ? (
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
                        {hasPassword ? (
                            <Button
                                variant="secondary"
                                size="lg"
                                arrow={false}
                                onClick={() => setStep("password")}
                            >
                                {t("auth.withPassword")}
                            </Button>
                        ) : null}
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
                        <AuthHeading small={small} title={t("auth.passwordTitle")}>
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
                            disabled={entering}
                        >
                            {entering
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
    );
}
