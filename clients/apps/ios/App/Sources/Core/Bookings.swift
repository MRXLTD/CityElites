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
        /// Days after the visit to deliver; 0: whenever it suits.
        let deliverDays: Int?
        /// What the creator makes, chosen by the brand, and the same in one line.
        var content: [Invitation.Content]? = nil
        var contentSummary: String? = nil
        var languages: [Invitation.Language]? = nil

        var imageURLs: [URL] {
            let list = (images ?? []).isEmpty ? [coverUrl].compactMap { $0 } : (images ?? [])
            return list.compactMap(URL.init(string:))
        }
    }

    struct Brand: Decodable, Sendable {
        let name: String
        let username: String
        let imageUrl: String?
        /// "4.9/5", once there are enough.
        var rating: String? = nil
    }

    struct Creator: Decodable, Sendable {
        let name: String?
        let handle: String
        var city: String? = nil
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
        /// Any time between two hours, "12:00".
        var anyFrom: String? = nil
        var anyUntil: String? = nil
        /// "19.12.2026 · 19:30", "19.12.2026 · 12:00 to 18:00"
        var label: String { BookingText.slot(startsAt, anyTime: anyTime, from: anyFrom, until: anyUntil) }
    }

    /// How a gift gets to the creator, step by step.
    struct Gift: Decodable, Sendable {
        struct Address: Decodable, Sendable {
            let name: String
            let line1: String
            let line2: String?
            let postalCode: String
            let city: String
            let country: String
            var lines: [String] { [name, line1, line2 ?? "", "\(postalCode) \(city)", country].filter { !$0.isEmpty } }
        }

        /// post, pickup or code
        let by: String
        let label: String
        let details: String?
        let address: Address?
        let sentAt: String?
        let note: String?
    }

    struct Location: Decodable, Sendable {
        var label: String? = nil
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
        /// Private: only `InboxAPI.attachment` can fetch it.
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
        /// brief, rewards, content, languages, deliver_days, guests_allowed
        let changed: [String]
        let brief: String
        let rewards: [Invitation.Reward]
        let guestsAllowed: Int
        var contentSummary: String? = nil
        var languages: [Invitation.Language]? = nil
        var deliverDays: Int? = nil
        /// The brand's new address.
        var location: Location? = nil
    }

    struct Reschedule: Decodable, Sendable {
        let startsAt: String
        let anyTime: Bool
        var anyFrom: String? = nil
        var anyUntil: String? = nil
        var label: String { BookingText.slot(startsAt, anyTime: anyTime, from: anyFrom, until: anyUntil) }
        let byMe: Bool
    }

    struct Option: Decodable, Sendable, Identifiable {
        let id: Int
        let startsAt: String
        let anyTime: Bool
        var anyFrom: String? = nil
        var anyUntil: String? = nil
        var label: String { BookingText.slot(startsAt, anyTime: anyTime, from: anyFrom, until: anyUntil) }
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
    /// Where it stands under Now: happening, arrival, gift, delivery or completed.
    var stage: String? = nil
    var checkedInAt: String? = nil
    var deliveredAt: String? = nil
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
    /// Over, and the brand lets creators come again: they may request it once more.
    var mayAskAgain: Bool? = nil
    /// Brands: how the last time they asked ended (declined, late_cancel, no_show).
    var askedBefore: String? = nil
    var gift: Gift? = nil
    /// Begun at the brand's door, with the card.
    var walkIn: Bool? = nil
    /// With a brand that has no place of its own: the creator starts it, nobody scans.
    var remote: Bool? = nil
    var deliverFlexible: Bool? = nil
    /// A completed booking: until when one can still write.
    var conversationUntil: String? = nil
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
    /// The day is over and nobody scanned the card: the brand is asked first, the creator only waits.
    var waitsForBrand: Bool { stage == "arrival" && !isBrandSide && !can("arrived") && !can("start") }

    var isAttendance: Bool { offer.collaborationType == "attendance" }
    var isGift: Bool { offer.collaborationType == "gift" }
    var isRemote: Bool { remote == true }
    /// Nothing more comes of it: its conversation opens from here.
    var isOver: Bool { ["completed", "cancelled", "declined", "expired", "no_show", "not_delivered"].contains(status) }
    /// The creator still has content to make, which counts as an ad.
    var isAd: Bool { !isBrandSide && !isAttendance && !isGift && ["confirmed", "checked_in"].contains(status) }

    /// Something apart from the usual buttons waits for an answer, or should be known (`BookingQuestions`).
    var asks: Bool {
        can("arrived") || waitsForBrand || can("object") || status == "disputed" || can("close_undelivered") || can("accept_terms")
            || termsWaiting == true || (deliveryOverdue == true && !isBrandSide)
    }

    /// The visit day of a confirmed booking: the card.
    var showsCard: Bool { can("pass") }

    var when: String {
        slot?.label ?? gift?.label ?? tr("Date to be confirmed")
    }

    /// Under the heading of its day: the time alone.
    var time: String {
        guard let slot else { return when }
        guard !slot.anyTime, let date = BookingText.parse(slot.startsAt) else { return BookingText.anyTime(slot.anyFrom, slot.anyUntil) }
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
        guard ["now", "requests", "upcoming", "past"].contains(scope) else { return [BookingGroup(id: "all", items: items)] }
        var groups: [BookingGroup] = []
        for one in items {
            let key: String = key(of: one, scope: scope)
            if let at = groups.firstIndex(where: { $0.id == key }) {
                groups[at].items.append(one)
            } else if scope != "upcoming" {
                groups.append(BookingGroup(id: key, title: heading(key, scope: scope), items: [one]))
            } else {
                let name = day(key)
                groups.append(BookingGroup(id: key, title: name.title, note: name.note, items: [one]))
            }
        }
        if scope == "requests" { groups.sort { $0.id == "incoming" && $1.id == "sent" } }
        // What is going on always says what it is; elsewhere one group needs no heading.
        guard groups.count > 1 || scope == "now" else { return groups.map { BookingGroup(id: $0.id, items: $0.items) } }
        return groups
    }

    private static func key(of one: Booking, scope: String) -> String {
        switch scope {
        case "past": return one.status
        // A question only stands over what this side can answer (user report 2026-12-31): the brand is asked first.
        case "now": return one.waitsForBrand ? "unanswered" : one.stage ?? "delivery"
        // Asked by the other side, or by oneself.
        case "requests": return (one.initiatedBy == "brand") == one.isBrandSide ? "sent" : "incoming"
        default: return one.slot.map { BookingText.day($0.startsAt, anyTime: $0.anyTime) } ?? ""
        }
    }

    private static func day(_ key: String) -> (title: String, note: String?) {
        let now = Date()
        if key == BookingText.numbers(now) { return (tr("Today"), key) }
        let next = Calendar.current.date(byAdding: .day, value: 1, to: now) ?? now
        if key == BookingText.numbers(next) { return (tr("Tomorrow"), key) }
        return (key.isEmpty ? tr("Date to be confirmed") : key, nil)
    }

    private static func heading(_ key: String, scope: String) -> String {
        switch (scope, key) {
        case ("now", "happening"): return tr("Happening now")
        case ("now", "arrival"): return tr("Did it take place?")
        case ("now", "unanswered"): return tr("Waiting for the brand")
        case ("now", "gift"): return tr("Gifts on their way")
        case ("now", "delivery"): return tr("In delivery")
        case ("requests", "incoming"): return tr("Incoming")
        case ("requests", "sent"): return tr("Sent")
        default: return BookingText.status(key)
        }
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
    /// Everything that is going on.
    var now: Int = 0
    let requests: Int
    var sent: Int = 0
    let today: Int
    let upcoming: Int
    let delivery: Int
    /// Brands: content waiting for their approval.
    let toApprove: Int?
    /// Requests and invitations that wait for this member's answer: the red number.
    var toAnswer: Int = 0

    init(from decoder: Decoder) throws {
        let c = try decoder.container(keyedBy: CodingKeys.self)
        now = try c.decodeIfPresent(Int.self, forKey: .now) ?? 0
        requests = try c.decode(Int.self, forKey: .requests)
        sent = try c.decodeIfPresent(Int.self, forKey: .sent) ?? 0
        today = try c.decode(Int.self, forKey: .today)
        upcoming = try c.decode(Int.self, forKey: .upcoming)
        delivery = try c.decode(Int.self, forKey: .delivery)
        toApprove = try c.decodeIfPresent(Int.self, forKey: .toApprove)
        toAnswer = try c.decodeIfPresent(Int.self, forKey: .toAnswer) ?? 0
    }

    init(now: Int, requests: Int, sent: Int, today: Int, upcoming: Int, delivery: Int, toApprove: Int?, toAnswer: Int) {
        (self.now, self.requests, self.sent, self.today) = (now, requests, sent, today)
        (self.upcoming, self.delivery, self.toApprove, self.toAnswer) = (upcoming, delivery, toApprove, toAnswer)
    }

    private enum CodingKeys: String, CodingKey { case now, requests, sent, today, upcoming, delivery, toApprove, toAnswer }
}

/// Where to send a gift.
struct GiftAddressBody: Encodable, Sendable, Equatable {
    var name = ""
    var line1 = ""
    var line2: String?
    var postalCode = ""
    var city = ""
    var country = ""
    var isWhole: Bool { [name, line1, postalCode, city, country].allSatisfy { !$0.trimmingCharacters(in: .whitespaces).isEmpty } }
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
        case "requested": return tr("Requested")
        case "waitlisted": return tr("Waitlisted")
        case "confirmed": return tr("Confirmed")
        case "checked_in": return tr("Checked in")
        case "delivered": return tr("Delivered")
        case "completed": return tr("Completed")
        case "declined": return tr("Declined")
        case "expired": return tr("Expired")
        case "cancelled": return tr("Cancelled")
        case "no_show": return tr("No-show")
        case "not_delivered": return tr("Not delivered")
        case "disputed": return tr("In review")
        default: return status.capitalized
        }
    }

    /// The colour it stands in (user decision 2026-12-30; the web's `statusTone()`).
    static func tone(_ status: String) -> StatusTone {
        switch status {
        case "requested", "waitlisted", "disputed": return .warning
        case "checked_in", "delivered": return .accent
        case "confirmed": return .positive
        case "completed", "expired", "cancelled": return .neutral
        default: return .negative
        }
    }

    static func event(_ type: String) -> String {
        switch type {
        case "requested": return tr("Request sent")
        case "waitlisted": return tr("Added to the waitlist")
        case "confirmed": return tr("Confirmed")
        case "promoted": return tr("A place opened up")
        case "declined": return tr("Declined")
        case "cancelled": return tr("Cancelled")
        case "checked_in": return tr("Checked in")
        case "no_show": return tr("Marked as no-show")
        case "expired": return tr("Expired")
        case "delivered": return tr("Delivery submitted")
        case "start_confirmed": return tr("The start is confirmed")
        case "gift_address": return tr("Address sent")
        case "gift_sent": return tr("Gift on its way")
        case "moved_to_today": return tr("Moved to today")
        case "changes_requested": return tr("Changes requested")
        case "completed": return tr("Completed")
        case "auto_released": return tr("Completed automatically")
        case "reschedule_requested": return tr("New date proposed")
        case "rescheduled": return tr("Date changed")
        case "reschedule_declined": return tr("Date kept")
        case "reschedule_lapsed": return tr("Proposed date passed")
        case "ratings_revealed": return tr("Ratings revealed")
        case "rated": return tr("Rated")
        case "rating_changed": return tr("Rating corrected")
        case "arrival_asked": return tr("Asked whether the visit took place")
        case "unresolved": return tr("Closed without an answer")
        case "disputed": return tr("The creator objects")
        case "answer_reminder": return tr("Reminder to answer")
        case "terms_updated": return tr("Terms changed")
        case "terms_proposed": return tr("New terms proposed")
        case "terms_accepted": return tr("New terms accepted")
        case "terms_kept": return tr("Agreed terms kept")
        case "delivery_reminder": return tr("Reminder to deliver")
        case "delivery_overdue": return tr("Content overdue")
        case "delivery_extended": return tr("More time given")
        case "not_delivered": return tr("Closed as not delivered")
        default: return type.replacingOccurrences(of: "_", with: " ").capitalized
        }
    }

    /// "19.12.2026 · 19:30", or "19.12.2026 · Any time". An any-time day is
    /// read in UTC so it never shifts a day (as on the web).
    static func slot(_ iso: String, anyTime: Bool, from: String? = nil, until: String? = nil) -> String {
        guard let date = parse(iso) else { return iso }
        let zone = anyTime ? TimeZone(identifier: "UTC") ?? .current : .current
        let day = numbers(date, zone)
        if anyTime { return "\(day) · \(self.anyTime(from, until))" }
        return "\(day) · \(time(date, zone))"
    }

    /// "Any time", "Any time, 12:00 – 18:00"
    static func anyTime(_ from: String?, _ until: String?) -> String {
        guard let from, let until else { return tr("Any time") }
        return tr("Any time, \(from) – \(until)")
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
        let names: [String] = [tr("Jan"), tr("Feb"), tr("Mar"), tr("Apr"), tr("May"), tr("Jun"), tr("Jul"), tr("Aug"), tr("Sep"), tr("Oct"), tr("Nov"), tr("Dec")]
        let parts = Calendar(identifier: .gregorian).dateComponents([.month, .year], from: date)
        let index: Int = min(max((parts.month ?? 1) - 1, 0), 11)
        return "\(names[index]) \(parts.year ?? 0)"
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
    static func page(_ scope: String, _ number: Int, status: String = "", session: Session) async throws -> Page<Booking> {
        guard let api = session.api, session.me != nil else { return Page(data: Sample.bookings(scope).filter { status.isEmpty || $0.status == status }, meta: nil) }
        return try await api.get("collaborations?scope=\(scope)&per_page=50&page=\(number)" + (status.isEmpty ? "" : "&status=\(status)"))
    }

    static func counts(session: Session) async throws -> BookingCounts {
        guard let api = session.api, session.me != nil else { return Sample.bookingCounts }
        return try await api.get("collaborations/counts")
    }

    static func total(_ scope: String, status: String, session: Session) async throws -> Int {
        guard let api = session.api, session.me != nil else { return Sample.bookings(scope).filter { $0.status == status }.count }
        let page: Page<Booking> = try await api.get("collaborations?scope=\(scope)&status=\(status)&per_page=1")
        return page.meta?.total ?? page.data.count
    }

    static func show(_ code: String, session: Session) async throws -> Booking {
        guard let api = session.api, session.me != nil else {
            guard let booking = Sample.allBookings.first(where: { $0.code == code }) else {
                throw APIError(status: 404, code: "not_found", message: tr("That booking could not be found."))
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

    static func giveAddress(_ body: GiftAddressBody, to code: String, session: Session) async throws -> Booking {
        guard let api = session.api, session.me != nil else { throw previewOnly }
        return try await api.put("collaborations/\(code)/gift/address", body)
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
        APIError(status: 0, code: "preview", message: tr("This preview build has no server, so nothing can change."))
    }
}
