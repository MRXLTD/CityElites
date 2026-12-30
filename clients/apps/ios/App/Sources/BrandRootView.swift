import DesignSystem
import SwiftUI

enum HouseTab: String, CaseIterable { case desk, invitations, requests, inbox, me }

/// The brand's tabs, built like the creator's (RootView): Desk, Invitations,
/// Requests, Inbox and Me. The Club opens from Home: a phone's tab bar
/// holds five, and a sixth would hide behind "More".
struct BrandRootView: View {
    @Environment(Session.self) private var session
    @State private var badge = InboxBadge()
    @State private var tab = HouseTab.desk
    @State private var scope = BookingsScreen.Scope.requests
    /// Bumped to rebuild a tab at its first screen (as RootView).
    @State private var generation: [HouseTab: Int] = [:]
    /// The tab a tapped notice opened, and where it begins.
    @State private var opened: (tab: HouseTab, start: TabStart)?

    private var selection: Binding<HouseTab> {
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
            page(.desk, DeskScreen(open: { list in
                scope = list
                selection.wrappedValue = .requests
            }))
            .tabItem { Label("Home", systemImage: "house") }
            .tag(HouseTab.desk)
            page(.invitations, InvitationsScreen())
                .tabItem { Label("Invitations", systemImage: "envelope.open") }
                .tag(HouseTab.invitations)
            page(.requests, BookingsScreen(showsCard: .constant(false), scope: $scope, forBrand: true))
                .tabItem { Label("Bookings", systemImage: "calendar") }
                .badge(badge.bookings)
                .tag(HouseTab.requests)
            page(.inbox, InboxScreen(showsCard: .constant(false), badge: badge))
                .tabItem { Label("Inbox", systemImage: "bubble.left.and.bubble.right") }
                .badge(badge.messages)
                .tag(HouseTab.inbox)
            page(.me, MeScreen(showsCard: .constant(false), elsewhere: badge.elsewhere))
                .tabItem { Label("Me", systemImage: "person") }
                // Our team has answered, or something is new in another of their brands.
                .badge(badge.support + badge.elsewhere > 0 ? Text(" ") : nil)
                .tag(HouseTab.me)
        }
        .environment(badge)
        .task { await badge.watch(session) }
        .takesPush(badge, open: open)
    }

    /// One tab, boxed: five whole screens as one type overflowed a phone's stack (0.14.0).
    private func page(_ tab: HouseTab, _ screen: some View) -> AnyView {
        screen
            .boxed()
            .id(generation[tab, default: 0])
            .environment(\.tabStart, start(of: tab))
            .frostedTabBar()
            .boxed()
    }

    private func start(of tab: HouseTab) -> TabStart {
        opened?.tab == tab ? opened?.start ?? TabStart() : TabStart()
    }

    /// A tapped notice: the page it is about, on top of the list that page belongs to.
    private func open(_ url: String) {
        let route = ActivityAPI.route(url)
        let to: HouseTab
        switch route {
        case .booking: to = .requests
        case .houseInvitation: to = .invitations
        case .supportTicket, .locations: to = .me
        case .profile, .notifications: to = .desk
        default: to = .inbox
        }
        opened = (tab: to, start: TabStart(route: route))
        generation[to, default: 0] += 1
        tab = to
    }
}
