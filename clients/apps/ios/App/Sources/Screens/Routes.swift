import SwiftUI

/// Pages any tab can open: a booking, an invitation, a conversation, a
/// profile, and the account's own pages.
enum AppRoute: Hashable {
    case booking(String)
    case invitation(String)
    case thread(String)
    case profile(String)
    case account
    case activity
    case cardSettings
    case appSettings
    case server
    case leave
    case support
    case supportNew
    case supportTicket(String)
}

extension View {
    /// The pages behind `AppRoute`, for a tab's NavigationStack.
    func appRoutes(showsCard: Binding<Bool>) -> some View {
        navigationDestination(for: AppRoute.self) { route in
            switch route {
            case .booking(let code): BookingScreen(code: code, showsCard: showsCard)
            case .invitation(let code): InvitationScreen(code: code)
            case .thread(let code): ThreadScreen(code: code)
            case .profile(let username): ProfileScreen(username: username)
            case .account: AccountScreen()
            case .activity: ActivityScreen()
            case .cardSettings: CardSettingsScreen(showsCard: showsCard)
            case .appSettings: AppSettingsScreen()
            case .server: ServerCheckScreen()
            case .leave: LeaveScreen()
            case .support: SupportScreen()
            case .supportNew: SupportNewScreen()
            case .supportTicket(let code): SupportThreadScreen(code: code)
            }
        }
    }
}
