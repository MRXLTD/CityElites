import Foundation

/// Stand-in content for the skeleton, so each screen shows its real layout.
/// Replaced by the API (`/api/v1`) screen by screen.
enum Sample {
    struct Invitation: Identifiable {
        let id: Int
        let title: String
        let brand: String
        let rewards: String
        let tag: String?
    }

    struct Booking: Identifiable {
        let id: Int
        let title: String
        let brand: String
        let when: String
        let status: String
        let needsYou: Bool
    }

    struct Thread: Identifiable {
        let id: Int
        let name: String
        let last: String
        let time: String
        let unread: Int
    }

    static let member = "Leo Marin"
    static let handle = "leomarin"
    static let cardNumber = "4821 0937"

    /// The preview's member card (`GET /me/card` in a signed-in build).
    static let card = MemberCardData(
        code: "MLEOM", number: "48210937", name: member, handle: handle, imageUrl: nil,
        memberSince: "2026-12-01T09:00:00Z", tier: "insider", badge: nil, completed: 12,
        finish: "lime", shimmer: "sheen", url: "https://example.com/MLEOM"
    )

    static let invitations: [Invitation] = [
        .init(id: 1, title: "Tasting menu for two", brand: "Old Town Wine Room", rewards: "Experience", tag: "New"),
        .init(id: 2, title: "Spa morning", brand: "Harbour Baths", rewards: "Experience + Gift card", tag: nil),
        .init(id: 3, title: "Autumn collection shoot", brand: "Linen Atelier", rewards: "Product", tag: "New"),
        .init(id: 4, title: "Chef's table", brand: "Kalnciema Kitchen", rewards: "Experience", tag: nil),
    ]

    static let bookings: [Booking] = [
        .init(id: 1, title: "Tasting menu for two", brand: "Old Town Wine Room", when: "Sat, 19 Dec · 19:30", status: "Confirmed", needsYou: false),
        .init(id: 2, title: "Spa morning", brand: "Harbour Baths", when: "Tue, 22 Dec · Any time", status: "Show your card", needsYou: true),
        .init(id: 3, title: "Chef's table", brand: "Kalnciema Kitchen", when: "Fri, 8 Jan · 20:00", status: "Requested", needsYou: false),
    ]

    static let threads: [Thread] = [
        .init(id: 1, name: "Old Town Wine Room", last: "See you on Saturday! Ask for Anna at the bar.", time: "18:42", unread: 2),
        .init(id: 2, name: "Harbour Baths", last: "Your morning slot is confirmed.", time: "Yesterday", unread: 0),
        .init(id: 3, name: "Linen Atelier", last: "Thanks for the request, we'll reply soon.", time: "Mon", unread: 0),
    ]
}
