import DesignSystem
import SwiftUI

/// Where a page without an Inbox stands: itself, a message to the team, or that it is sent.
enum HelpStep: String { case page, write, sent }

/// All that is left of the app for somebody we shut out (user decisions 2026-12-25 and 30): what
/// happened in two words, Log out and Get support, in that order. No Inbox: what they write is
/// answered by email. Once the team lets them back in, the app opens by itself.
private struct ShutPage<First: View>: View {
    let me: Me
    let title: String
    let lead: String
    /// What they can do before anything else.
    var leads = false
    @ViewBuilder let first: First

    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme
    @State private var step: HelpStep = LaunchOptions.helpStep

    var body: some View {
        LoginPage(step: step, plain: true) {
            if step == .page { page } else { WriteToUs(email: me.email, step: $step) }
        }
        .modifier(AsksAgain())
    }

    private var page: some View {
        VStack(alignment: .leading, spacing: 28) {
            LoginHeading(title: title, lead: lead)
            VStack(spacing: 12) {
                first
                logOut
                Button("Get support") { step = .write }
                    .buttonStyle(.secondary)
                ChangeBrand()
                    .font(.footnote)
                    .foregroundStyle(theme.fgMuted)
                    .buttonStyle(.plain)
            }
        }
    }

    @ViewBuilder
    private var logOut: some View {
        let button = Button("Log out") { Task { await session.logOut() } }.disabled(session.isWorking)
        if leads { button.buttonStyle(.secondary) } else { button.buttonStyle(.primary) }
    }
}

/// "Card deactivated", or a brand's membership.
struct SuspendedScreen: View {
    let me: Me

    var body: some View {
        ShutPage(me: me, title: me.isBrand ? "Membership deactivated" : "Card deactivated",
                 lead: "You can’t use \(AppConfig.displayName) for now. If you have a question, write to us.") { EmptyView() }
    }
}

/// Somebody we couldn't take, kindly: the reason, and from when they may ask again (user decision
/// 2026-12-30). Creators look over what they said, brands go through their first setup again.
struct DeclinedScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let me: Me
    @State private var asking = false
    @State private var working = false
    @State private var failure: String?

    private var lead: String {
        let from: String = me.askAgainAt.map { "You’re warmly welcome to ask again from \(BookingText.day($0))." } ?? "You’re warmly welcome to ask again."
        return ["It means a lot that you’d like to be part of \(AppConfig.displayName), and we’re sorry that we can’t offer you a membership right now.", me.declined ?? "", from]
            .filter { !$0.isEmpty }.joined(separator: " ")
    }

    var body: some View {
        ShutPage(me: me, title: "Thank you for asking", lead: lead, leads: me.askAgainAt == nil) {
            if let failure { FormMessage(failure) }
            if me.askAgainAt == nil {
                Button("Ask again") { if me.isBrand { Task { await askAsBrand() } } else { asking = true } }
                    .buttonStyle(.primary)
                    .disabled(working)
            }
        }
        .sheet(isPresented: $asking) { AskAgainSheet().boxed() }
    }

    private func askAsBrand() async {
        guard let api = session.api else { return }
        working = true
        defer { working = false }
        do {
            let me: Me = try await api.post("me/request", Empty())
            session.update(me)
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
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
/// decision 2026-12-25). Plain, as every page that stands alone.
struct WelcomeBackScreen: View {
    let me: Me

    var body: some View {
        Greeting(
            title: "Welcome back",
            lead: me.isBrand
                ? "Your membership is active again, and creators can see your invitations."
                : "Your card is active again, and brands can find you in the Club.",
            action: "Continue",
            plain: true
        )
    }
}

/// Once, when our team has approved them: an occasion, on the film (user decision 2026-12-30).
/// What is left of the first setup follows.
struct WelcomeScreen: View {
    let me: Me

    private var left: Bool { me.setup?.isEmpty == false }

    private var lead: String {
        let hello = "We’re so happy to have you at \(AppConfig.displayName)."
        if me.isBrand {
            return left ? "\(hello) Your brand is approved. All that’s left is to finish your profile."
                : "\(hello) Your brand is approved, and creators can’t wait to hear from you."
        }
        let card = "\(hello) Your membership is approved and your card is waiting for you."
        return left ? "\(card) All that’s left is to finish your profile." : card
    }

    var body: some View {
        let name: String = me.isBrand ? me.displayName : me.name.split(separator: " ").first.map(String.init) ?? me.displayName
        Greeting(title: "Welcome, \(name)", lead: lead, action: left ? "Finish setting up my profile" : "Let’s begin", eyebrow: "You’re in")
    }
}

/// A few kind words and one button, seen once.
private struct Greeting: View {
    let title: String
    let lead: String
    let action: String
    var eyebrow: String?
    var plain = false

    @Environment(Session.self) private var session
    @Environment(\.theme) private var appTheme
    @State private var working = false
    @State private var failure: String?

    private var theme: Theme { plain ? appTheme : appTheme.dark }

    var body: some View {
        let page = LoginPage(step: 0, plain: plain) {
            VStack(alignment: .leading, spacing: 28) {
                VStack(alignment: .leading, spacing: 10) {
                    if let eyebrow { Text(eyebrow).controlLabel(size: 11).foregroundStyle(theme.accent) }
                    LoginHeading(title: title, lead: lead)
                }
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
        if plain {
            page
        } else {
            page.environment(\.theme, theme).environment(\.colorScheme, .dark)
        }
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
