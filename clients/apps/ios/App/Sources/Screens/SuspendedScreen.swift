import DesignSystem
import SwiftUI

/// All a suspended member sees, in the login's look without its crown (user
/// decisions 2026-12-25): "Card deactivated" (a brand's membership), Log out and
/// Get support, in that order. No Inbox: what they write is answered by email. Once
/// the team lets them back in, the app opens by itself.
struct SuspendedScreen: View {
    enum Step: String { case page, write, sent }

    let me: Me

    @Environment(Session.self) private var session
    @Environment(\.theme) private var appTheme
    @Environment(\.scenePhase) private var scenePhase
    @State private var step: Step = LaunchOptions.suspendedStep
    @State private var message = ""
    @State private var sending = false
    @State private var failure: String?
    @FocusState private var writing: Bool

    private var theme: Theme { appTheme.dark }
    private var text: String { message.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        LoginPage(step: step) {
            switch step {
            case .page: page
            case .write: write
            case .sent: sent
            }
        }
        .environment(\.theme, theme)
        .environment(\.colorScheme, .dark)
        .task {
            while (try? await Task.sleep(for: .seconds(60))) != nil {
                await session.reloadMe()
            }
        }
        .onChange(of: scenePhase) { _, phase in
            if phase == .active { Task { await session.reloadMe() } }
        }
    }

    private var page: some View {
        VStack(alignment: .leading, spacing: 28) {
            LoginHeading(
                title: me.isBrand ? "Membership deactivated" : "Card deactivated",
                lead: "You can’t use \(AppConfig.displayName) for now. If you have a question, write to us."
            )
            VStack(spacing: 12) {
                Button("Log out") { Task { await session.logOut() } }
                    .buttonStyle(.primary)
                    .disabled(session.isWorking)
                Button("Get support") { step = .write }
                    .buttonStyle(.secondary)
            }
        }
    }

    private var write: some View {
        VStack(alignment: .leading, spacing: 28) {
            LoginHeading(title: "Get support", lead: "Write us a message. We answer by email, at \(me.email).")
            VStack(spacing: 20) {
                FilledField("How can we help?", multiline: true) {
                    TextField("", text: $message, axis: .vertical)
                        .lineLimit(4 ... 8)
                        .padding(.vertical, 14)
                        .focused($writing)
                }
                if let failure {
                    FormMessage(failure)
                }
            }
            VStack(spacing: 12) {
                Button(action: send) {
                    if sending { ProgressView().tint(theme.actionFg) } else { Text("Send") }
                }
                .buttonStyle(.primary)
                .disabled(sending || text.count < 10)
                Button("Back") { step = .page }
                    .buttonStyle(.secondary)
                    .disabled(sending)
            }
        }
        .onAppear { writing = true }
    }

    private var sent: some View {
        VStack(alignment: .leading, spacing: 28) {
            LoginHeading(title: "Message sent", lead: "We answer by email, at \(me.email).")
            Button("Done") { step = .page }
                .buttonStyle(.secondary)
        }
    }

    private func send() {
        guard !sending else { return }
        writing = false
        sending = true
        failure = nil
        Task {
            defer { sending = false }
            do {
                try await SupportAPI.sendWhileSuspended(text, session: session)
                message = ""
                step = .sent
            } catch {
                session.handle(error)
                failure = error.localizedDescription
            }
        }
    }
}

/// Between the login and the app, once: logging in ended their pause (user
/// decision 2026-12-25). In the same look as the suspended page.
struct WelcomeBackScreen: View {
    let me: Me

    @Environment(Session.self) private var session
    @Environment(\.theme) private var appTheme
    @State private var working = false
    @State private var failure: String?

    private var theme: Theme { appTheme.dark }

    var body: some View {
        LoginPage(step: 0) {
            VStack(alignment: .leading, spacing: 28) {
                LoginHeading(
                    title: "Welcome back",
                    lead: me.isBrand
                        ? "Your membership is active again, and creators can see your invitations."
                        : "Your card is active again, and brands can find you in the Club."
                )
                if let failure {
                    FormMessage(failure)
                }
                Button(action: goOn) {
                    if working { ProgressView().tint(theme.actionFg) } else { Text("Continue") }
                }
                .buttonStyle(.primary)
                .disabled(working)
            }
        }
        .environment(\.theme, theme)
        .environment(\.colorScheme, .dark)
    }

    /// The app opens as soon as the account says they have been welcomed.
    private func goOn() {
        guard let api = session.api, !working else { return }
        working = true
        failure = nil
        Task {
            defer { working = false }
            do {
                let welcomed: Me = try await api.post("me/welcomed", Empty())
                session.update(welcomed)
            } catch {
                session.handle(error)
                failure = error.localizedDescription
            }
        }
    }
}
