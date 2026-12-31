import DesignSystem
import SwiftUI
import UIKit

/// Log in in steps, as on the web: the email, then a choice ("Receive a code"
/// or "Log in with password"; no code is sent unless asked for), then the emailed 6-digit
/// code (the keyboard offers it from Mail or Messages; it signs in by itself
/// once the last digit is in), or the password instead. The email's button
/// opens the app and signs in (`Session.open`). A saved login from AutoFill
/// signs in at once, with one look (user decision 2026-12-24). On the film; no app name.
/// Request access leads to a card to activate and to joining (`AccessScreen`).
struct LoginScreen: View {
    private enum Field { case email, password }
    enum Step: String { case email, choose, code, password }

    @Environment(Session.self) private var session
    @Environment(\.theme) private var appTheme
    /// The login is always dark (it sits on a dark film).
    private var theme: Theme { appTheme.dark }
    @State private var path: [AuthRoute] = LaunchOptions.authRoute.map { [$0] } ?? []
    @State private var step: Step = LaunchOptions.loginStep
    @State private var email = LaunchOptions.loginStep == .email ? "" : "mia@example.com"
    @State private var code = ""
    @State private var shakes = 0
    @State private var password = ""
    /// The password iOS fills in together with a saved login's email.
    @State private var savedPassword = ""
    @State private var showsPassword = false
    /// Whether a password can be offered at all (user decision 2026-12-31).
    @State private var hasPassword = true
    @State private var wait = 0
    @FocusState private var focus: Field?

    var body: some View {
        // Always dark: the login sits on a dark film whatever the appearance.
        content
            .environment(\.theme, theme)
            .environment(\.colorScheme, .dark)
    }

    private var content: some View {
        NavigationStack(path: $path) {
            form
                .navigationDestination(for: AuthRoute.self) { route in
                    switch route {
                    case .forgot: ForgotPasswordScreen()
                    case .activate: ActivateCardScreen()
                    case .access: AccessScreen(open: open, toLogin: { path = [] })
                    case .creator: JoinScreen(isBrand: false) { path = [] }
                    case .brand: JoinScreen(isBrand: true) { path = [] }
                    }
                }
        }
    }

    private var form: some View {
        LoginPage(step: step) {
            switch step {
            case .email: emailStep
            case .choose: chooseStep
            case .code: codeStep
            case .password: passwordStep
            }
        }
        .toolbar(.hidden, for: .navigationBar)
        // iOS gives a page its keyboard back when somebody returns to it, but the form then stays
        // under it (user report 2026-12-31): the login always comes back whole.
        .onChange(of: path) { if path.isEmpty { closeKeyboard() } }
        // The welcome email's button: on to the card.
        .onAppear { if session.activation != nil { path = [.activate] } }
        .onChange(of: session.activation) { if session.activation != nil, path != [.activate] { path = [.activate] } }
        .task(id: wait) {
            guard wait > 0 else { return }
            try? await Task.sleep(for: .seconds(1))
            wait -= 1
        }
    }

    private func open(_ route: AuthRoute) {
        closeKeyboard()
        path.append(route)
    }

    private func closeKeyboard() {
        focus = nil
        // The hidden field for a saved password too, which `focus` doesn't know.
        UIApplication.shared.sendAction(#selector(UIResponder.resignFirstResponder), to: nil, from: nil, for: nil)
    }

    // MARK: Steps

    private var emailStep: some View {
        VStack(alignment: .leading, spacing: 28) {
            heading(tr("Welcome"), tr("Enter your email to log in."))
            VStack(spacing: 20) {
                FilledField(tr("Email")) {
                    TextField("", text: $email)
                        .textContentType(.username)
                        .keyboardType(.emailAddress)
                        .textInputAutocapitalization(.never)
                        .autocorrectionDisabled()
                        .submitLabel(.continue)
                        .focused($focus, equals: .email)
                        .onSubmit(chooseHow)
                }
                .background(alignment: .bottom) { savedPasswordField }
                if let error = session.loginError {
                    FormMessage(error)
                }
            }
            VStack(spacing: 16) {
                primary(tr("Continue"), enabled: validEmail, action: chooseHow)
                // Links, not buttons (user decision 2026-12-18): beside Forgot password.
                HStack {
                    Button(tr("Forgot password?")) { open(.forgot) }
                    Spacer()
                    Button(tr("Request access")) { open(.access) }
                }
                .buttonStyle(.plain)
                .font(.subheadline)
                .foregroundStyle(theme.accent)
            }
        }
    }

    /// Nothing to see, and nothing to type in: iOS fills in a saved login's
    /// email and password together only while the page has a field for both.
    /// Without it one look fills the email and the password needs a second one.
    private var savedPasswordField: some View {
        SecureField("", text: $savedPassword)
            .textContentType(.password)
            .foregroundStyle(.clear)
            .tint(.clear)
            .frame(height: 20)
            .padding(.horizontal, 16)
            .accessibilityHidden(true)
            // It arrives whole; typing would add one character at a time.
            .onChange(of: savedPassword) { old, new in
                if old.isEmpty && new.count > 1 { useSavedLogin() }
            }
    }

    /// After the email: a code or the password. No code is sent unless asked
    /// for (user decision 2026-12-18), but to somebody without a password, who has no choice.
    private var chooseStep: some View {
        VStack(alignment: .leading, spacing: 28) {
            heading(tr("How would you like to log in?"), tr("Logging in as \(email)."))
            if let error = session.loginError {
                FormMessage(error)
            }
            VStack(spacing: 12) {
                primary(tr("Receive a code"), enabled: true, action: sendCode)
                Button(tr("Log in with password")) { go(.password) }
                    .buttonStyle(.secondary)
                    .disabled(session.isWorking)
            }
            Button(tr("Use a different email")) { go(.email) }
                .font(.subheadline)
                .foregroundStyle(theme.accent)
                .frame(maxWidth: .infinity)
        }
    }

    private var codeStep: some View {
        VStack(alignment: .leading, spacing: 28) {
            heading(tr("Check your email"), tr("We sent a 6-digit code to \(email). It works for 10 minutes."))
            VStack(spacing: 16) {
                CodeField(code: $code, shakes: shakes, disabled: session.isWorking, onComplete: verify)
                if let error = session.loginError {
                    FormMessage(error)
                }
                Group {
                    if session.isWorking {
                        Text(tr("Logging in…")).foregroundStyle(theme.accent)
                    } else if wait > 0 {
                        Text(tr("Send a new code in 0:\(String(format: "%02d", wait))")).foregroundStyle(theme.fgMuted)
                    } else {
                        Button(tr("Send a new code"), action: sendCode).foregroundStyle(theme.accent)
                    }
                }
                .font(.subheadline)
                .frame(maxWidth: .infinity)
            }
            VStack(spacing: 16) {
                if hasPassword {
                    Button(tr("Log in with password")) { go(.password) }
                        .buttonStyle(.secondary)
                }
                Button(tr("Use a different email")) { go(.email) }
                    .font(.subheadline)
                    .foregroundStyle(theme.accent)
            }
        }
    }

    private var passwordStep: some View {
        VStack(alignment: .leading, spacing: 28) {
            heading(tr("Enter your password"), tr("Logging in as \(email)."))
            VStack(spacing: 20) {
                FilledField(tr("Password")) {
                    // No autocorrect, capitals or smart punctuation: iOS must
                    // send the password exactly as typed (a ' must not become ’).
                    HStack(spacing: 8) {
                        Group {
                            if showsPassword {
                                TextField("", text: $password)
                            } else {
                                SecureField("", text: $password)
                            }
                        }
                        .textContentType(.password)
                        .textInputAutocapitalization(.never)
                        .autocorrectionDisabled()
                        .submitLabel(.go)
                        .focused($focus, equals: .password)
                        .onSubmit(submitPassword)
                        // A saved password arrives whole (typing adds one character at a
                        // time): log in at once, no separate tap (user decision 2026-12-18).
                        .onChange(of: password) { old, new in
                            if old.isEmpty && new.count > 1 { submitPassword() }
                        }
                        Button {
                            showsPassword.toggle()
                        } label: {
                            Image(systemName: showsPassword ? "eye.slash" : "eye")
                                .foregroundStyle(theme.fgMuted)
                                .frame(width: 44, height: 44)
                        }
                        .accessibilityLabel(showsPassword ? tr("Hide password") : tr("Show password"))
                    }
                }
                if let error = session.loginError {
                    FormMessage(error)
                }
            }
            VStack(spacing: 16) {
                primary(tr("Log in"), enabled: !password.isEmpty, action: submitPassword)
                HStack {
                    Button(tr("Email me a code")) { wait > 0 ? go(.code) : sendCode() }
                    Spacer()
                    Button(tr("Forgot password?")) { open(.forgot) }
                }
                .font(.subheadline)
                .foregroundStyle(theme.accent)
            }
        }
    }

    // MARK: Parts

    private func heading(_ title: String, _ lead: String) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            LogoMark(crown: theme.action, bar: theme.fg)
                .frame(height: 30)
                .padding(.bottom, 4)
            LoginHeading(title: title, lead: lead)
        }
    }

    private func primary(_ title: String, enabled: Bool, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            if session.isWorking {
                ProgressView().tint(theme.actionFg)
            } else {
                Text(title)
            }
        }
        .buttonStyle(.primary)
        .disabled(!enabled || session.isWorking)
    }

    // MARK: Actions

    private var validEmail: Bool { email.contains("@") && email.contains(".") }

    private func go(_ next: Step) {
        session.loginError = nil
        step = next
        savedPassword = ""
        focus = next == .password ? .password : nil
        guard next == .email else { return }
        email = ""
        // Not before the form has slid in: iOS picks the fields a saved login goes into as the
        // keyboard opens, and filled in nothing at all (user report 2026-12-31).
        Task {
            try? await Task.sleep(for: .milliseconds(500))
            if step == .email, path.isEmpty, focus == nil { focus = .email }
        }
    }

    private func chooseHow() {
        guard validEmail, !session.isWorking else { return }
        Task {
            guard let start = await session.startLogin(email: email) else { return }
            hasPassword = start.password
            if start.password { return go(.choose) }
            wait = start.resendAfter ?? 30
            code = ""
            go(.code)
        }
    }

    private func sendCode() {
        guard validEmail, !session.isWorking else { return }
        focus = nil
        Task {
            if let seconds = await session.requestCode(email: email) {
                wait = seconds
                code = ""
                go(.code)
            }
        }
    }

    private func verify(_ value: String) {
        Task {
            if await !session.logIn(email: email, code: value) {
                code = ""
                shakes += 1
            }
        }
    }

    private func useSavedLogin() {
        Task {
            // iOS fills one field after the other: wait for both.
            try? await Task.sleep(for: .milliseconds(300))
            let saved = savedPassword
            savedPassword = ""
            guard step == .email, validEmail, !saved.isEmpty, !session.isWorking else { return }
            focus = nil
            await session.logIn(email: email, password: saved)
        }
    }

    private func submitPassword() {
        guard !password.isEmpty, !session.isWorking else { return }
        focus = nil
        Task { await session.logIn(email: email, password: password) }
    }
}

/// The frame of the login, of the welcome and of every page that stands alone: the title and
/// the step sit at the bottom left, where the film has faded to black (the keyboard scrolls
/// them into view). `plain`: no film, only black, or white in light mode (user decision 2026-12-30).
struct LoginPage<Step: Equatable, Content: View>: View {
    let step: Step
    var plain = false
    @ViewBuilder let content: Content
    @Environment(\.theme) private var theme
    /// The page fades in as one, and what is on it is in its place from the start: after Log out
    /// the links came turning in from elsewhere (user report 2026-12-31).
    @State private var stands = false

    var body: some View {
        GeometryReader { geo in
            PageScrollView {
                VStack(alignment: .leading, spacing: 28) {
                    // Small enough for the last link to stay above the keyboard.
                    Spacer(minLength: 48)
                    Group { content }
                        .transition(.loginStep)
                }
                .padding(.horizontal, 24)
                .padding(.bottom, 24)
                .frame(maxWidth: 520)
                .frame(maxWidth: .infinity, minHeight: geo.size.height, alignment: .bottom)
                .animation(.smooth(duration: 0.3), value: step)
                .transaction { if !stands { $0.animation = nil } }
            }
            .scrollDismissesKeyboard(.interactively)
            .scrollBounceBehavior(.basedOnSize)
        }
        .background { if plain { theme.bg.ignoresSafeArea() } else { LoginBackdrop() } }
        .task {
            try? await Task.sleep(for: .milliseconds(500))
            stands = true
        }
    }
}

extension AnyTransition {
    /// From one step to the next: in from the right, out on the spot.
    @MainActor static var loginStep: AnyTransition {
        .asymmetric(insertion: .move(edge: .trailing).combined(with: .opacity), removal: .opacity)
    }

    /// Back to the one before: in from the left.
    @MainActor static var loginStepBack: AnyTransition {
        .asymmetric(insertion: .move(edge: .leading).combined(with: .opacity), removal: .opacity)
    }
}

/// The title and the line below it on every step of those pages (the login has the crown above).
struct LoginHeading: View {
    @Environment(\.theme) private var theme
    let title: String
    let lead: String

    var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            Text(title)
                .displayFont(34)
                .foregroundStyle(theme.fg)
                .accessibilityAddTraits(.isHeader)
            Text(lead)
                .foregroundStyle(theme.fgMuted)
        }
    }
}

/// The login's background: the film across the top, fading to black under
/// the form, with the accent's glow in the bottom corner (as `AuthBackdrop`).
struct LoginBackdrop: View {
    @Environment(\.theme) private var theme
    /// While the keyboard is up the form moves up over the light part of the
    /// photo, so the photo dims to keep the text readable (user request
    /// 2026-12-18), and comes back when the keyboard goes.
    @State private var keyboardUp = false

    var body: some View {
        ZStack(alignment: .top) {
            Color.black
            FilmView()
            LinearGradient(
                stops: [
                    .init(color: .clear, location: 0.30),
                    .init(color: .black.opacity(0.55), location: 0.55),
                    .init(color: .black, location: 0.78),
                ],
                startPoint: .top, endPoint: .bottom
            )
            // The whole photo dims, not only the part behind the form.
            Color.black.opacity(keyboardUp ? 0.7 : 0)
            RadialGradient(colors: [theme.action.opacity(0.06), .clear], center: UnitPoint(x: 0, y: 1), startRadius: 0, endRadius: 360)
        }
        .ignoresSafeArea()
        .animation(.easeOut(duration: 0.25), value: keyboardUp)
        .onReceive(NotificationCenter.default.publisher(for: UIResponder.keyboardWillShowNotification)) { _ in keyboardUp = true }
        .onReceive(NotificationCenter.default.publisher(for: UIResponder.keyboardWillHideNotification)) { _ in keyboardUp = false }
    }
}
