import DesignSystem
import SwiftUI

/// Me: the account (and the brands of one login, where it may hold several), then
/// Your profile, Card settings (creators) or Manage team and Manage locations
/// (brands), App settings, Your plan (brands), Privacy & security and Support, as
/// the web's /settings.
struct MeScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool
    /// New messages and updates of their other brands.
    var elsewhere = 0
    @State private var showsBrands = false
    @State private var path: [AppRoute] = LaunchOptions.slidesIn ? [] : MeScreen.startPath

    var body: some View {
        NavigationStack(path: $path) {
            List {
                Section {
                    NavigationLink(value: AppRoute.profile(username)) {
                        HStack(spacing: 16) {
                            Avatar(name: name, imageURL: session.shown?.imageURL, size: 72, elite: session.shown?.elite == true)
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
                    if session.shown?.severalBrands == true, let brands = session.shown?.brands { brandsRow(brands.count) }
                }

                // Order (user decision 2026-12-26).
                Section {
                    link("Your profile", "person.crop.circle", .account)
                    if session.shown?.isBrand == true {
                        link("Manage team", "person.2", .team)
                        link("Manage locations", "mappin.and.ellipse", .locations)
                    } else {
                        link("Card settings", "person.text.rectangle", .cardSettings)
                    }
                    link("App settings", "slider.horizontal.3", .appSettings)
                    if session.shown?.isBrand == true { link("Your plan", "creditcard", .plan) }
                    link("Privacy & security", "lock", .privacy)
                    link(SupportText.team(session.shown), "bubble.left.and.text.bubble.right", .support)
                }

                Section("This build") {
                    link("Server check", "antenna.radiowaves.left.and.right", .server)
                    LabeledContent("Version", value: AppConfig.version)
                        .listRowBackground(theme.surface)
                }

                if session.shown != nil {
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
            .topGlass()
            .scrollContentBackground(.hidden)
            .background(theme.bg)
            .foregroundStyle(theme.fg)
            .toolbar(.hidden, for: .navigationBar)
            .sheet(isPresented: $showsBrands) { BrandsSheet() }
            .appRoutes(showsCard: $showsCard, path: $path)
            .task {
                guard LaunchOptions.slidesIn, path.isEmpty else { return }
                try? await Task.sleep(for: .milliseconds(1200))
                for route in Self.startPath { path.append(route) }
            }
        }
    }

    private var name: String { session.shown?.displayName ?? Sample.member }
    private var username: String { session.shown?.username ?? Sample.handle }

    /// Which brands this login works for (user decision 2026-12-25): change over, or add one.
    private func brandsRow(_ count: Int) -> some View {
        Button { showsBrands = true } label: {
            HStack(spacing: 10) {
                Label("Your brands", systemImage: "arrow.left.arrow.right")
                Spacer(minLength: 8)
                if elsewhere > 0 { Pill("\(elsewhere) new", tone: .accent) }
                if count > 1 { Text("\(count)").foregroundStyle(theme.fgMuted) }
                Image(systemName: "chevron.up.chevron.down").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
            }
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .listRowBackground(theme.surface)
    }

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
        case "card-settings": return [.cardSettings]
        case "privacy", "password": return [.privacy]
        case "terms": return [.privacy, .legal(.terms)]
        case "support", "support-empty": return [.support]
        case "support-new": return [.support, .supportNew]
        case "support-thread": return [.support, .supportTicket("TCARD")]
        case "leave": return [.account, .leave]
        case "server": return [.server]
        case "profile": return [.profile(Sample.handle)]
        default: return []
        }
    }
}
