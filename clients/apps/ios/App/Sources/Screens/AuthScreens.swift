import DesignSystem
import SwiftUI

/// The signed-out screens' background, as on the web (`bg-auth`): in dark
/// schemes black with a grey glow at the top and the accent's at the bottom,
/// in light the tint alone on the page colour.
struct AuthBackdrop: View {
    @Environment(\.theme) private var theme

    var body: some View {
        ZStack {
            if theme.isDark {
                Color.black
                RadialGradient(colors: [Color.white.opacity(0.10), .clear], center: UnitPoint(x: 0.8, y: 0), startRadius: 0, endRadius: 420)
                RadialGradient(colors: [theme.action.opacity(0.06), .clear], center: UnitPoint(x: 0, y: 1), startRadius: 0, endRadius: 360)
            } else {
                theme.bg
                RadialGradient(colors: [theme.action.opacity(0.10), .clear], center: UnitPoint(x: 0.8, y: 0), startRadius: 0, endRadius: 420)
            }
        }
        .ignoresSafeArea()
    }
}

/// A signed-out page: one column over the backdrop, the system Back button.
struct AuthPage<Content: View>: View {
    let title: String
    let subtitle: String
    @ViewBuilder let content: Content
    @Environment(\.theme) private var theme

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 28) {
                VStack(alignment: .leading, spacing: 10) {
                    Text(title)
                        .displayFont(34)
                        .foregroundStyle(theme.fg)
                    Text(subtitle)
                        .foregroundStyle(theme.fgMuted)
                }
                content
            }
            .padding(24)
            .frame(maxWidth: 520)
            .frame(maxWidth: .infinity)
        }
        .scrollDismissesKeyboard(.interactively)
        .topGlass()
        .background(AuthBackdrop())
        .navigationBarTitleDisplayMode(.inline)
        .toolbarBackground(.hidden, for: .navigationBar)
    }
}

/// Where a signed-out page leads (`-screenshot.auth forgot` opens one).
enum AuthRoute: String, Hashable {
    case forgot
    case activate
    /// A card to activate, or the way to become a member (user decision 2026-12-30).
    case access
    case creator
    case brand
}

// MARK: - Activate your card

/// A newly approved creator enters the email their welcome was sent to and
/// the card number in it, and is signed in. Works once (user decision
/// 2026-12-18); after that they log in with an emailed code.
struct ActivateCardScreen: View {
    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @State private var number = ""

    private var digits: String { number.filter(\.isNumber) }

    var body: some View {
        AuthPage(title: tr("Activate your card"), subtitle: tr("Enter the card number from your welcome email.")) {
            VStack(spacing: 20) {
                FilledField(tr("Card number")) {
                    CardNumberField(number: $number, opensKeyboard: session.activation == nil)
                }
                if let error = session.loginError {
                    FormMessage(error)
                }
                Button {
                    activate()
                } label: {
                    if session.isWorking { ProgressView().tint(theme.actionFg) } else { Text(tr("Activate")) }
                }
                .buttonStyle(.primary)
                .disabled(session.isWorking || digits.count != 8)

                Button(tr("Back to log in")) { dismiss() }
                    .font(.subheadline)
                    .foregroundStyle(theme.accent)
            }
        }
        .onAppear {
            session.loginError = nil
            useLink()
        }
        .onChange(of: session.activation) { useLink() }
        // The last digit is the button (user decision 2026-12-31): on it goes, or it says what is wrong.
        .onChange(of: digits) { old, new in
            guard old != new else { return }
            session.loginError = nil
            if new.count == 8 { activate() }
        }
    }

    private func activate() {
        Task {
            guard digits.count == 8, !session.isWorking else { return }
            await session.activate(cardNumber: digits)
        }
    }

    /// Opened by the welcome email's button: the number is there, and the card activates by itself.
    private func useLink() {
        guard let linked = session.activation, !session.isWorking else { return }
        session.activation = nil
        number = MemberCardCode.shown(linked)
        activate()
    }
}

// MARK: - Forgot password

/// In steps, as on the web: the email, the emailed 6-digit code (as when
/// logging in), then the new password, which signs in. The answer to the
/// email is always the same, so nobody can probe who is a member. The email's
/// link opens the website instead.
struct ForgotPasswordScreen: View {
    private enum Step { case email, code, password }

    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @State private var step: Step = .email
    @State private var email = ""
    @State private var code = ""
    @State private var shakes = 0
    @State private var wait = 0
    @State private var token = ""
    @State private var password = ""
    @State private var confirm = ""

    private var address: String { email.trimmingCharacters(in: .whitespacesAndNewlines) }
    private var mismatch: Bool { !confirm.isEmpty && password != confirm }

    var body: some View {
        AuthPage(title: title, subtitle: subtitle) {
            VStack(spacing: 20) {
                switch step {
                case .email: emailStep
                case .code: codeStep
                case .password: passwordStep
                }
            }
        }
        .animation(.smooth(duration: 0.3), value: step)
        .onAppear { session.loginError = nil }
        .task(id: wait) {
            guard wait > 0 else { return }
            try? await Task.sleep(for: .seconds(1))
            guard !Task.isCancelled else { return }
            wait -= 1
        }
    }

    private var title: String {
        switch step {
        case .email: return tr("Reset password")
        case .code: return tr("Check your email")
        case .password: return tr("New password")
        }
    }

    private var subtitle: String {
        switch step {
        case .email: return tr("Enter your email and we will send you a code to choose a new password.")
        case .code: return tr("If \(address) has a membership, a 6-digit code is on its way. It works for 10 minutes.")
        case .password: return tr("Choose a new password for \(address). You will be logged in right away.")
        }
    }

    @ViewBuilder private var emailStep: some View {
        FilledField(tr("Email")) {
            TextField("", text: $email)
                .textContentType(.username)
                .keyboardType(.emailAddress)
                .textInputAutocapitalization(.never)
                .autocorrectionDisabled()
                .submitLabel(.send)
                .onSubmit(send)
        }
        message
        primary(tr("Send code"), enabled: address.contains("@"), action: send)
        link(tr("Back to log in")) { dismiss() }
    }

    @ViewBuilder private var codeStep: some View {
        CodeField(code: $code, shakes: shakes, disabled: session.isWorking, onComplete: check)
        message
        if session.isWorking {
            Text(tr("Checking…")).font(.subheadline).foregroundStyle(theme.accent)
        } else if wait > 0 {
            Text(tr("Send a new code in 0:\(String(format: "%02d", wait))")).font(.subheadline).foregroundStyle(theme.fgMuted)
        } else {
            link(tr("Send a new code"), action: send)
        }
        link(tr("Use a different email"), action: startOver)
    }

    @ViewBuilder private var passwordStep: some View {
        FilledField(tr("New password")) {
            SecureField("", text: $password)
                .textContentType(.newPassword)
                .submitLabel(.next)
        }
        FilledField(tr("Repeat password")) {
            SecureField("", text: $confirm)
                .textContentType(.newPassword)
                .submitLabel(.go)
                .onSubmit(save)
        }
        if mismatch {
            FormMessage(tr("The passwords do not match."))
        }
        message
        primary(tr("Save and log in"), enabled: !password.isEmpty && password == confirm, action: save)
        link(tr("Ask for a new code"), action: startOver)
    }

    @ViewBuilder private var message: some View {
        if let error = session.loginError {
            FormMessage(error)
        }
    }

    private func primary(_ title: String, enabled: Bool, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            if session.isWorking { ProgressView().tint(theme.actionFg) } else { Text(title) }
        }
        .buttonStyle(.primary)
        .disabled(session.isWorking || !enabled)
    }

    private func link(_ title: String, action: @escaping () -> Void) -> some View {
        Button(title, action: action)
            .font(.subheadline)
            .foregroundStyle(theme.accent)
    }

    private func startOver() {
        session.loginError = nil
        code = ""
        step = .email
    }

    private func send() {
        guard address.contains("@"), !session.isWorking else { return }
        Task {
            if let seconds = await session.requestResetCode(email: address) {
                wait = seconds
                code = ""
                step = .code
            }
        }
    }

    private func check(_ value: String) {
        Task {
            if let reset = await session.checkResetCode(email: address, code: value) {
                token = reset
                step = .password
            } else {
                code = ""
                shakes += 1
            }
        }
    }

    private func save() {
        guard !password.isEmpty, password == confirm, !session.isWorking else { return }
        Task { await session.resetPassword(email: address, token: token, password: password) }
    }
}

// MARK: - Shared

/// The platforms' names, as on the web (`platformName`).
enum Platform {
    static let all = ["instagram", "tiktok", "youtube", "facebook", "x"]

    static func name(_ key: String) -> String {
        switch key {
        case "instagram": return tr("Instagram")
        case "tiktok": return "TikTok"
        case "youtube": return "YouTube"
        case "facebook": return tr("Facebook")
        case "x": return "X"
        default: return key.capitalized
        }
    }
}

/// Wraps its children onto new lines (the niche pills).
struct FlowLayout: Layout {
    var spacing: CGFloat = 8

    func sizeThatFits(proposal: ProposedViewSize, subviews: Subviews, cache: inout ()) -> CGSize {
        let rows = arrange(width: proposal.width ?? .infinity, subviews: subviews)
        let height = rows.last.map { $0.y + $0.height } ?? 0
        return CGSize(width: proposal.width ?? rows.map(\.width).max() ?? 0, height: height)
    }

    func placeSubviews(in bounds: CGRect, proposal: ProposedViewSize, subviews: Subviews, cache: inout ()) {
        for row in arrange(width: bounds.width, subviews: subviews) {
            var x = bounds.minX
            for index in row.items {
                let size = subviews[index].sizeThatFits(.unspecified)
                subviews[index].place(at: CGPoint(x: x, y: bounds.minY + row.y), proposal: ProposedViewSize(size))
                x += size.width + spacing
            }
        }
    }

    private struct Row {
        var items: [Int] = []
        var y: CGFloat = 0
        var width: CGFloat = 0
        var height: CGFloat = 0
    }

    private func arrange(width: CGFloat, subviews: Subviews) -> [Row] {
        var rows: [Row] = []
        var row = Row()
        for (index, subview) in subviews.enumerated() {
            let size = subview.sizeThatFits(.unspecified)
            if !row.items.isEmpty, row.width + spacing + size.width > width {
                rows.append(row)
                row = Row(y: row.y + row.height + spacing)
            }
            row.width += (row.items.isEmpty ? 0 : spacing) + size.width
            row.height = max(row.height, size.height)
            row.items.append(index)
        }
        if !row.items.isEmpty { rows.append(row) }
        return rows
    }
}
