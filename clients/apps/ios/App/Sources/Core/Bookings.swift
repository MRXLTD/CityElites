import DesignSystem
import Foundation

/// `CollaborationResource`: one booking (request, booking and chat share its code).
struct Booking: Decodable, Sendable, Identifiable {
    struct Offer: Decodable, Sendable {
        let code: String
        let title: String
        let collaborationType: String?
        let coverUrl: String?
        /// The invitation's photos, description, brief and rewards (servers
        /// before build 45 send none of them).
        let images: [String]?
        let description: String?
        let brief: String?
        let rewards: [Invitation.Reward]?

        var imageURLs: [URL] {
            let list = (images ?? []).isEmpty ? [coverUrl].compactMap { $0 } : (images ?? [])
            return list.compactMap(URL.init(string:))
        }
    }

    struct Brand: Decodable, Sendable {
        let name: String
        let username: String
        let imageUrl: String?
    }

    struct Creator: Decodable, Sendable {
        let name: String?
        let handle: String
        let imageUrl: String?
        /// Followers on every platform together, and which platforms.
        let followers: Int?
        let platforms: [String]?
        let badge: MemberCardData.Badge?
        /// Their photo wears the ring and the crown.
        var isElite: Bool { badge?.isTop == true }
    }

    struct Slot: Decodable, Sendable {
        let id: Int
        let startsAt: String
        let anyTime: Bool
    }

    struct Location: Decodable, Sendable {
        let address: String
        let lat: Double?
        let lng: Double?
    }

    struct Delivery: Decodable, Sendable {
        let url: String?
        let note: String?
        let rounds: Int
    }

    struct Changes: Decodable, Sendable {
        let note: String
        let open: Bool
    }

    struct Rating: Decodable, Sendable {
        let mine: Bool?
        let theirs: Bool?
        let revealed: Bool
    }

    struct Reschedule: Decodable, Sendable {
        let startsAt: String
        let anyTime: Bool
        let byMe: Bool
    }

    struct Option: Decodable, Sendable, Identifiable {
        let id: Int
        let startsAt: String
        let anyTime: Bool
    }

    struct Event: Decodable, Sendable {
        let type: String
        let at: String
        let mine: Bool
        let note: String?
    }

    let id: Int
    let code: String
    let status: String
    let myRole: String?
    let partySize: Int
    let introNote: String?
    let offer: Offer
    let brand: Brand
    let creator: Creator
    let slot: Slot?
    let location: Location?
    let delivery: Delivery?
    let changes: Changes?
    let rating: Rating
    let reschedule: Reschedule?
    let rescheduleOptions: [Option]
    let availableActions: [String]
    let events: [Event]?

    /// Advertisement content the brand signs off (and may send back).
    let contentApproval: Bool?

    /// The signed-in side is the brand: the other side is the creator.
    var isBrandSide: Bool { myRole == "brand" }
    var creatorName: String { creator.name ?? "@\(creator.handle)" }
    var otherName: String { isBrandSide ? creatorName : brand.name }
    var otherUsername: String { isBrandSide ? creator.handle : brand.username }
    var otherImage: URL? { (isBrandSide ? creator.imageUrl : brand.imageUrl).flatMap(URL.init(string:)) }
    /// The creator's photo wears the City Elite ring; a brand's never does.
    var otherIsElite: Bool { isBrandSide && creator.isElite }

    func can(_ action: String) -> Bool { availableActions.contains(action) }

    /// The visit day of a confirmed booking: the card (and the PIN beside it).
    var showsCard: Bool { can("pass") }

    var when: String {
        slot.map { BookingText.slot($0.startsAt, anyTime: $0.anyTime) } ?? "Date to be confirmed"
    }
}

/// A page of a list (`{data, meta}`).
struct Page<Item: Decodable & Sendable>: Decodable, Sendable {
    struct Meta: Decodable, Sendable { let total: Int }
    let data: [Item]
    let meta: Meta?
}

/// `GET /collaborations/counts`: the count bubbles on the list tabs.
struct BookingCounts: Decodable, Sendable {
    let requests: Int
    let today: Int
    let upcoming: Int
    let delivery: Int
}

/// `POST /collaborations/{code}/pass`: a PIN for when the card won't scan.
struct PassPin: Decodable, Sendable {
    let pin: String
    let expiresAt: String
}

struct DeliveryBody: Encodable, Sendable {
    let url: String?
    let note: String?
}

struct ChangesBody: Encodable, Sendable {
    let note: String
}

struct RatingBody: Encodable, Sendable {
    let positive: Bool
}

struct RescheduleBody: Encodable, Sendable {
    let slotId: Int
}

/// The web's words for bookings (en.ts `bookings.*`), in one place.
enum BookingText {
    static func status(_ status: String) -> String {
        switch status {
        case "requested": return "Requested"
        case "waitlisted": return "Waitlisted"
        case "confirmed": return "Confirmed"
        case "checked_in": return "Checked in"
        case "delivered": return "Delivered"
        case "completed": return "Completed"
        case "declined": return "Declined"
        case "expired": return "Expired"
        case "cancelled": return "Cancelled"
        case "no_show": return "No-show"
        case "disputed": return "In review"
        default: return status.capitalized
        }
    }

    static func tone(_ status: String) -> Pill.Tone {
        switch status {
        case "confirmed", "completed", "checked_in": return .positive
        case "declined", "cancelled", "no_show", "expired": return .negative
        default: return .accent
        }
    }

    static func event(_ type: String) -> String {
        switch type {
        case "requested": return "Request sent"
        case "waitlisted": return "Added to the waitlist"
        case "confirmed": return "Confirmed"
        case "promoted": return "A place opened up"
        case "declined": return "Declined"
        case "cancelled": return "Cancelled"
        case "pass_issued": return "Pass created"
        case "pass_burned": return "PIN locked after wrong tries"
        case "checked_in": return "Checked in"
        case "no_show": return "Marked as no-show"
        case "expired": return "Expired"
        case "delivered": return "Delivery submitted"
        case "changes_requested": return "Changes requested"
        case "completed": return "Completed"
        case "auto_released": return "Completed automatically"
        case "reschedule_requested": return "New date proposed"
        case "rescheduled": return "Date changed"
        case "reschedule_declined": return "Date kept"
        case "reschedule_lapsed": return "Proposed date passed"
        case "ratings_revealed": return "Ratings revealed"
        case "rated": return "Rated"
        case "rating_changed": return "Rating corrected"
        default: return type.replacingOccurrences(of: "_", with: " ").capitalized
        }
    }

    /// "Sat 19 Dec · 19:30", or "Sat 19 Dec · Any time". An any-time day is
    /// read in UTC so it never shifts a day (as on the web).
    static func slot(_ iso: String, anyTime: Bool) -> String {
        guard let date = parse(iso) else { return iso }
        let zone = anyTime ? TimeZone(identifier: "UTC") ?? .current : .current
        let day = date.formatted(Date.FormatStyle(timeZone: zone).locale(locale).weekday(.abbreviated).day().month(.abbreviated))
        if anyTime { return "\(day) · Any time" }
        let time = date.formatted(Date.FormatStyle(timeZone: zone).locale(locale).hour(.twoDigits(amPM: .omitted)).minute(.twoDigits))
        return "\(day) · \(time)"
    }

    static func moment(_ iso: String) -> String { slot(iso, anyTime: false) }

    static func parse(_ iso: String) -> Date? {
        let plain = ISO8601DateFormatter()
        if let date = plain.date(from: iso) { return date }
        let fractional = ISO8601DateFormatter()
        fractional.formatOptions = [.withInternetDateTime, .withFractionalSeconds]
        return fractional.date(from: iso)
    }

    /// English only for now, written the British way like the web (en-GB).
    private static var locale: Locale { Locale(identifier: "en_GB") }
}

/// Booking calls. Without a server (a preview build) they use sample data.
@MainActor
enum BookingsAPI {
    static func list(_ scope: String, session: Session) async throws -> [Booking] {
        guard let api = session.api, session.me != nil else { return Sample.bookings(scope) }
        let page: Page<Booking> = try await api.get("collaborations?scope=\(scope)&per_page=50")
        return page.data
    }

    static func counts(session: Session) async throws -> BookingCounts {
        guard let api = session.api, session.me != nil else { return Sample.bookingCounts }
        return try await api.get("collaborations/counts")
    }

    static func total(_ scope: String, session: Session) async throws -> Int {
        guard let api = session.api, session.me != nil else { return Sample.bookings(scope).count }
        let page: Page<Booking> = try await api.get("collaborations?scope=\(scope)&per_page=1")
        return page.meta?.total ?? page.data.count
    }

    static func show(_ code: String, session: Session) async throws -> Booking {
        guard let api = session.api, session.me != nil else {
            guard let booking = Sample.allBookings.first(where: { $0.code == code }) else {
                throw APIError(status: 404, code: "not_found", message: "That booking could not be found.")
            }
            return booking
        }
        return try await api.get("collaborations/\(code)")
    }

    /// accept, decline, cancel, reschedule/accept, reschedule/decline.
    static func act(_ action: String, on code: String, session: Session) async throws -> Booking {
        try await post(action, on: code, body: Empty(), session: session)
    }

    static func post(_ action: String, on code: String, body: some Encodable & Sendable, session: Session) async throws -> Booking {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.post("collaborations/\(code)/\(action)", body)
    }

    static func pin(for code: String, session: Session) async throws -> PassPin {
        guard let api = session.api, session.me != nil else {
            // A preview shows how it looks; this PIN checks nobody in.
            let expires = Date().addingTimeInterval(600).formatted(.iso8601)
            return PassPin(pin: "4071", expiresAt: expires)
        }
        return try await api.post("collaborations/\(code)/pass", Empty())
    }

    private static var previewOnly: APIError {
        APIError(status: 0, code: "preview", message: "This preview build has no server, so nothing can change.")
    }
}
