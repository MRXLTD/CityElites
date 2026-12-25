import DesignSystem
import SwiftUI

enum AppTab: String, CaseIterable {
    case home, discover, bookings, inbox, me
}

/// The creator's tabs. On iOS 26 and later the system draws its Liquid Glass
/// tab bar; on iOS 17–25 the bar is frosted (DesignSystem.frostedTabBar).
struct RootView: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var badge = InboxBadge()
    @State private var tab: AppTab = LaunchOptions.tab
    @State private var showsCard = LaunchOptions.showsCard
    @State private var bookingsScope: BookingsScreen.Scope = LaunchOptions.bookingsScope

    /// Bumped to rebuild a tab at its first screen: the tab you leave, and a
    /// tab tapped again (user decision 2026-12-19: a tab always opens at its start).
    @State private var generation: [AppTab: Int] = [:]
    /// The tab a tapped notice opened, and where it begins.
    @State private var opened: (tab: AppTab, start: TabStart)?

    private var selection: Binding<AppTab> {
        Binding(get: { tab }, set: { new in
            opened = nil
            if new == tab {
                generation[new, default: 0] += 1
            } else {
                generation[tab, default: 0] += 1
                tab = new
            }
        })
    }

    var body: some View {
        TabView(selection: selection) {
            HomeScreen(showsCard: $showsCard, open: { scope in
                if let scope { bookingsScope = scope; selection.wrappedValue = .bookings } else { selection.wrappedValue = .discover }
            })
                .id(generation[.home, default: 0])
                .environment(\.tabStart, start(of: .home))
                .frostedTabBar()
                .tabItem { Label("Home", systemImage: "house") }
                .tag(AppTab.home)
            DiscoverScreen(showsCard: $showsCard)
                .id(generation[.discover, default: 0])
                .environment(\.tabStart, start(of: .discover))
                .frostedTabBar()
                .tabItem { Label("Discover", systemImage: "safari") }
                .tag(AppTab.discover)
            BookingsScreen(showsCard: $showsCard, scope: $bookingsScope, browse: { selection.wrappedValue = .discover })
                .id(generation[.bookings, default: 0])
                .environment(\.tabStart, start(of: .bookings))
                .frostedTabBar()
                .tabItem { Label("Bookings", systemImage: "calendar") }
                .tag(AppTab.bookings)
            InboxScreen(showsCard: $showsCard, badge: badge)
                .id(generation[.inbox, default: 0])
                .environment(\.tabStart, start(of: .inbox))
                .frostedTabBar()
                .tabItem { Label("Inbox", systemImage: "bubble.left.and.bubble.right") }
                .badge(badge.total)
                .tag(AppTab.inbox)
            MeScreen(showsCard: $showsCard)
                .id(generation[.me, default: 0])
                .environment(\.tabStart, start(of: .me))
                .frostedTabBar()
                .tabItem { Label("Me", systemImage: "person") }
                .tag(AppTab.me)
        }
        .fullScreenCover(isPresented: $showsCard) {
            MyCardScreen()
        }
        .task { await badge.watch(session) }
        .takesPush(badge, open: open)
        .task { await LaunchOptions.scrollPage() }
    }

    private func start(of tab: AppTab) -> TabStart {
        opened?.tab == tab ? opened?.start ?? TabStart() : TabStart()
    }

    /// A tapped notice: the page it is about, on top of the list that page belongs to.
    private func open(_ url: String) {
        let route = ActivityAPI.route(url)
        let to: AppTab
        switch route {
        case .booking: to = .bookings
        case .invitation: to = .discover
        case .supportTicket: to = .me
        case .profile: to = .home
        default: to = .inbox
        }
        showsCard = false
        opened = (tab: to, start: TabStart(route: route, showsUpdates: url.contains("tab=updates")))
        generation[to, default: 0] += 1
        tab = to
    }
}
