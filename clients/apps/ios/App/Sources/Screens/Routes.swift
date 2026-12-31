import SwiftUI

/// Pages any tab can open: a booking, an invitation, a conversation, a
/// profile, and the account's own pages.
enum AppRoute: Hashable {
    case booking(String)
    /// ... at what a button of a list was for.
    case bookingStep(String, BookingStep)
    /// What is over.
    case pastBookings
    /// The same, the completed ones alone.
    case completedBookings
    /// A collaboration on somebody's profile, as everybody may see it.
    case past(String)
    case invitation(String)
    case thread(String)
    case profile(String)
    case account
    /// ... at one of its blocks, which lights up twice (user decision 2026-12-30).
    case accountAt(String)
    case about
    // A brand's own pages.
    case houseInvitation(String)
    case editInvitation(String)
    case locations
    case team
    case plan
    case club
    /// Everything creators delivered, of one invitation or of all.
    case content(String?)
    case scan
    case cardSettings
    case appSettings
    case privacy
    case legal(LegalPage)
    case server
    case leave
    case support
    case notifications
    case supportTicket(String)
}

/// Opens another page on this tab's stack from code (after an action, not a tap
/// on a link).
struct OpenRoute: Sendable {
    var push: @MainActor @Sendable (AppRoute) -> Void = { _ in }

    @MainActor
    func callAsFunction(_ route: AppRoute) { push(route) }
}

/// Opens a list of the bookings' tab from anywhere (a brand's invitation: its requests, who comes).
struct OpenList: Sendable {
    var open: @MainActor @Sendable (BookingsScreen.Scope) -> Void = { _ in }

    @MainActor
    func callAsFunction(_ scope: BookingsScreen.Scope) { open(scope) }
}

private struct OpenListKey: EnvironmentKey {
    static let defaultValue = OpenList()
}

private struct OpenRouteKey: EnvironmentKey {
    static let defaultValue = OpenRoute()
}

/// Where a tab begins when a notice was tapped: a page on top of its list.
struct TabStart: Equatable {
    var route: AppRoute?
}

private struct TabStartKey: EnvironmentKey {
    static let defaultValue = TabStart()
}

extension EnvironmentValues {
    var openRoute: OpenRoute {
        get { self[OpenRouteKey.self] }
        set { self[OpenRouteKey.self] = newValue }
    }

    var openList: OpenList {
        get { self[OpenListKey.self] }
        set { self[OpenListKey.self] = newValue }
    }

    var tabStart: TabStart {
        get { self[TabStartKey.self] }
        set { self[TabStartKey.self] = newValue }
    }
}

extension View {
    /// The pages behind `AppRoute`, for a tab's NavigationStack; `path` is that stack's.
    func appRoutes(showsCard: Binding<Bool>, path: Binding<[AppRoute]>) -> some View {
        modifier(AppRoutes(showsCard: showsCard, path: path))
    }
}

private struct AppRoutes: ViewModifier {
    @Environment(\.tabStart) private var start
    @Environment(Session.self) private var session
    let showsCard: Binding<Bool>
    let path: Binding<[AppRoute]>
    @State private var hasStarted = false

    func body(content: Content) -> some View {
        content
            .environment(\.openRoute, OpenRoute { open($0) })
            .navigationDestination(for: AppRoute.self) { route in
                page(route)
                    .environment(\.openRoute, OpenRoute { open($0) })
            }
            .onAppear {
                guard !hasStarted, let route = start.route else { return }
                hasStarted = true
                path.wrappedValue = [route]
            }
    }

    /// Your plan is the website's page in the drawer, never one of this stack.
    private func open(_ route: AppRoute) {
        if route == .plan { WebDrawer.openPlan(session) } else { path.wrappedValue.append(route) }
    }

    private func page(_ route: AppRoute) -> AnyView {
        switch route {
        case .booking(let code): return BookingScreen(code: code, showsCard: showsCard).boxed()
        case .bookingStep(let code, let step): return BookingScreen(code: code, showsCard: showsCard, step: step).boxed()
        case .pastBookings: return PastScreen().boxed()
        case .completedBookings: return PastScreen(kind: "completed").boxed()
        case .past(let code): return PastCollaborationScreen(code: code).boxed()
        case .invitation(let code): return InvitationScreen(code: code).boxed()
        case .thread(let code): return ThreadScreen(code: code).boxed()
        case .profile(let username): return ProfileScreen(username: username).boxed()
        case .account: return AccountScreen().boxed()
        case .accountAt(let block): return AccountScreen(show: block).boxed()
        case .about: return EditAboutScreen().boxed()
        case .houseInvitation(let code): return HouseInvitationScreen(code: code).boxed()
        case .editInvitation(let code): return EditInvitationScreen(code: code).boxed()
        case .locations: return LocationsScreen().boxed()
        case .team: return TeamScreen().boxed()
        case .plan: return EmptyView().boxed()
        case .club: return ClubScreen().boxed()
        case .content(let code): return HouseContentScreen(invitation: code).boxed()
        case .scan: return ScanScreen().boxed()
        case .cardSettings: return CardSettingsScreen(showsCard: showsCard).boxed()
        case .appSettings: return AppSettingsScreen().boxed()
        case .privacy: return PrivacyScreen().boxed()
        case .legal(let page): return LegalScreen(page: page).boxed()
        case .server: return ServerCheckScreen().boxed()
        case .leave: return LeaveScreen().boxed()
        case .support: return SupportScreen().boxed()
        case .notifications: return NotificationsScreen().boxed()
        case .supportTicket(let code): return SupportThreadScreen(code: code).boxed()
        }
    }
}
