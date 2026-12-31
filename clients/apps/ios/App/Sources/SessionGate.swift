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
        case let .offline(trouble): return OfflineScreen(trouble: trouble).boxed()
        case let .signedIn(me): return Self.first(for: me)
        }
    }

    private static func first(for me: Me) -> AnyView {
        switch me.door {
        case .suspended: return SuspendedScreen(me: me).boxed()
        case .pending: return PendingScreen(email: me.email).boxed()
        case .declined: return DeclinedScreen(me: me).boxed()
        case .welcome: return WelcomeScreen(me: me).boxed()
        case .setup: return SetupScreen(me: me).boxed()
        case .welcomeBack: return WelcomeBackScreen(me: me).boxed()
        case nil: return me.isBrand ? BrandRootView().boxed() : RootView().boxed()
        }
    }

    private var preview: AnyView {
        switch LaunchOptions.door {
        case "pending": return PendingScreen(email: Sample.me.email).boxed()
        case "away": return OfflineScreen(trouble: .away).boxed()
        case "broken": return OfflineScreen(trouble: .broken).boxed()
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

/// The one look of the pages that stand alone (the web's `DoorPage`, user decision 2026-12-30):
/// plain black, or white in light mode, no logo, no photo, no icons, everything at the bottom left.
struct DoorPage<Actions: View>: View {
    let title: String
    let lead: String
    @ViewBuilder let actions: Actions

    var body: some View {
        LoginPage(step: 0, plain: true) {
            VStack(alignment: .leading, spacing: 28) {
                LoginHeading(title: title, lead: lead)
                VStack(spacing: 12) { actions }
            }
        }
    }
}

/// While our team has to answer, the account is asked for again every 10 seconds, and when the app comes back.
struct AsksAgain: ViewModifier {
    @Environment(Session.self) private var session
    @Environment(\.scenePhase) private var scenePhase

    func body(content: Content) -> some View {
        content
            .task {
                while (try? await Task.sleep(for: .seconds(10))) != nil {
                    await session.reloadMe()
                }
            }
            .onChange(of: scenePhase) { _, phase in
                if phase == .active { Task { await session.reloadMe() } }
            }
    }
}

/// Under review, creators and brands alike, until our team has answered; the app opens from here by itself.
struct PendingScreen: View {
    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme
    let email: String

    var body: some View {
        // On the login's film, so it is dark whatever the member chose (user decision 2026-12-31).
        LoginPage(step: 0) {
            VStack(alignment: .leading, spacing: 28) {
                LoginHeading(title: tr("Under review"), lead: tr("Thank you for asking to join. We look at every request ourselves, and will write to \(email) as soon as we have an answer."))
                VStack(spacing: 12) {
                    Button(tr("Log out")) { Task { await session.logOut() } }
                        .buttonStyle(.primary)
                        .disabled(session.isWorking)
                    ChangeBrand()
                        .font(.footnote)
                        .foregroundStyle(theme.dark.fgMuted)
                        .buttonStyle(.plain)
                }
            }
        }
        .environment(\.theme, theme.dark)
        .environment(\.colorScheme, .dark)
        .modifier(AsksAgain())
    }
}

/// A saved login, but no page: no connection, a server that will be right back, or something that broke.
struct OfflineScreen: View {
    @Environment(Session.self) private var session
    let trouble: Session.Trouble
    @State private var trying = false

    private var title: String {
        switch trouble {
        case .offline: return tr("You’re offline")
        case .away: return tr("We’ll be right back")
        case .broken: return tr("Something broke")
        }
    }

    private var lead: String {
        switch trouble {
        case .offline: return tr("The app opens by itself once you’re connected.")
        case .away: return tr("Something isn’t working on our side. This page tries again by itself.")
        case .broken: return tr("It’s our fault, not yours, and we have been told. Trying again usually helps.")
        }
    }

    var body: some View {
        DoorPage(title: title, lead: lead) {
            Button(trying ? tr("Trying again") : tr("Try again")) {
                trying = true
                Task {
                    await session.restore()
                    trying = false
                }
            }
            .buttonStyle(.primary)
            .disabled(trying)
            Button(tr("Log out")) { Task { await session.logOut() } }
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
