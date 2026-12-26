import DesignSystem
import SwiftUI

/// Chooses the first screen: the tabs, the login, what stands between the two
/// (`Me.door`), or a retry when the server cannot be reached.
struct SessionGate: View {
    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme

    var body: some View {
        Group {
            switch session.state {
            case .preview:
                switch LaunchOptions.door {
                case "suspended": SuspendedScreen(me: Sample.me)
                case "declined": DeclinedScreen(me: Sample.declined)
                case "setup": SetupScreen(me: Sample.newcomer)
                case "welcomeBack": WelcomeBackScreen(me: Sample.me)
                case "cards": CardSheet(shimmer: LaunchOptions.sampleShimmer ?? "holo")
                default: RootView()
                }
            case .starting:
                ProgressView()
                    .frame(maxWidth: .infinity, maxHeight: .infinity)
                    .background(theme.bg)
            case .signedOut:
                LoginScreen()
            case let .offline(message):
                OfflineScreen(message: message)
            case let .signedIn(me):
                switch me.door {
                case .suspended: SuspendedScreen(me: me)
                case .pending: PendingScreen()
                case .declined: DeclinedScreen(me: me)
                case .setup: SetupScreen(me: me)
                case .welcomeBack: WelcomeBackScreen(me: me)
                case nil:
                    if me.isBrand { BrandRootView() } else { RootView() }
                }
            }
        }
        // A login starts on its first tab: without a name of its own per login,
        // SwiftUI may bring back the pages that faded out at the last Log out.
        .id(session.logins)
        .animation(.default, value: session.state)
    }
}

/// The membership is still in review (the web's PendingScreen).
struct PendingScreen: View {
    @Environment(Session.self) private var session

    var body: some View {
        MessagePage(
            systemImage: "hourglass",
            title: "Almost there",
            message: "Your membership is being reviewed. The club opens here once it is approved."
        ) {
            Button("Log out") { Task { await session.logOut() } }
                .buttonStyle(.secondary)
        }
    }
}

/// A saved login, but no answer from the server.
struct OfflineScreen: View {
    @Environment(Session.self) private var session
    let message: String

    var body: some View {
        MessagePage(systemImage: "wifi.slash", title: "Can’t connect", message: message) {
            Button("Try again") { Task { await session.restore() } }
                .buttonStyle(.primary)
            Button("Log out") { Task { await session.logOut() } }
                .buttonStyle(.secondary)
        }
    }
}

/// A centred icon, title, message and actions on the page background.
struct MessagePage<Actions: View>: View {
    @Environment(\.theme) private var theme
    let systemImage: String
    let title: String
    let message: String
    @ViewBuilder let actions: Actions

    var body: some View {
        VStack(spacing: 20) {
            Spacer()
            Image(systemName: systemImage)
                .font(.system(size: 40, weight: .light))
                .foregroundStyle(theme.accent)
            Text(title)
                .displayFont(34)
                .multilineTextAlignment(.center)
                .foregroundStyle(theme.fg)
            Text(message)
                .multilineTextAlignment(.center)
                .foregroundStyle(theme.fgMuted)
            Spacer()
            VStack(spacing: 12) { actions }
        }
        .padding(24)
        .frame(maxWidth: 520)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(theme.bg)
    }
}
