import DesignSystem
import SwiftUI

/// Chooses the first screen: the tabs, the login, what stands between the two
/// (`Me.door`), or a retry when the server cannot be reached.
struct SessionGate: View {
    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme

    var body: some View {
        page
            // A login starts on its first tab: without a name of its own per login,
            // SwiftUI may bring back the pages that faded out at the last Log out.
            .id(session.logins)
            .animation(.default, value: session.state)
    }

    /// Each boxed: all of them as one type overflowed a phone's stack at the start (0.14.0).
    private var page: AnyView {
        switch session.state {
        case .preview: return preview
        case .starting:
            // Seen only when the server is slow: the splash covers the first second.
            return LoadingHome().boxed()
        case .signedOut: return LoginScreen().boxed()
        case let .offline(message): return OfflineScreen(message: message).boxed()
        case let .signedIn(me): return Self.first(for: me)
        }
    }

    private static func first(for me: Me) -> AnyView {
        switch me.door {
        case .suspended: return SuspendedScreen(me: me).boxed()
        case .pending: return PendingScreen().boxed()
        case .declined: return DeclinedScreen(me: me).boxed()
        case .welcome: return WelcomeScreen(me: me).boxed()
        case .setup: return SetupScreen(me: me).boxed()
        case .welcomeBack: return WelcomeBackScreen(me: me).boxed()
        case nil: return me.isBrand ? BrandRootView().boxed() : RootView().boxed()
        }
    }

    private var preview: AnyView {
        switch LaunchOptions.door {
        case "suspended": return SuspendedScreen(me: Sample.me).boxed()
        case "declined": return DeclinedScreen(me: Sample.declined).boxed()
        case "setup": return SetupScreen(me: Sample.newcomer).boxed()
        case "welcome": return WelcomeScreen(me: Sample.newcomer).boxed()
        case "welcomeBack": return WelcomeBackScreen(me: Sample.me).boxed()
        case "cards": return CardSheet(shimmer: LaunchOptions.sampleShimmer ?? "holo").boxed()
        default: return RootView().boxed()
        }
    }
}

/// The membership is still in review (the web's PendingScreen).
struct PendingScreen: View {
    @Environment(Session.self) private var session
    @Environment(\.scenePhase) private var scenePhase

    var body: some View {
        MessagePage(
            systemImage: "hourglass",
            title: "Almost there",
            message: "Your membership is being reviewed. The club opens here once it is approved."
        ) {
            Button("Log out") { Task { await session.logOut() } }
                .buttonStyle(.secondary)
        }
        // Opens by itself once they are approved.
        .task {
            while (try? await Task.sleep(for: .seconds(60))) != nil {
                await session.reloadMe()
            }
        }
        .onChange(of: scenePhase) { _, phase in
            if phase == .active { Task { await session.reloadMe() } }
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
        // By itself too, less and less often (user decision 2026-12-25).
        .task {
            var pause = 3
            while !Task.isCancelled {
                try? await Task.sleep(for: .seconds(pause))
                guard !Task.isCancelled else { return }
                await session.restore()
                pause = min(60, pause * 2)
            }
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
