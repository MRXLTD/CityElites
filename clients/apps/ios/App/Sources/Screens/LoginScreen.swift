import DesignSystem
import SwiftUI

/// Log in with email and password (the web's login page): the wordmark top
/// left, one column, the saved-password suggestions of iOS. Forgotten
/// passwords and membership requests open the website.
struct LoginScreen: View {
    private enum Field { case email, password }

    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme
    @Environment(\.openURL) private var openURL
    @State private var email = ""
    @State private var password = ""
    @State private var showsPassword = false
    @FocusState private var focus: Field?

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 32) {
                Wordmark(AppConfig.displayName, size: 22)
                    .padding(.top, 8)

                VStack(alignment: .leading, spacing: 10) {
                    Text("Welcome back")
                        .displayFont(40)
                        .foregroundStyle(theme.fg)
                    Text("Log in to your membership.")
                        .foregroundStyle(theme.fgMuted)
                }
                .padding(.top, 48)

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

                    Button("Forgot password?") { openSite("password/forgot") }
                        .font(.subheadline)
                        .foregroundStyle(theme.accent)
                }

                HStack(spacing: 6) {
                    Text("New here?")
                        .foregroundStyle(theme.fgMuted)
                    Button("Request membership") { openSite("join") }
                        .foregroundStyle(theme.accent)
                }
                .font(.subheadline)
                .frame(maxWidth: .infinity)
                .padding(.top, 8)
            }
            .padding(24)
            .frame(maxWidth: 520)
            .frame(maxWidth: .infinity)
        }
        .scrollDismissesKeyboard(.interactively)
        .background(theme.bg.ignoresSafeArea())
    }

    private var canSubmit: Bool {
        !session.isWorking && email.contains("@") && !password.isEmpty
    }

    private func submit() {
        guard canSubmit else { return }
        focus = nil
        Task { await session.logIn(email: email, password: password) }
    }

    private func openSite(_ path: String) {
        guard let base = AppConfig.apiBaseURL else { return }
        openURL(base.appending(path: path))
    }
}
