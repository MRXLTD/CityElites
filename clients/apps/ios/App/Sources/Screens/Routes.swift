import SwiftUI

/// Pages any tab can open: a booking, an invitation, a conversation.
enum AppRoute: Hashable {
    case booking(String)
    case invitation(String)
    case thread(String)
    case profile(String)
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
            }
        }
    }
}
