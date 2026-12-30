import DesignSystem
import SwiftUI

/// Where a page without an Inbox stands: itself, a message to the team, or that it is sent.
enum HelpStep: String { case page, write, sent }

/// All that is left of the app for somebody we shut out, in the login's look
/// without its crown (user decisions 2026-12-25): what happened in two words, Log
/// out and Get support, in that order. No Inbox: what they write is answered by
/// email. Once the team lets them back in, the app opens by itself.
private struct ShutPage: View {
    let me: Me
    let title: String
    let lead: String

    @Environment(Session.self) private var session
    @Environment(\.theme) private var appTheme
    @Environment(\.scenePhase) private var scenePhase
    @State private var step: HelpStep = LaunchOptions.helpStep

    private var theme: Theme { appTheme.dark }

    var body: some View {
        LoginPage(step: step) {
            if step == .page { page } else { WriteToUs(email: me.email, step: $step) }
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
            LoginHeading(title: title, lead: lead)
            VStack(spacing: 12) {
                Button("Log out") { Task { await session.logOut() } }
                    .buttonStyle(.primary)
                    .disabled(session.isWorking)
                Button("Get support") { step = .write }
                    .buttonStyle(.secondary)
                ChangeBrand()
                    .font(.footnote)
                    .foregroundStyle(theme.fgMuted)
                    .buttonStyle(.plain)
            }
        }
    }
}

/// "Card deactivated", or a brand's membership.
struct SuspendedScreen: View {
    let me: Me

    var body: some View {
        ShutPage(me: me, title: me.isBrand ? "Membership deactivated" : "Card deactivated",
                 lead: "You can’t use \(AppConfig.displayName) for now. If you have a question, write to us.")
    }
}

/// A brand that registered and that we didn't take: the reason, in our words.
struct DeclinedScreen: View {
    let me: Me

    var body: some View {
        ShutPage(me: me, title: "Not approved",
                 lead: ["We can’t offer your brand a membership at the moment.", me.declined ?? ""].filter { !$0.isEmpty }.joined(separator: " "))
    }
}

/// A message to the team from a page of its own (shut out, or not set up yet). The answer comes by email.
struct WriteToUs: View {
    let email: String
    /// The page's own, which moves with it.
    @Binding var step: HelpStep

    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme
    @State private var isSent: Bool
    @State private var message = ""
    @State private var sending = false
    @State private var failure: String?
    @FocusState private var writing: Bool

    private var text: String { message.trimmingCharacters(in: .whitespacesAndNewlines) }

    init(email: String, step: Binding<HelpStep>) {
        self.email = email
        _step = step
        _isSent = State(initialValue: step.wrappedValue == .sent)
    }

    var body: some View {
        if isSent {
            sent.transition(.loginStep)
        } else {
            write.transition(.loginStep)
        }
    }

    private var write: some View {
        VStack(alignment: .leading, spacing: 28) {
            LoginHeading(title: "Get support", lead: "Write us a message. We answer by email, at \(email).")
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
            LoginHeading(title: "Message sent", lead: "We answer by email, at \(email).")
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
                try await SupportAPI.sendWithoutInbox(text, session: session)
                isSent = true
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

    var body: some View {
        Greeting(
            title: "Welcome back",
            lead: me.isBrand
                ? "Your membership is active again, and creators can see your invitations."
                : "Your card is active again, and brands can find you in the Club.",
            action: "Continue"
        )
    }
}

/// Between the login and the app, once: our team has approved them (user decision 2026-12-30).
/// What is left of the first setup follows.
struct WelcomeScreen: View {
    let me: Me

    private var left: Bool { me.setup?.isEmpty == false }

    private var lead: String {
        if me.isBrand {
            let hello = "We’re so happy to have \(me.displayName) with us. Your brand is approved"
            return left ? hello + ". All that’s left is to finish your profile." : hello + ", and creators can’t wait to hear from you."
        }
        let first = me.name.split(separator: " ").first.map(String.init) ?? me.displayName
        let hello = "We’re so happy to have you, \(first). Your membership is approved and your card is waiting for you."
        return left ? hello + " All that’s left is to finish your profile." : hello
    }

    var body: some View {
        Greeting(title: "Welcome to \(AppConfig.displayName)", lead: lead, action: left ? "Finish setting up my profile" : "Let’s begin")
    }
}

/// A few kind words on black and one button, seen once.
private struct Greeting: View {
    let title: String
    let lead: String
    let action: String

    @Environment(Session.self) private var session
    @Environment(\.theme) private var appTheme
    @State private var working = false
    @State private var failure: String?

    private var theme: Theme { appTheme.dark }

    var body: some View {
        LoginPage(step: 0) {
            VStack(alignment: .leading, spacing: 28) {
                LoginHeading(title: title, lead: lead)
                if let failure {
                    FormMessage(failure)
                }
                Button(action: goOn) {
                    if working { ProgressView().tint(theme.actionFg) } else { Text(action) }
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
