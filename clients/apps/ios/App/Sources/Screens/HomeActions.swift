import DesignSystem
import SwiftUI

/// At the top right of Home, for creators and brands: the bell with how many
/// notifications are new, and one's own photo, the way to the profile (user
/// decision 2026-12-30).
struct HomeActions: View {
    @Environment(Session.self) private var session
    @Environment(InboxBadge.self) private var badge: InboxBadge?
    @Binding var path: [AppRoute]

    var body: some View {
        let name: String = session.shown?.displayName ?? Sample.member
        let news: Int = badge?.updates ?? 0
        HStack(spacing: 10) {
            GlassIconButton(news > 0 ? tr("Notifications, \(news) new") : tr("Notifications"), systemImage: "bell", count: news) { path.append(.notifications) }
            Button {
                path.append(.profile(session.shown?.username ?? Sample.handle))
            } label: {
                Avatar(name: name, imageURL: session.shown?.imageURL, size: 48, elite: session.shown?.elite == true)
                    .contentShape(Circle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel(tr("Your profile"))
        }
    }
}
