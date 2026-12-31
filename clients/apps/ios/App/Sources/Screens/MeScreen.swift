import DesignSystem
import SwiftUI

/// Me: the account (and the brands of one login, where it may hold several), then
/// Your profile, Manage team and Manage locations (brands), App settings, Card
/// settings (creators) or Your plan (brands), Privacy & security and Support, as
/// the web's /settings.
struct MeScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool
    /// New messages and updates of their other brands.
    var elsewhere = 0
    /// Answers from support that were not read yet (user decision 2026-12-30).
    @Environment(InboxBadge.self) private var badge: InboxBadge?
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
                                Text(tr("View my profile"))
                                    .font(.footnote)
                                    .foregroundStyle(theme.accent)
                            }
                        }
                        .padding(.vertical, 6)
                    }
                    .listRowBackground(theme.surface)
                    if session.shown?.severalBrands == true, let brands = session.shown?.brands { brandsRow(brands.count) }
                }

                // Order (user decisions 2026-12-26 and 31).
                Section {
                    link(tr("Your profile"), "person.crop.circle", .account)
                    if session.shown?.isBrand == true {
                        // Staff look after invitations and bookings; the brand itself is its managers' (user decision 2026-12-30).
                        if isManager {
                        link(tr("Manage team"), "person.2", .team)
                        link(tr("Manage locations"), "mappin.and.ellipse", .locations)
                        }
                    }
                    link(tr("App settings"), "slider.horizontal.3", .appSettings)
                    if session.shown?.isBrand != true { link(tr("Card settings"), "person.text.rectangle", .cardSettings) }
                    if session.shown?.isBrand == true, isManager { planRow }
                    link(tr("Privacy & security"), "lock", .privacy)
                    link(SupportText.team(session.shown), "bubble.left.and.text.bubble.right", .support, count: badge?.support ?? 0)
                }

                Section(tr("This build")) {
                    link(tr("Server check"), "antenna.radiowaves.left.and.right", .server)
                    LabeledContent(tr("Version"), value: AppConfig.version)
                        .listRowBackground(theme.surface)
                }

                if session.shown != nil {
                    // A small link in the middle, like "Leave" (user decisions 2026-12-19 and 30).
                    Section {
                        Button {
                            Task { await session.logOut() }
                        } label: {
                            QuietLabel(tr("Log out"))
                        }
                        .buttonStyle(.plain)
                        .disabled(session.isWorking)
                        .listRowBackground(Color.clear)
                        .listRowInsets(EdgeInsets())
                    }
                    // As close to the last block as its words are to each other (user decision 2026-12-30).
                    .listSectionSpacing(8)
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

    private var isManager: Bool { session.shown?.access != "staff" }
    private var name: String { session.shown?.displayName ?? Sample.member }
    private var username: String { session.shown?.username ?? Sample.handle }

    /// Which brands this login works for (user decision 2026-12-25): change over, or add one.
    private func brandsRow(_ count: Int) -> some View {
        Button { showsBrands = true } label: {
            HStack(spacing: 10) {
                Label(tr("Your brands"), systemImage: "arrow.left.arrow.right")
                Spacer(minLength: 8)
                if elsewhere > 0 { Pill(tr("\(elsewhere) new"), tone: .accent) }
                if count > 1 { Text("\(count)").foregroundStyle(theme.fgMuted) }
                Image(systemName: "chevron.up.chevron.down").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
            }
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .listRowBackground(theme.surface)
    }

    private func link(_ title: String, _ systemImage: String, _ route: AppRoute, count: Int = 0) -> some View {
        NavigationLink(value: route) {
            HStack {
                Label(title, systemImage: systemImage)
                if count > 0 {
                    Spacer(minLength: 8)
                    RedCount(count, label: tr("\(count) new"))
                }
            }
        }
        .listRowBackground(theme.surface)
    }

    /// The website's page in a drawer; the row looks like the others.
    private var planRow: some View {
        Button { WebDrawer.openPlan(session) } label: {
            HStack {
                Label(tr("Your plan"), systemImage: "creditcard")
                Spacer(minLength: 8)
                Image(systemName: "chevron.forward").font(.footnote.weight(.semibold)).foregroundStyle(.tertiary).accessibilityHidden(true)
            }
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .listRowBackground(theme.surface)
    }

    private static var startPath: [AppRoute] {
        if LaunchOptions.opensSettings { return [.appSettings] }
        switch LaunchOptions.openMePage {
        case "account": return [.account]
        case "card-settings": return [.cardSettings]
        case "privacy", "password": return [.privacy]
        case "terms": return [.privacy, .legal(.terms)]
        case "support": return [.support]
        case "about": return [.account, .about]
        case "support-thread": return [.supportTicket("TCARD")]
        case "leave": return [.account, .leave]
        case "server": return [.server]
        case "profile": return [.profile(Sample.handle)]
        default: return []
        }
    }
}
