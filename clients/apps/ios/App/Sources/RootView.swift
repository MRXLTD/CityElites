import DesignSystem
import SwiftUI

enum AppTab: String, CaseIterable {
    case home, discover, bookings, inbox, me
}

/// The creator's tabs. On iOS 26 and later the system draws its Liquid Glass
/// tab bar; on iOS 17–25 the bar is frosted (DesignSystem.frostedTabBar).
struct RootView: View {
    @Environment(\.theme) private var theme
    @State private var tab: AppTab = LaunchOptions.tab
    @State private var showsCard = LaunchOptions.showsCard

    var body: some View {
        TabView(selection: $tab) {
            HomeScreen(showsCard: $showsCard)
                .frostedTabBar()
                .tabItem { Label("Home", systemImage: "house") }
                .tag(AppTab.home)
            DiscoverScreen()
                .frostedTabBar()
                .tabItem { Label("Discover", systemImage: "safari") }
                .tag(AppTab.discover)
            BookingsScreen(showsCard: $showsCard)
                .frostedTabBar()
                .tabItem { Label("Bookings", systemImage: "ticket") }
                .tag(AppTab.bookings)
            InboxScreen()
                .frostedTabBar()
                .tabItem { Label("Inbox", systemImage: "bubble.left.and.bubble.right") }
                .tag(AppTab.inbox)
            MeScreen()
                .frostedTabBar()
                .tabItem { Label("Me", systemImage: "person") }
                .tag(AppTab.me)
        }
        .fullScreenCover(isPresented: $showsCard) {
            MyCardScreen()
        }
    }
}
