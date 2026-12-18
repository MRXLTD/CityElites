import DesignSystem
import PhotosUI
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
                RadialGradient(colors: [theme.action.opacity(0.07), .clear], center: UnitPoint(x: 0, y: 1), startRadius: 0, endRadius: 360)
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
                        .displayFont(40)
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
        .background(AuthBackdrop())
        .navigationBarTitleDisplayMode(.inline)
        .toolbarBackground(.hidden, for: .navigationBar)
    }
}

/// Where a signed-out page leads (`-screenshot.auth forgot` opens one).
/// Joining is on the web only (user decision 2026-12-18): no sign-up in the app.
enum AuthRoute: String, Hashable {
    case forgot
    case activate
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
    @FocusState private var focused: Bool

    private var digits: String { number.filter(\.isNumber) }

    var body: some View {
        AuthPage(title: "Activate your card", subtitle: "Enter the card number from your welcome email.") {
            VStack(spacing: 20) {
                FilledField("Card number") {
                    TextField("0000 0000", text: $number)
                        .keyboardType(.numberPad)
                        .monospacedDigit()
                        .focused($focused)
                        // Shown as the card prints it: two blocks of four.
                        .onChange(of: number) { _, new in
                            let d = String(new.filter(\.isNumber).prefix(8))
                            let shown = d.count > 4 ? "\(d.prefix(4)) \(d.dropFirst(4))" : d
                            if shown != new { number = shown }
                        }
                }
                if let error = session.loginError {
                    FormMessage(error)
                }
                Button {
                    Task { await session.activate(cardNumber: digits) }
                } label: {
                    if session.isWorking { ProgressView().tint(theme.actionFg) } else { Text("Activate") }
                }
                .buttonStyle(.primary)
                .disabled(session.isWorking || digits.count != 8)

                Button("Back to log in") { dismiss() }
                    .font(.subheadline)
                    .foregroundStyle(theme.accent)
            }
        }
        .onAppear {
            session.loginError = nil
            focused = true
        }
    }
}

// MARK: - Forgot password

/// `POST /auth/forgot-password`: always the same answer, so nobody can probe
/// who is a member. The emailed link opens the website to choose the password.
struct ForgotPasswordScreen: View {
    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @State private var email = ""
    @State private var sentTo: String?
    @State private var working = false
    @State private var failure: String?

    var body: some View {
        AuthPage(title: "Reset password", subtitle: "Enter your email and we will send you a link to choose a new password.") {
            VStack(spacing: 20) {
                if let sentTo {
                    Label("If \(sentTo) has a membership, a reset link is on its way. It works for 60 minutes.", systemImage: "envelope")
                        .font(.subheadline)
                        .foregroundStyle(theme.positive)
                        .frame(maxWidth: .infinity, alignment: .leading)
                }
                FilledField("Email") {
                    TextField("", text: $email)
                        .textContentType(.username)
                        .keyboardType(.emailAddress)
                        .textInputAutocapitalization(.never)
                        .autocorrectionDisabled()
                        .submitLabel(.send)
                        .onSubmit { Task { await send() } }
                }
                if let failure {
                    FormMessage(failure)
                }
                Button {
                    Task { await send() }
                } label: {
                    if working { ProgressView().tint(theme.actionFg) } else { Text("Send link") }
                }
                .buttonStyle(.primary)
                .disabled(working || !email.contains("@"))

                Button("Back to log in") { dismiss() }
                    .font(.subheadline)
                    .foregroundStyle(theme.accent)
            }
        }
    }

    private func send() async {
        let address = email.trimmingCharacters(in: .whitespacesAndNewlines)
        guard address.contains("@"), !working else { return }
        guard let api = session.api else {
            failure = "This preview build has no server, so no email can be sent."
            return
        }
        working = true
        failure = nil
        defer { working = false }
        do {
            struct Body: Encodable, Sendable { let email: String }
            let _: Empty = try await api.post("auth/forgot-password", Body(email: address))
            sentTo = address
        } catch {
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}

// MARK: - Shared

/// The platforms' names, as on the web (`platformName`).
enum Platform {
    static let all = ["instagram", "tiktok", "youtube", "facebook", "x"]

    static func name(_ key: String) -> String {
        switch key {
        case "instagram": return "Instagram"
        case "tiktok": return "TikTok"
        case "youtube": return "YouTube"
        case "facebook": return "Facebook"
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
