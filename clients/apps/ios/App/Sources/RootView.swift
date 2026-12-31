import DesignSystem
import SwiftUI

enum AppTab: String, CaseIterable {
    case home, bookings, discover, inbox, me
}

/// The creator's tabs, Discover in the middle (user decision 2026-12-26). On iOS 26 and later the system draws its Liquid Glass
/// tab bar; on iOS 17–25 the bar is frosted (DesignSystem.frostedTabBar).
struct RootView: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var badge = InboxBadge()
    @State private var tab: AppTab = LaunchOptions.tab
    @State private var showsCard = LaunchOptions.showsCard
    @State private var bookingsScope: BookingsScreen.Scope? = LaunchOptions.bookingsScope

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
            page(.home, HomeScreen(showsCard: $showsCard, open: { scope in
                if let scope { bookingsScope = scope; selection.wrappedValue = .bookings } else { selection.wrappedValue = .discover }
            }))
                .tabItem { Label(tr("Home"), systemImage: "house") }
                .tag(AppTab.home)
            page(.bookings, BookingsScreen(showsCard: $showsCard, scope: $bookingsScope, browse: { selection.wrappedValue = .discover }))
                .tabItem { Label(tr("Bookings"), systemImage: "calendar") }
                .badge(badge.bookings)
                .tag(AppTab.bookings)
            page(.discover, DiscoverScreen(showsCard: $showsCard))
                .tabItem { Label(tr("Discover"), systemImage: "safari") }
                .tag(AppTab.discover)
            page(.inbox, InboxScreen(showsCard: $showsCard, badge: badge))
                .tabItem { Label(tr("Inbox"), systemImage: "bubble.left.and.bubble.right") }
                .badge(badge.messages)
                .tag(AppTab.inbox)
            page(.me, MeScreen(showsCard: $showsCard))
                .tabItem { Label(tr("Me"), systemImage: "person") }
                // Our team has answered (user decision 2026-12-30): a dot, the number is beside Member support.
                .badge(badge.support > 0 ? Text(" ") : nil)
                .tag(AppTab.me)
        }
        .fullScreenCover(isPresented: $showsCard) {
            MyCardScreen()
        }
        .environment(badge)
        .task { await badge.watch(session) }
        .takesPush(badge, open: open)
        .onChange(of: session.linked, initial: true) { _, linked in
            guard let linked else { return }
            session.linked = nil
            open(linked)
        }
        .task { await LaunchOptions.scrollPage() }
    }

    /// One tab, boxed: five whole screens as one type overflowed a phone's stack (0.14.0).
    private func page(_ tab: AppTab, _ screen: some View) -> AnyView {
        screen
            .boxed()
            .id(generation[tab, default: 0])
            .environment(\.tabStart, start(of: tab))
            .frostedTabBar()
            .boxed()
    }

    private func start(of tab: AppTab) -> TabStart {
        opened?.tab == tab ? opened?.start ?? TabStart() : TabStart()
    }

    /// A tapped notice, or "Open in the app" of an email: the very page, on top of the list it belongs to.
    private func open(_ url: String) {
        let route = ActivityAPI.route(url, brand: false)
        let to: AppTab
        switch route {
        case .booking, .bookingStep, .pastBookings, .completedBookings: to = .bookings
        case .invitation: to = .discover
        case .thread: to = .inbox
        case .supportTicket, .support, .account, .accountAt, .about, .cardSettings, .appSettings, .privacy, .leave: to = .me
        case .some: to = .home
        case nil: to = Self.lists[ActivityAPI.section(url)] ?? .home
        }
        showsCard = route == nil && ActivityAPI.section(url) == "card"
        opened = (tab: to, start: TabStart(route: route))
        generation[to, default: 0] += 1
        tab = to
    }

    private static let lists: [String: AppTab] = ["bookings": .bookings, "requests": .bookings, "discover": .discover, "explore": .discover, "inbox": .inbox, "me": .me, "settings": .me]
}
