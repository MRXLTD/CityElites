import DesignSystem
import SwiftUI

/// Log in with email and password (the web's login page) on the web's
/// backdrop; no app name (people know which app they opened). Forgotten
/// passwords have a screen of their own; joining is on the web only.
struct LoginScreen: View {
    private enum Field { case email, password }

    @Environment(Session.self) private var session
    @Environment(\.theme) private var appTheme
    /// The login is always dark (it sits on a dark photo).
    private var theme: Theme { appTheme.dark }
    @State private var path: [AuthRoute] = LaunchOptions.authRoute.map { [$0] } ?? []
    @State private var email = ""
    @State private var password = ""
    @State private var showsPassword = false
    @FocusState private var focus: Field?

    var body: some View {
        // Always dark: the login sits on a dark photo whatever the appearance.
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
                    }
                }
        }
    }

    /// The photo fills the top; Welcome back and the form sit at the bottom,
    /// where it has faded to black (the keyboard scrolls them into view).
    private var form: some View {
        GeometryReader { geo in
        ScrollView {
            VStack(alignment: .leading, spacing: 28) {
                Spacer(minLength: 120)
                Text("Welcome back")
                    .displayFont(40)
                    .foregroundStyle(theme.fg)

                VStack(spacing: 20) {
                    FilledField("Email") {
                        TextField("", text: $email)
                            .textContentType(.username)
                            .keyboardType(.emailAddress)
                            .textInputAutocapitalization(.never)
                            .autocorrectionDisabled()
                            .submitLabel(.next)
                            .focused($focus, equals: .email)
                            .onSubmit { focus = .password }
                    }
                    FilledField("Password") {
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
                            .onSubmit(submit)
                            Button {
                                showsPassword.toggle()
                            } label: {
                                Image(systemName: showsPassword ? "eye.slash" : "eye")
                                    .foregroundStyle(theme.fgMuted)
                                    .frame(width: 44, height: 44)
                            }
                            .accessibilityLabel(showsPassword ? "Hide password" : "Show password")
                        }
                    }
                    if let error = session.loginError {
                        FormMessage(error)
                    }
                }

                VStack(spacing: 16) {
                    Button(action: submit) {
                        if session.isWorking {
                            ProgressView().tint(theme.actionFg)
                        } else {
                            Text("Log in")
                        }
                    }
                    .buttonStyle(.primary)
                    .disabled(!canSubmit)

                    Button("Forgot password?") { path.append(.forgot) }
                        .font(.subheadline)
                        .foregroundStyle(theme.accent)
                }
            }
            .padding(.horizontal, 24)
            .padding(.bottom, 24)
            .frame(maxWidth: 520)
            .frame(maxWidth: .infinity, minHeight: geo.size.height, alignment: .bottom)
        }
        .scrollDismissesKeyboard(.interactively)
        .scrollBounceBehavior(.basedOnSize)
        }
        .background(LoginBackdrop())
        .toolbar(.hidden, for: .navigationBar)
    }

    private var canSubmit: Bool {
        !session.isWorking && email.contains("@") && !password.isEmpty
    }

    private func submit() {
        guard canSubmit else { return }
        focus = nil
        Task { await session.logIn(email: email, password: password) }
    }
}

/// The login's background: the photo across the top, fading to black under
/// the form, with the accent's glow in the bottom corner (as `AuthBackdrop`).
struct LoginBackdrop: View {
    @Environment(\.theme) private var theme

    var body: some View {
        ZStack(alignment: .top) {
            Color.black
            Image("LoginPhoto")
                .resizable()
                .scaledToFill()
                .frame(minWidth: 0, maxWidth: .infinity, minHeight: 0, maxHeight: .infinity, alignment: .top)
                .clipped()
                .accessibilityHidden(true)
            LinearGradient(
                stops: [
                    .init(color: .clear, location: 0.30),
                    .init(color: .black.opacity(0.55), location: 0.55),
                    .init(color: .black, location: 0.78),
                ],
                startPoint: .top, endPoint: .bottom
            )
            RadialGradient(colors: [theme.action.opacity(0.07), .clear], center: UnitPoint(x: 0, y: 1), startRadius: 0, endRadius: 360)
        }
        .ignoresSafeArea()
    }
}
