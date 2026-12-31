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
    @State private var scope: BookingsScreen.Scope?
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
            page(.desk, DeskScreen(open: openList))
            .tabItem { Label(tr("Home"), systemImage: "house") }
            .tag(HouseTab.desk)
            page(.invitations, InvitationsScreen())
                .tabItem { Label(tr("Invitations"), systemImage: "envelope.open") }
                .tag(HouseTab.invitations)
            page(.requests, BookingsScreen(showsCard: .constant(false), scope: $scope, forBrand: true))
                .tabItem { Label(tr("Bookings"), systemImage: "calendar") }
                .badge(badge.bookings)
                .tag(HouseTab.requests)
            page(.inbox, InboxScreen(showsCard: .constant(false), badge: badge))
                .tabItem { Label(tr("Inbox"), systemImage: "bubble.left.and.bubble.right") }
                .badge(badge.messages)
                .tag(HouseTab.inbox)
            page(.me, MeScreen(showsCard: .constant(false), elsewhere: badge.elsewhere))
                .tabItem { Label(tr("Me"), systemImage: "person") }
                // How many answers from our team wait (user decision 2026-12-31); a dot for something new in another of their brands.
                .badge(badge.support > 0 ? Text("\(badge.support)") : badge.elsewhere > 0 ? Text(" ") : nil)
                .tag(HouseTab.me)
        }
        .environment(badge)
        .environment(\.openList, OpenList { openList($0) })
        .task { await badge.watch(session) }
        .takesPush(badge, open: open)
        .onChange(of: session.linked, initial: true) { _, linked in
            guard let linked else { return }
            session.linked = nil
            open(linked)
        }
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

    private func openList(_ list: BookingsScreen.Scope) {
        scope = list
        selection.wrappedValue = .requests
    }

    /// A tapped notice, or "Open in the app" of an email: the very page, on top of the list it belongs to.
    private func open(_ url: String) {
        let route = ActivityAPI.route(url, brand: true)
        if route == .plan { return WebDrawer.openPlan(session) }
        let to: HouseTab
        switch route {
        case .booking, .bookingStep, .pastBookings, .completedBookings: to = .requests
        case .houseInvitation, .editInvitation: to = .invitations
        case .thread: to = .inbox
        case .supportTicket, .support, .locations, .team, .account, .accountAt, .about, .appSettings, .privacy, .leave: to = .me
        case .some: to = .desk
        case nil: to = Self.lists[ActivityAPI.section(url)] ?? .desk
        }
        opened = (tab: to, start: TabStart(route: route))
        generation[to, default: 0] += 1
        tab = to
    }

    private static let lists: [String: HouseTab] = ["requests": .requests, "bookings": .requests, "invitations": .invitations, "inbox": .inbox, "me": .me, "settings": .me, "house": .me]
}
