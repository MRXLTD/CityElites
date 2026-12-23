import DesignSystem
import SwiftUI

enum HouseTab: String, CaseIterable { case desk, invitations, requests, inbox, me }

/// The brand's tabs, built like the creator's (RootView): Desk, Invitations,
/// Requests, Inbox and Me. The Club opens from the Desk: a phone's tab bar
/// holds five, and a sixth would hide behind "More".
struct BrandRootView: View {
    @Environment(Session.self) private var session
    @State private var badge = InboxBadge()
    @State private var tab = HouseTab.desk
    @State private var scope = BookingsScreen.Scope.requests
    /// Bumped to rebuild a tab at its first screen (as RootView).
    @State private var generation: [HouseTab: Int] = [:]

    private var selection: Binding<HouseTab> {
        Binding(get: { tab }, set: { new in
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
            DeskScreen(open: { list in
                scope = list
                selection.wrappedValue = .requests
            })
            .id(generation[.desk, default: 0])
            .frostedTabBar()
            .tabItem { Label("Desk", systemImage: "house") }
            .tag(HouseTab.desk)
            InvitationsScreen()
                .id(generation[.invitations, default: 0])
                .frostedTabBar()
                .tabItem { Label("Invitations", systemImage: "envelope.open") }
                .tag(HouseTab.invitations)
            BookingsScreen(showsCard: .constant(false), scope: $scope, forBrand: true)
                .id(generation[.requests, default: 0])
                .frostedTabBar()
                .tabItem { Label("Requests", systemImage: "calendar") }
                .tag(HouseTab.requests)
            InboxScreen(showsCard: .constant(false), badge: badge)
                .id(generation[.inbox, default: 0])
                .frostedTabBar()
                .tabItem { Label("Inbox", systemImage: "bubble.left.and.bubble.right") }
                .badge(badge.total)
                .tag(HouseTab.inbox)
            MeScreen(showsCard: .constant(false))
                .id(generation[.me, default: 0])
                .frostedTabBar()
                .tabItem { Label("Me", systemImage: "person") }
                .tag(HouseTab.me)
        }
        .task { await badge.watch(session) }
    }
}
