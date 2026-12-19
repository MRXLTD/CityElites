import DesignSystem
import SwiftUI

/// Me: the account, then Profile, Account, Activity, Card Settings (creators)
/// and App Settings, as the web's /me.
struct MeScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool
    @State private var path: [AppRoute] = MeScreen.startPath
    @State private var unread = 0

    var body: some View {
        NavigationStack(path: $path) {
            List {
                Section {
                    NavigationLink(value: AppRoute.profile(username)) {
                        HStack(spacing: 16) {
                            Avatar(name: name, imageURL: session.me?.imageURL, size: 72)
                            VStack(alignment: .leading, spacing: 4) {
                                Text(name)
                                    .displayFont(22)
                                    .foregroundStyle(theme.fg)
                                Text("@\(username)")
                                    .font(.subheadline)
                                    .foregroundStyle(theme.fgMuted)
                                Text("View my profile")
                                    .font(.footnote)
                                    .foregroundStyle(theme.accent)
                            }
                        }
                        .padding(.vertical, 6)
                    }
                    .listRowBackground(theme.surface)
                }

                // Order and words (user decision 2026-12-19).
                Section {
                    NavigationLink(value: AppRoute.activity) {
                        HStack {
                            Label("Recent Activity", systemImage: "bell")
                            Spacer()
                            if unread > 0 {
                                Text("\(unread)")
                                    .font(.caption.weight(.semibold).monospacedDigit())
                                    .foregroundStyle(theme.actionFg)
                                    .padding(.horizontal, 8)
                                    .padding(.vertical, 2)
                                    .background(theme.action, in: Capsule())
                                    .accessibilityLabel("\(unread) unread")
                            }
                        }
                    }
                    .listRowBackground(theme.surface)
                    link("Your profile", "person.crop.circle", .account)
                    if session.me?.isBrand != true {
                        link("Card settings", "person.text.rectangle", .cardSettings)
                    }
                    link("App settings", "slider.horizontal.3", .appSettings)
                    link("Member Support", "bubble.left.and.text.bubble.right", .support)
                }

                Section("This build") {
                    link("Server check", "antenna.radiowaves.left.and.right", .server)
                    LabeledContent("Version", value: AppConfig.version)
                        .listRowBackground(theme.surface)
                }

                if session.me != nil {
                    // A small link, like "Leave" (user decision 2026-12-19).
                    Section {
                        Button {
                            Task { await session.logOut() }
                        } label: {
                            Text("Log out")
                                .font(.footnote)
                                .foregroundStyle(theme.fgMuted)
                        }
                        .disabled(session.isWorking)
                        .listRowBackground(Color.clear)
                    }
                }
            }
            .scrollContentBackground(.hidden)
            .background(theme.bg)
            .foregroundStyle(theme.fg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: $showsCard)
            .task(id: path.count) {
                // Back on Me (after Activity marked everything read): count again.
                if path.isEmpty { unread = await ActivityAPI.unread(session) }
            }
        }
    }

    private var name: String { session.me?.displayName ?? Sample.member }
    private var username: String { session.me?.username ?? Sample.handle }

    private func link(_ title: String, _ systemImage: String, _ route: AppRoute) -> some View {
        NavigationLink(value: route) {
            Label(title, systemImage: systemImage)
        }
        .listRowBackground(theme.surface)
    }

    private static var startPath: [AppRoute] {
        if LaunchOptions.opensSettings { return [.appSettings] }
        switch LaunchOptions.openMePage {
        case "account": return [.account]
        case "activity": return [.activity]
        case "card-settings": return [.cardSettings]
        case "support": return [.support]
        case "support-new": return [.support, .supportNew]
        case "support-thread": return [.support, .supportTicket("TCARD")]
        case "leave": return [.account, .leave]
        case "profile": return [.profile(Sample.handle)]
        default: return []
        }
    }
}
