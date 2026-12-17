import DesignSystem
import SwiftUI

/// Chooses the first screen: the tabs, the login, the waiting screen for a
/// membership still in review, or a retry when the server cannot be reached.
struct SessionGate: View {
    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme

    var body: some View {
        Group {
            switch session.state {
            case .preview:
                RootView()
            case .starting:
                ProgressView()
                    .frame(maxWidth: .infinity, maxHeight: .infinity)
                    .background(theme.bg)
            case .signedOut:
                LoginScreen()
            case let .offline(message):
                OfflineScreen(message: message)
            case let .signedIn(me):
                if !me.approved {
                    PendingScreen()
                } else if me.isBrand {
                    BrandSoonScreen()
                } else {
                    RootView()
                }
            }
        }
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

/// Brand accounts sign in, but their screens come after the creator's.
struct BrandSoonScreen: View {
    @Environment(Session.self) private var session

    var body: some View {
        MessagePage(
            systemImage: "building.2",
            title: "Brand tools are on the way",
            message: "This version of the app is for creators. Use the website for your desk, invitations and scanning for now."
        ) {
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
