import SwiftUI

/// Pages any tab can open: a booking, an invitation, a conversation, a
/// profile, and the account's own pages.
enum AppRoute: Hashable {
    case booking(String)
    case invitation(String)
    case thread(String)
    case profile(String)
    case account
    // A brand's own pages.
    case houseInvitation(String)
    case locations
    case team
    case plan
    case club
    case scan
    case cardSettings
    case appSettings
    case privacy
    case legal(LegalPage)
    case server
    case leave
    case support
    case supportNew
    case supportTicket(String)
}

/// Opens another page on this tab's stack from code (after an action, not a tap
/// on a link).
struct OpenRoute: Sendable {
    var push: @MainActor @Sendable (AppRoute) -> Void = { _ in }

    @MainActor
    func callAsFunction(_ route: AppRoute) { push(route) }
}

private struct OpenRouteKey: EnvironmentKey {
    static let defaultValue = OpenRoute()
}

/// Where a tab begins when a notice was tapped: a page on top of its list, or the Inbox on its Updates.
struct TabStart: Equatable {
    var route: AppRoute?
    var showsUpdates = false
}

private struct TabStartKey: EnvironmentKey {
    static let defaultValue = TabStart()
}

extension EnvironmentValues {
    var openRoute: OpenRoute {
        get { self[OpenRouteKey.self] }
        set { self[OpenRouteKey.self] = newValue }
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
    let showsCard: Binding<Bool>
    let path: Binding<[AppRoute]>
    @State private var hasStarted = false

    func body(content: Content) -> some View {
        content
            .navigationDestination(for: AppRoute.self) { route in
                page(route)
                    .environment(\.openRoute, OpenRoute { path.wrappedValue.append($0) })
            }
            .onAppear {
                guard !hasStarted, let route = start.route else { return }
                hasStarted = true
                path.wrappedValue = [route]
            }
    }

    @ViewBuilder
    private func page(_ route: AppRoute) -> some View {
        switch route {
        case .booking(let code): BookingScreen(code: code, showsCard: showsCard)
        case .invitation(let code): InvitationScreen(code: code)
        case .thread(let code): ThreadScreen(code: code)
        case .profile(let username): ProfileScreen(username: username)
        case .account: AccountScreen()
        case .houseInvitation(let code): HouseInvitationScreen(code: code)
        case .locations: LocationsScreen()
        case .team: TeamScreen()
        case .plan: PlanScreen()
        case .club: ClubScreen()
        case .scan: ScanScreen()
        case .cardSettings: CardSettingsScreen(showsCard: showsCard)
        case .appSettings: AppSettingsScreen()
        case .privacy: PrivacyScreen()
        case .legal(let page): LegalScreen(page: page)
        case .server: ServerCheckScreen()
        case .leave: LeaveScreen()
        case .support: SupportScreen()
        case .supportNew: SupportNewScreen()
        case .supportTicket(let code): SupportThreadScreen(code: code)
        }
    }
}
