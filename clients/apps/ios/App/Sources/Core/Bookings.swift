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
        /// Days after the visit to deliver, and what the brand may do with the content (none, own, ads).
        let deliverDays: Int?
        let contentReuse: String?
        /// What the brand adds for higher statuses, as agreed with this booking.
        var extra: Invitation.Extra? = nil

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
        /// Their photo wears the crown.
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
        var links: [String]? = nil
        var pictures: [Picture]? = nil
        let note: String?
        let rounds: Int
        /// The creator said that it is marked as an ad.
        var adLabelled: Bool? = nil
    }

    struct Picture: Decodable, Sendable, Identifiable {
        let id: Int
        /// Signed: it opens without the token.
        let url: String
    }

    /// The pictures of the next delivery, uploaded one by one before it is sent.
    struct Draft: Decodable, Sendable {
        let pictures: [Picture]
        let max: Int
    }

    /// What a calendar needs to know about a confirmed visit.
    struct Calendar: Decodable, Sendable {
        let title: String
        let startsAt: String
        let endsAt: String
        let allDay: Bool
        let place: String?
        let note: String?
        let url: String?
    }

    struct Changes: Decodable, Sendable {
        let note: String
        let open: Bool
    }

    /// Stars and comments; the other side's only once both have rated or the time is over.
    struct Rating: Decodable, Sendable {
        let revealed: Bool
        let myStars: Int?
        let myComment: String?
        let theirStars: Int?
        let theirComment: String?
        let closesAt: String?
    }

    /// The brand changed the invitation after the booking: accept it, or keep what was agreed.
    struct TermsChange: Decodable, Sendable {
        /// brief, rewards, guests_allowed, content_reuse
        let changed: [String]
        let brief: String
        let rewards: [Invitation.Reward]
        let guestsAllowed: Int
        let contentReuse: String
        var extra: Invitation.Extra? = nil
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
    /// Who began it: influencer (a request) or brand (an invitation).
    let initiatedBy: String?
    let offer: Offer
    let brand: Brand
    let creator: Creator
    let slot: Slot?
    let location: Location?
    let delivery: Delivery?
    var deliveryDraft: Draft? = nil
    var calendar: Calendar? = nil
    let changes: Changes?
    let rating: Rating
    let reschedule: Reschedule?
    let rescheduleOptions: [Option]
    let availableActions: [String]
    let events: [Event]?
    let termsChange: TermsChange?
    /// Brands: a change the creator has not answered yet.
    let termsWaiting: Bool?
    let answerBy: String?
    let deliverBy: String?
    let deliveryOverdue: Bool?
    /// Cancelling now counts as late.
    let cancelsLate: Bool?
    /// Brands: this creator has been to them on this invitation before.
    let beenBefore: Bool?
    /// Brands: who of the team scanned the card.
    var checkedInBy: String? = nil
    /// What the creator wrote when objecting to a no-show.
    let objection: String?

    /// Advertisement content the brand signs off (and may send back).
    let contentApproval: Bool?

    /// The signed-in side is the brand: the other side is the creator.
    var isBrandSide: Bool { myRole == "brand" }
    var creatorName: String { creator.name ?? "@\(creator.handle)" }
    var otherName: String { isBrandSide ? creatorName : brand.name }
    var otherImage: URL? { (isBrandSide ? creator.imageUrl : brand.imageUrl).url }
    /// The creator's photo wears the City Elite crown; a brand's never does.
    var otherIsElite: Bool { isBrandSide && creator.isElite }

    func can(_ action: String) -> Bool { availableActions.contains(action) }

    var isAttendance: Bool { offer.collaborationType == "attendance" }
    /// The creator still has content to make, which counts as an ad.
    var isAd: Bool { !isBrandSide && !isAttendance && ["confirmed", "checked_in"].contains(status) }

    /// Something apart from the usual buttons waits for an answer, or should be known (`BookingQuestions`).
    var asks: Bool {
        can("arrived") || can("object") || status == "disputed" || can("close_undelivered") || can("accept_terms")
            || termsWaiting == true || (deliveryOverdue == true && !isBrandSide)
    }

    /// The visit day of a confirmed booking: the card.
    var showsCard: Bool { can("pass") }

    var when: String {
        slot.map { BookingText.slot($0.startsAt, anyTime: $0.anyTime) } ?? "Date to be confirmed"
    }

    /// Under the heading of its day: the time alone.
    var time: String {
        guard let slot else { return when }
        guard !slot.anyTime, let date = BookingText.parse(slot.startsAt) else { return "Any time" }
        return BookingText.time(date)
    }
}

/// Bookings that stand together under one heading: what is ahead by day, what is over by
/// how it ended (user decision 2026-12-30; the web's `groupBookings()`). The server puts
/// them in this order.
struct BookingGroup: Identifiable {
    let id: String
    /// Missing while everything belongs together.
    var title: String?
    /// The date beside Today and Tomorrow.
    var note: String?
    var items: [Booking]

    static func of(_ items: [Booking], scope: String, forBrand: Bool) -> [BookingGroup] {
        guard scope == "upcoming" || scope == "past" else { return [BookingGroup(id: "all", items: items)] }
        var groups: [BookingGroup] = []
        for one in items {
            let key: String = scope == "past" ? one.status : one.slot.map { BookingText.day($0.startsAt, anyTime: $0.anyTime) } ?? ""
            if let at = groups.firstIndex(where: { $0.id == key }) {
                groups[at].items.append(one)
            } else if scope == "past" {
                groups.append(BookingGroup(id: key, title: ended(key, forBrand: forBrand), items: [one]))
            } else {
                let name = day(key)
                groups.append(BookingGroup(id: key, title: name.title, note: name.note, items: [one]))
            }
        }
        guard groups.count > 1 else { return groups.map { BookingGroup(id: $0.id, items: $0.items) } }
        return groups
    }

    private static func day(_ key: String) -> (title: String, note: String?) {
        let now = Date()
        if key == BookingText.numbers(now) { return ("Today", key) }
        let next = Calendar.current.date(byAdding: .day, value: 1, to: now) ?? now
        if key == BookingText.numbers(next) { return ("Tomorrow", key) }
        return (key.isEmpty ? "Date to be confirmed" : key, nil)
    }

    /// Content still on its way belongs to a brand's Past only.
    private static func ended(_ status: String, forBrand: Bool) -> String {
        if forBrand, status == "delivered" { return "To approve" }
        if forBrand, status == "checked_in" { return "Waiting for content" }
        return BookingText.status(status)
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
    /// Brands: content waiting for their approval.
    let toApprove: Int?
}

struct DeliveryBody: Encodable, Sendable {
    let links: [String]
    let note: String?
    /// Every delivery needs it: content for a reward is an ad (user decision 2026-12-25).
    let adLabelled: Bool
}

struct ChangesBody: Encodable, Sendable {
    let note: String
}

struct RatingBody: Encodable, Sendable {
    let stars: Int
    let comment: String?
}

/// The short answers a booking asks for; what is not set is left out.
struct AnswerBody: Encodable, Sendable {
    var came: Bool?
    var accept: Bool?
    var days: Int?
    var note: String?
}

struct RescheduleBody: Encodable, Sendable {
    let slotId: Int
}

/// The web's words for bookings (en.ts `bookings.*`), in one place.
enum BookingText {
    /// "yesterday", "2 hours ago".
    static func ago(_ iso: String) -> String {
        guard let date = parse(iso) else { return "" }
        return date.formatted(Date.RelativeFormatStyle(presentation: .named, locale: Locale(identifier: "en_GB")))
    }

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
        case "not_delivered": return "Not delivered"
        case "disputed": return "In review"
        default: return status.capitalized
        }
    }

    /// The colour it stands in (user decision 2026-12-30; the web's `statusTone()`).
    static func tone(_ status: String) -> StatusTone {
        switch status {
        case "requested", "waitlisted", "disputed": return .warning
        case "checked_in", "delivered": return .accent
        case "confirmed": return .positive
        case "completed": return .bright
        case "expired", "cancelled": return .neutral
        default: return .negative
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
        case "arrival_asked": return "Asked whether the visit took place"
        case "unresolved": return "Closed without an answer"
        case "disputed": return "The creator objects"
        case "answer_reminder": return "Reminder to answer"
        case "terms_updated": return "Terms changed"
        case "terms_proposed": return "New terms proposed"
        case "terms_accepted": return "New terms accepted"
        case "terms_kept": return "Agreed terms kept"
        case "delivery_reminder": return "Reminder to deliver"
        case "delivery_overdue": return "Content overdue"
        case "delivery_extended": return "More time given"
        case "not_delivered": return "Closed as not delivered"
        default: return type.replacingOccurrences(of: "_", with: " ").capitalized
        }
    }

    /// "19.12.2026 · 19:30", or "19.12.2026 · Any time". An any-time day is
    /// read in UTC so it never shifts a day (as on the web).
    static func slot(_ iso: String, anyTime: Bool) -> String {
        guard let date = parse(iso) else { return iso }
        let zone = anyTime ? TimeZone(identifier: "UTC") ?? .current : .current
        let day = numbers(date, zone)
        if anyTime { return "\(day) · Any time" }
        return "\(day) · \(time(date, zone))"
    }

    /// "19:30"
    static func time(_ date: Date, _ zone: TimeZone = .current) -> String {
        date.formatted(Date.FormatStyle(timeZone: zone).locale(locale).hour(.twoDigits(amPM: .omitted)).minute(.twoDigits))
    }

    static func moment(_ iso: String) -> String { slot(iso, anyTime: false) }

    /// "19.12.2026"; an any-time day is read in UTC, as above.
    static func day(_ iso: String, anyTime: Bool = false) -> String {
        guard let date = parse(iso) else { return iso }
        return numbers(date, anyTime ? TimeZone(identifier: "UTC") ?? .current : .current)
    }

    /// Every date is dd.mm.yyyy, everywhere (user decision 2026-12-30), whatever calendar
    /// or language the phone has; the member card alone says "Aug 2026" (`since`).
    static func numbers(_ date: Date, _ zone: TimeZone = .current) -> String {
        var calendar = Calendar(identifier: .gregorian)
        calendar.timeZone = zone
        let parts = calendar.dateComponents([.day, .month, .year], from: date)
        return String(format: "%02d.%02d.%04d", parts.day ?? 0, parts.month ?? 0, parts.year ?? 0)
    }

    /// "Aug 2026": since when somebody is a member, on their card.
    static func since(_ iso: String) -> String {
        guard let date = parse(iso) else { return "" }
        let names: [String] = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"]
        let parts = Calendar(identifier: .gregorian).dateComponents([.month, .year], from: date)
        let index: Int = min(max((parts.month ?? 1) - 1, 0), 11)
        return "\(names[index]) \(parts.year ?? 0)"
    }

    /// What the brand may do with the content, as each side reads it (en.ts `reuse.*`).
    static func reuse(_ reuse: String?, brand: Bool) -> String {
        switch reuse {
        case "own": return brand ? "On our own channels" : "The brand may repost it on its channels"
        case "ads": return brand ? "Our channels and paid ads" : "The brand may repost it and use it in paid ads"
        default: return brand ? "No reuse" : "Only on your own channels"
        }
    }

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
        try await page(scope, 1, session: session).data
    }

    /// Fifty at a time.
    static func page(_ scope: String, _ number: Int, session: Session) async throws -> Page<Booking> {
        guard let api = session.api, session.me != nil else { return Page(data: Sample.bookings(scope), meta: nil) }
        return try await api.get("collaborations?scope=\(scope)&per_page=50&page=\(number)")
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
        let answered: Booking = try await api.post("collaborations/\(code)/\(action)", body)
        // The number on Bookings follows at once.
        Task { await InboxBadge.shown?.refresh(session) }
        return answered
    }

    /// One picture of the delivery being made; the answer has all of them.
    static func addPicture(_ jpeg: Data, to code: String, session: Session) async throws -> Booking {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.upload("collaborations/\(code)/pictures", fields: [:], file: .init(field: "picture", name: "picture.jpg", mime: "image/jpeg", data: jpeg))
    }

    static func removePicture(_ id: Int, from code: String, session: Session) async throws -> Booking {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.delete("collaborations/\(code)/pictures/\(id)")
    }

    private static var previewOnly: APIError {
        APIError(status: 0, code: "preview", message: "This preview build has no server, so nothing can change.")
    }
}
