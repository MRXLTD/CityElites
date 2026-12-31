import DesignSystem
import SwiftUI

/// The brand's invitations (the web's /invitations): live, ended or all, in the
/// large cards of Discover (user decision 2026-12-30), swiped like Bookings; the
/// plus publishes a new one.
struct InvitationsScreen: View {
    enum Scope: String, CaseIterable {
        case live, ended, all

        var label: String {
            switch self {
            case .live: return tr("Live")
            case .ended: return tr("Ended")
            case .all: return tr("All")
            }
        }

        var title: String {
            switch self {
            case .live: return tr("Live invitations")
            case .ended: return tr("Ended invitations")
            case .all: return tr("All invitations")
            }
        }

        var empty: String {
            switch self {
            case .live: return tr("No live invitations")
            case .ended: return tr("No ended invitations")
            case .all: return tr("No invitations yet")
            }
        }
    }

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var scope = Scope.live
    /// Each list as last loaded, so a swipe lands on cards, not on a spinner.
    @State private var lists: [Scope: [HouseInvitation]] = [:]
    @State private var failure: String?
    @State private var path: [AppRoute] = []
    @State private var building = false
    /// The plan that has room for more of them at the same time.
    @State private var plan: HouseOptions.Upgrade?

    var body: some View {
        NavigationStack(path: $path) {
            TabPages(
                tr("Invitations"),
                title: scope.title,
                selection: $scope,
                options: Scope.allCases.map { (value: $0, label: $0.label) }
            ) {
                HStack(spacing: 10) {
                    GlassIconButton(tr("New invitation"), systemImage: "plus", accent: true) { building = true }
                    GlassIconButton(tr("Scan a card"), systemImage: "qrcode.viewfinder") { path.append(.scan) }
                }
            } page: { page in
                part { list(page) }
            }
            .background(theme.bg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: .constant(false), path: $path)
            .onAppear { Task { await load() } }
            .onChange(of: scope) {
                failure = nil
                Task { await load() }
            }
            .fullScreenCover(isPresented: $building) {
                BuilderScreen { published in
                    building = false
                    scope = .live
                    path = [.houseInvitation(published.code)]
                }
            }
        }
    }

    private func list(_ page: Scope) -> some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 14) {
                if page == scope, let failure { FormMessage(failure) }
                if let items = lists[page] {
                    if items.isEmpty {
                        EmptyList(systemImage: "envelope.open", title: page.empty,
                                  message: tr("Publish an invitation so creators can request a spot."),
                                  action: (tr("New invitation"), { building = true }))
                    }
                    ForEach(items) { item in
                        NavigationLink(value: AppRoute.houseInvitation(item.code)) {
                            PhotoCard(.large, title: item.title,
                                      facts: [.init(item.dates ?? tr("No open dates"), systemImage: "calendar"),
                                              .init(item.counts.upcoming == 0 ? tr("None booked") : tr("\(item.counts.upcoming) booked"), systemImage: "person.2")],
                                      tag: tag(item), seed: item.id, image: item.imageURLs.first, muted: !item.isOn)
                        }
                        .buttonStyle(.plain)
                    }
                    // The place beside the ones the plan includes.
                    if page == .live, !items.isEmpty, let plan { UpgradeCard(upgrade: plan) }
                } else if page != scope || failure == nil {
                    LoadingCards(3)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            .padding(.horizontal, 20)
            .padding(.top, 10)
            .padding(.bottom, 32)
        }
        .refreshable { await load() }
        .afterPayment { await load() }
    }

    private func tag(_ i: HouseInvitation) -> PhotoTag? {
        if !i.isOn { return PhotoTag(tr("Paused"), tone: .warning) }
        return i.counts.requests > 0 ? PhotoTag(HouseText.count(i.counts.requests, tr("1 request"), { tr("\($0) requests") }, none: tr("No requests")), tone: .accent) : nil
    }

    private func load() async {
        let wanted = scope
        do {
            lists[wanted] = try await HouseAPI.invitations(wanted.rawValue, session)
            if wanted == scope { failure = nil }
        } catch is CancellationError {
            return
        } catch {
            session.handle(error)
            if wanted == scope { failure = error.localizedDescription }
            return
        }
        plan = (try? await HouseAPI.options(session))?.upgrade("live_invitations")
        // The other lists quietly, once, so they are there when swiped to.
        for other in Scope.allCases where lists[other] == nil {
            guard let loaded = try? await HouseAPI.invitations(other.rawValue, session) else { continue }
            if lists[other] == nil { lists[other] = loaded }
        }
    }
}
