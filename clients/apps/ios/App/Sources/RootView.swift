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
    @State private var unread = 0
    @State private var tab: AppTab = LaunchOptions.tab
    @State private var showsCard = LaunchOptions.showsCard
    @State private var bookingsScope: BookingsScreen.Scope = LaunchOptions.bookingsScope

    var body: some View {
        TabView(selection: $tab) {
            HomeScreen(showsCard: $showsCard, open: { scope in
                if let scope { bookingsScope = scope; tab = .bookings } else { tab = .discover }
            })
                .frostedTabBar()
                .tabItem { Label("Home", systemImage: "house") }
                .tag(AppTab.home)
            DiscoverScreen(showsCard: $showsCard)
                .frostedTabBar()
                .tabItem { Label("Discover", systemImage: "safari") }
                .tag(AppTab.discover)
            BookingsScreen(showsCard: $showsCard, scope: $bookingsScope)
                .frostedTabBar()
                .tabItem { Label("Bookings", systemImage: "calendar") }
                .tag(AppTab.bookings)
            InboxScreen(showsCard: $showsCard)
                .frostedTabBar()
                .tabItem { Label("Inbox", systemImage: "bubble.left.and.bubble.right") }
                .badge(unread)
                .tag(AppTab.inbox)
            MeScreen(showsCard: $showsCard)
                .frostedTabBar()
                .tabItem { Label("Me", systemImage: "person") }
                .tag(AppTab.me)
        }
        .fullScreenCover(isPresented: $showsCard) {
            MyCardScreen()
        }
        // The Inbox badge: unread messages, checked every 20 seconds (as on the web).
        .task {
            while !Task.isCancelled {
                if let count = try? await InboxAPI.unread(session: session) {
                    // A new message somewhere: the chime, when the member wants it.
                    if count > unread, session.me?.notificationSoundEnabled == true, !Task.isCancelled { Chime.play() }
                    unread = count
                }
                try? await Task.sleep(for: .seconds(20))
            }
        }
    }
}
