import DesignSystem
import Foundation
import Observation

// The brand's side of the API (`/house/*`): the desk, invitations and their
// dates, photos, locations, the Club, inviting and checking in.

/// `GET /house/desk`
struct Desk: Decodable, Sendable {
    struct Counts: Decodable, Sendable {
        let requests: Int
        /// Whatever waits for the brand's answer, and the invitations that wait for a creator's.
        var waiting: Int? = nil
        var sent: Int? = nil
        let today: Int
        let upcoming: Int
        let toApprove: Int
    }

    struct Insights: Decodable, Sendable {
        struct Top: Decodable, Sendable, Identifiable {
            let code: String
            let title: String
            let coverUrl: String?
            var images: [String]? = nil
            let requests: Int
            var id: String { code }
            var imageURLs: [URL] { (images ?? [coverUrl].compactMap { $0 }).compactMap(URL.init(string:)) }
        }

        let totalReach: Int
        let approvalRate: Double?
        let responseMinutes: Double?
        let requestsThisWeek: Int
        let completed: Int
        /// The three most requested, the first one first.
        let topInvitations: [Top]
    }

    let businessName: String
    let counts: Counts
    let insights: Insights
    /// A visit ahead, with the creator's picture as large as the server has it.
    struct Coming: Decodable, Sendable, Identifiable {
        let booking: Booking
        let photoUrl: String?
        var id: Int { booking.id }
    }

    /// Somebody a booking is open with, and in one word what for.
    struct Open: Decodable, Sendable, Identifiable {
        let booking: Booking
        let word: String
        var id: Int { booking.id }
    }

    /// The first of whatever waits for the brand, then of the invitations it sent.
    var open: [Open]? = nil
    let requests: [Booking]
    let arrivals: [Booking]
    /// Who comes next, up to eight, the first one first.
    var coming: [Coming]? = nil
    /// A few of the Club's members, for its tile.
    var clubFaces: [String]? = nil
    /// "4.9/5", once there are enough ratings.
    var rating: String? = nil
    /// Whether the brand's plan includes the numbers in `insights`.
    var numbers: Bool? = nil

    func isToday(_ c: Coming) -> Bool { arrivals.contains { $0.id == c.id } }
}

/// `GET /house/options`: what the editor and the Club's filters offer.
struct HouseOptions: Decodable, Sendable {
    struct Niche: Decodable, Sendable, Hashable, Identifiable { let id: Int; let name: String }
    struct Location: Decodable, Sendable, Hashable, Identifiable {
        let id: Int
        let address: String
        /// Street and city.
        let label: String?
        /// Its own opening hours, where they are not the brand's usual ones.
        var hours: [AboutData.Day]? = nil
        /// An address for one invitation alone.
        var own: Bool? = nil
        var name: String { label ?? address }
    }

    struct Limits: Decodable, Sendable {
        let descriptionMin: Int
        let descriptionMax: Int
        let maxNiches: Int
    }

    /// The cheapest plan that opens something theirs leaves out, and what its card says and shows: all
    /// of it from the server, so nothing about plans waits for an update (user decision 2026-12-31).
    struct Upgrade: Decodable, Sendable { let feature: String; let plan: String; let text: String; let photo: String }

    /// What the brand's plan leaves room for.
    struct Room: Decodable, Sendable {
        let name: String
        /// Why no more invitations can go live, in the server's words.
        let full: String?
        let instantBook: Bool
        let invites: Bool
        let upgrades: [Upgrade]
    }

    /// From a status up: "Club and up".
    struct Status: Decodable, Sendable, Hashable, Identifiable {
        let status: String
        let label: String
        var id: String { status }
    }

    /// Videos, posts or a live stream: on which platforms, and what exactly.
    struct Kind: Decodable, Sendable, Identifiable {
        struct Choice: Decodable, Sendable {
            /// None: the creator chooses.
            let platform: String?
            let label: String
            let formats: [Format]
        }

        struct Format: Decodable, Sendable { let format: String; let label: String }

        let kind: String
        let label: String
        let hint: String
        let choices: [Choice]
        var id: String { kind }

        func has(_ piece: Piece) -> Bool {
            choices.contains { $0.platform == piece.platform && $0.formats.contains { $0.format == piece.format } }
        }
    }

    struct GiftWay: Decodable, Sendable, Identifiable { let by: String; let label: String; var id: String { by } }
    struct Days: Decodable, Sendable { let standard: Int; let min: Int; let max: Int }

    let niches: [Niche]
    let platforms: [String]
    /// Cities in place of addresses: nobody visits them.
    let remote: Bool
    let locations: [Location]
    /// The brand's usual week.
    let hours: [AboutData.Day]?
    let limits: Limits
    let content: [Kind]
    let languages: [AccountData.Language]
    let giftBy: [GiftWay]
    let deliverDays: Days
    let statuses: [Status]
    let plan: Room

    func upgrade(_ feature: String) -> Upgrade? { plan.upgrades.first { $0.feature == feature } }

    /// "1 Reel, 3 Stories" from what is chosen so far.
    func words(_ pieces: [Piece]) -> String {
        pieces.map { p in
            let choice = content.flatMap(\.choices).first { $0.platform == p.platform && $0.formats.contains { $0.format == p.format } }
            let label: String = choice?.formats.first { $0.format == p.format }?.label ?? p.format
            return "\(p.count) × " + (p.platform == nil ? "" : "\(choice?.label ?? "") ") + label
        }.joined(separator: ", ")
    }
}

/// So many of one kind of content, for one platform or for whichever the creator likes.
struct Piece: Encodable, Sendable, Hashable {
    let platform: String?
    let format: String
    var count: Int

    private enum Key: String, CodingKey { case platform, format, count }

    /// "The creator's choice" is said as null, not left out.
    func encode(to encoder: Encoder) throws {
        var values = encoder.container(keyedBy: Key.self)
        try values.encode(platform, forKey: .platform)
        try values.encode(format, forKey: .format)
        try values.encode(count, forKey: .count)
    }
}

/// `BrandInvitationResource`: a brand's own invitation.
struct HouseInvitation: Decodable, Sendable, Identifiable {
    struct Photo: Decodable, Sendable, Hashable, Identifiable {
        /// The photo's name on the server, or the token of one just uploaded.
        let key: String
        let url: String
        var id: String { key }
    }

    struct Slot: Decodable, Sendable, Identifiable, Hashable {
        let id: Int
        let startsAt: String
        let anyTime: Bool
        /// Any time between two hours, "12:00".
        var anyFrom: String? = nil
        var anyUntil: String? = nil
        let capacity: Int
        let held: Int
        let pending: Int
        let partySizeMax: Int
        let instantBook: Bool
        /// Takes no new requests; its bookings stay.
        let closed: Bool?
        /// Booked at once from this status up only.
        var instantStatus: String? = nil

        var isClosed: Bool { closed == true }
        var label: String {
            let time: String
            if !anyTime, let date = BookingText.parse(startsAt) { time = BookingText.time(date) } else { time = BookingText.anyTime(anyFrom, anyUntil) }
            return "\(BookingText.day(startsAt, anyTime: anyTime)) · \(time)"
        }
        var isTaken: Bool { held + pending > 0 }
        var isAhead: Bool { (BookingText.parse(startsAt) ?? .distantPast) > Date() }
    }

    struct Counts: Decodable, Sendable {
        let requests: Int
        let upcoming: Int
        let completed: Int
        /// Whom a change of what was agreed would ask.
        var asked: Int? = nil
        var booked: Int? = nil
    }

    /// How many creators opened it, and how many it is for.
    struct Reach: Decodable, Sendable { let eligible: Int; let seen: Int }

    /// What came of it; none while the brand's plan leaves it out.
    struct Results: Decodable, Sendable { let seen: Int; let requests: Int; let visits: Int; let audience: Int }

    struct Gift: Decodable, Sendable {
        let by: String
        let label: String
        let firstCome: Bool
        /// The code or the link; only the brand and who has the gift see it.
        var details: String? = nil
    }

    let id: Int
    let code: String
    let title: String
    let status: String
    let description: String?
    let brief: String?
    let collaborationType: String?
    let images: [Photo]
    let rewards: [Invitation.Reward]
    var content: [Invitation.Content]? = nil
    var contentSummary: String? = nil
    var languages: [Invitation.Language]? = nil
    var gift: Gift? = nil
    let nicheIds: [Int]?
    let allowIneligibleToApply: Bool
    let guestsAllowed: Int
    /// 0: no deadline.
    let deliverDays: Int?
    let repeatAllowed: Bool?
    let locationMode: String?
    let locations: [HouseOptions.Location]
    let slots: [Slot]
    let counts: Counts
    var results: Results? = nil
    /// Nobody goes anywhere.
    var remote: Bool? = nil
    var reach: Reach? = nil
    /// Only from this status up.
    var minStatus: String? = nil
    var minStatusLabel: String? = nil
    /// Open, with a date still ahead.
    var isLive: Bool? = nil

    /// Takes requests: its switch is on.
    var isOn: Bool { status == "active" }
    var isGift: Bool { collaborationType == "gift" }
    /// Something is made for it.
    var creates: Bool { ["review", "advertisement"].contains(collaborationType ?? "") }
    var ahead: [Slot] { slots.filter(\.isAhead).sorted { $0.startsAt < $1.startsAt } }
    /// Its date, or "9 dates from 05.01.2027" when there are several.
    var dates: String? {
        guard let first = ahead.first else { return nil }
        let day = BookingText.day(first.startsAt, anyTime: first.anyTime)
        return ahead.count > 1 ? tr("\(ahead.count) dates from \(day)") : day
    }
    var imageURLs: [URL] { images.compactMap { URL(string: $0.url) } }
}

/// A date as the API takes it. A time is this phone's local time, sent with
/// its offset; without one the bare calendar day goes.
struct SlotBody: Encodable, Sendable, Equatable {
    let startsAt: String
    let anyTime: Bool
    var anyFrom: String? = nil
    var anyUntil: String? = nil
    let capacity: Int
    let partySizeMax: Int
    let instantBook: Bool
    /// Booked at once from this status up; nil: everyone.
    var instantStatus: String? = nil

    static func moment(_ date: Date, anyTime: Bool) -> String {
        guard anyTime else { return date.formatted(.iso8601) }
        return HouseHours.dayKey(date)
    }
}

struct RewardBody: Encodable, Sendable { let type: String; let details: String }

/// A value that can also be taken away: `.none` is sent as null, a missing one not at all.
enum Clearable<Value: Encodable & Sendable>: Encodable, Sendable {
    case none, some(Value)

    init(_ value: Value?) { self = value.map(Self.some) ?? .none }

    func encode(to encoder: Encoder) throws {
        var container = encoder.singleValueContainer()
        switch self {
        case .none: try container.encodeNil()
        case let .some(value): try container.encode(value)
        }
    }
}

/// `POST /house/invitations`
struct PublishBody: Encodable, Sendable {
    let images: [String]
    let title: String
    let description: String?
    let brief: String?
    let collaborationType: String
    let rewards: [RewardBody]
    let content: [Piece]?
    let languages: [String]?
    let deliverDays: Int?
    let giftBy: String?
    let giftDetails: String?
    let giftFirstCome: Bool?
    let guestsAllowed: Int?
    let repeatAllowed: Bool?
    let nicheIds: [Int]
    let minStatus: String?
    let allowIneligibleToApply: Bool
    let locationMode: String?
    let locationIds: [Int]?
    /// An address for this invitation alone.
    let placeId: String?
    let invite: [String]?
    let slots: [SlotBody]
}

/// `PATCH /house/invitations/{code}`: only what changed.
struct InvitationPatch: Encodable, Sendable {
    var title: String?
    var description: String?
    var brief: Clearable<String>?
    var rewards: [RewardBody]?
    var content: [Piece]?
    var languages: [String]?
    var guestsAllowed: Int?
    var repeatAllowed: Bool?
    var deliverDays: Int?
    var minStatus: Clearable<String>?
    var nicheIds: [Int]?
    var allowIneligibleToApply: Bool?
    var giftDetails: Clearable<String>?
    var giftFirstCome: Bool?
    var locationMode: String?
    var locationIds: [Int]?
    var placeId: String?
    var status: String?
}

/// `POST /house/reach`: who would fit what is chosen so far, as it is being written.
struct ReachBody: Encodable, Sendable, Equatable {
    var content: [Piece] = []
    var languages: [String] = []
    var nicheIds: [Int] = []
    var minStatus: String?
    /// Where, for the creators to invite; nil: every location.
    var locationIds: [Int]?
}

struct ReachAnswer: Decodable, Sendable {
    struct Face: Decodable, Sendable { let name: String; let imageUrl: String?; let elite: Bool }
    struct Best: Decodable, Sendable { let words: String }

    let count: Int
    let faces: [Face]
    /// The one change that would bring the most.
    let best: Best?
}

/// Where an invitation takes place. Picking every place one by one is "All
/// locations", and with that on each place is on too, so that a tap takes one
/// out; one always stays (user decision 2026-12-25; the web's `togglePlace`).
struct ChosenPlaces: Equatable, Sendable {
    var all = true
    var ids: Set<Int> = []

    func has(_ id: Int) -> Bool { all || ids.contains(id) }

    mutating func toggle(_ id: Int, own: [Int]) {
        let now = all ? Set(own) : ids
        let next = now.symmetricDifference([id])
        guard !next.isEmpty else { return }
        ids = next
        all = Set(own).isSubset(of: next)
    }
}

/// `GET /house/invitations/{code}/suggestions`: creators who fit an invitation.
struct SuggestedCreator: Decodable, Sendable, Identifiable {
    let code: String
    let username: String
    let name: String
    let imageUrl: String?
    let city: String?
    let niches: [String]
    let audience: Int
    let badge: MemberCardData.Badge?
    var id: String { code }
    var line: String { [city, niches.first].compactMap { $0 }.joined(separator: " · ") }
}

struct HouseLocations: Decodable, Sendable {
    struct Place: Decodable, Sendable, Identifiable, Equatable {
        let id: Int
        let address: String
        /// Street and city.
        let label: String?
        let city: String?
        let lat: Double
        let lng: Double
        let inUse: Bool
        /// Its own week; none: the brand's.
        let hours: [AboutData.Day]?
        let remote: Bool
        /// Around a city, for a brand without a place of its own.
        let radiusKm: Int?
        let cityId: Int?
        var name: String { label ?? address }
    }

    let data: [Place]
    let hours: [AboutData.Day]?
    let max: Int
    let remote: Bool
    /// The distances to choose from.
    let radius: [Int]
}

/// A place to add, or in another's stead: an address found, or a city and how far around it.
struct PlacePick: Encodable, Sendable {
    var placeId: String?
    var cityId: Int?
    var radiusKm: Int?
}

struct AddressResult: Decodable, Sendable, Identifiable, Equatable {
    let placeId: String
    let label: String
    let city: String?
    var id: String { placeId }
}

/// Addresses for what is typed. It waits for a pause: every search is paid for.
@MainActor
@Observable
final class AddressSearch {
    var text = ""
    private(set) var results: [AddressResult]?
    private(set) var isLooking = false
    private(set) var failure: String?

    /// Run it as the task of `text`.
    func look(_ session: Session) async {
        let words = text.trimmingCharacters(in: .whitespaces)
        guard words.count >= 3 else {
            results = nil
            return
        }
        try? await Task.sleep(for: .milliseconds(450))
        guard !Task.isCancelled else { return }
        isLooking = true
        defer { isLooking = false }
        do {
            let found = try await HouseAPI.searchAddress(words, session)
            guard !Task.isCancelled else { return }
            results = found
            failure = nil
        } catch {
            guard !Task.isCancelled, !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    func clear() {
        text = ""
        results = nil
    }
}

/// `GET /house/club`
struct ClubPage: Decodable, Sendable {
    struct Member: Decodable, Sendable, Identifiable {
        struct Standing: Decodable, Sendable {
            let status: String
            let badge: MemberCardData.Badge?
        }

        let code: String
        let username: String
        let name: String
        let imageUrl: String?
        /// The same picture as large as there is one.
        var photoUrl: String? = nil
        let city: String?
        let niches: [String]
        let audience: Int
        let standing: Standing
        var saved: Bool? = nil
        var id: String { code }
        var isElite: Bool { standing.badge?.isTop == true }
    }

    struct Meta: Decodable, Sendable { let total: Int; let page: Int; let lastPage: Int }

    let data: [Member]
    /// City Elites, in a row of their own (the first page alone has them).
    var elites: [Member]? = nil
    let meta: Meta
}

struct ClubFilters: Equatable, Sendable {
    enum Sort: String, CaseIterable, Sendable {
        case status, audience, newest
        var label: String {
            switch self {
            case .status: return tr("Status")
            case .audience: return tr("Audience")
            case .newest: return tr("Newest")
            }
        }
    }

    enum Show: String, CaseIterable, Sendable {
        case everyone, saved
        var label: String { self == .everyone ? tr("Everyone") : tr("Saved") }
    }

    var q = ""
    var city = ""
    var niche: Int?
    var platform: String?
    var minAudience = 0
    var sort = Sort.status
    var show = Show.everyone
}

/// `GET /house/scan/{member}`: whose card it is, and their bookings here today.
struct ScannedCard: Decodable, Sendable {
    struct Member: Decodable, Sendable {
        let code: String
        let name: String
        let username: String
        let imageUrl: String?
        let badge: MemberCardData.Badge?
    }

    /// An invitation they can walk in to.
    struct WalkIn: Decodable, Sendable, Identifiable {
        let code: String
        let title: String
        let contentSummary: String?
        var id: String { code }
    }

    let member: Member
    /// Today's.
    let bookings: [Booking]
    /// Booked for another day: it can become today.
    var others: [Booking]? = nil
    var invitations: [WalkIn]? = nil
}

/// What a Member card holds, checked on the phone before anything is looked up.
enum MemberCardCode {
    /// The member code in the card's QR link: …/MXXXX.
    static func member(in text: String) -> String? {
        let value = text.trimmingCharacters(in: .whitespacesAndNewlines).uppercased()
        guard let match = value.firstMatch(of: #/(?:^|\/)(M[A-HJ-NP-Z]{4})(?:[\/?#]|$)/#) else { return nil }
        return String(match.1)
    }

    /// What the field shows for what was typed: the space right after the fourth digit (`CardNumberField`).
    static func shown(_ typed: String) -> String {
        let digits = typed.filter(\.isNumber).prefix(8)
        return digits.count >= 4 ? "\(digits.prefix(4)) \(digits.dropFirst(4))" : String(digits)
    }

    /// The card number's own rules (`isCardNumber()` on the web): 8 digits, the
    /// first four in a pattern (1111, 1212, 2121, 1122, 2211), the last a Luhn digit.
    static func isNumber(_ value: String) -> Bool {
        let d = value.filter { !$0.isWhitespace }.compactMap(\.wholeNumberValue)
        guard d.count == 8, value.allSatisfy({ $0.isNumber || $0.isWhitespace }), d[0] != 0 else { return false }
        let (a, b, c, e) = (d[0], d[1], d[2], d[3])
        guard (a == b && b == c && c == e) || (a != b && c == a && e == b) || (a == b && c != a && c == e) else { return false }
        var sum = 0
        for (i, digit) in d[0 ..< 7].reversed().enumerated() {
            let v = i.isMultiple(of: 2) ? digit * 2 : digit
            sum += v > 9 ? v - 9 : v
        }
        return (10 - sum % 10) % 10 == d[7]
    }
}

/// The brand's calls. All need a server: a preview build shows the creator's side.
@MainActor
enum HouseAPI {
    private struct Search: Decodable, Sendable { let data: [AddressResult] }
    private struct HoursBody: Encodable, Sendable { let hours: Clearable<[AboutData.Day]> }
    private struct KeysBody: Encodable, Sendable { let images: [String] }
    private struct Staged: Decodable, Sendable { let cover: String; let url: String }
    private struct Suggestions: Decodable, Sendable { let data: [SuggestedCreator] }
    private struct Saved: Decodable, Sendable { let saved: Bool }
    private struct ClosedBody: Encodable, Sendable { let closed: Bool }
    private struct InviteBody: Encodable, Sendable { let username: String; let slotId: Int?; let note: String?; let locationId: Int? }
    private struct Invited: Decodable, Sendable { let code: String }
    private struct ScanBody: Encodable, Sendable { let collaborationId: Int; let card: String; let typed: Bool; let today: Bool? }
    private struct WalkInBody: Encodable, Sendable { let invitation: String; let card: String }

    private static func server(_ session: Session) throws -> APIClient {
        guard let api = session.api, session.me != nil else {
            throw APIError(status: 0, code: "preview", message: tr("This preview build has no server."))
        }
        return api
    }

    private static func query(_ text: String) -> String {
        text.addingPercentEncoding(withAllowedCharacters: .alphanumerics) ?? ""
    }

    static func desk(_ s: Session) async throws -> Desk { try await server(s).get("house/desk") }
    static func options(_ s: Session) async throws -> HouseOptions { try await server(s).get("house/options") }

    // MARK: Invitations

    static func invitations(_ scope: String, _ s: Session) async throws -> [HouseInvitation] {
        let page: Page<HouseInvitation> = try await server(s).get("house/invitations?scope=\(scope)")
        return page.data
    }

    static func invitation(_ code: String, _ s: Session) async throws -> HouseInvitation {
        try await server(s).get("house/invitations/\(code)")
    }

    static func publish(_ body: PublishBody, _ s: Session) async throws -> HouseInvitation {
        try await server(s).post("house/invitations", body)
    }

    static func update(_ code: String, _ patch: InvitationPatch, _ s: Session) async throws -> HouseInvitation {
        try await server(s).patch("house/invitations/\(code)", patch)
    }

    /// Uploads one 16:9 photo; the answer's key goes into the gallery.
    static func upload(_ jpeg: Data, _ s: Session) async throws -> HouseInvitation.Photo {
        let staged: Staged = try await server(s).upload("house/covers", fields: [:], file: .init(field: "image", name: "photo.jpg", mime: "image/jpeg", data: jpeg))
        return .init(key: staged.cover, url: staged.url)
    }

    static func arrange(_ code: String, _ keys: [String], _ s: Session) async throws -> HouseInvitation {
        try await server(s).put("house/invitations/\(code)/images", KeysBody(images: keys))
    }

    static func addSlot(_ code: String, _ body: SlotBody, _ s: Session) async throws -> HouseInvitation {
        try await server(s).post("house/invitations/\(code)/slots", body)
    }

    static func updateSlot(_ id: Int, _ body: SlotBody, _ s: Session) async throws {
        _ = try await server(s).put("house/slots/\(id)", body, as: Empty.self)
    }

    static func removeSlot(_ id: Int, _ s: Session) async throws {
        _ = try await server(s).delete("house/slots/\(id)", as: Empty.self)
    }

    static func close(_ slot: Int, _ closed: Bool, _ s: Session) async throws {
        _ = try await server(s).put("house/slots/\(slot)/closed", ClosedBody(closed: closed), as: Empty.self)
    }

    static func reach(_ body: ReachBody, _ s: Session) async throws -> ReachAnswer {
        try await server(s).post("house/reach", body)
    }

    /// Up to ten who fit an invitation that is still being written.
    static func creators(_ body: ReachBody, _ s: Session) async throws -> [SuggestedCreator] {
        try await server(s).post("house/reach/creators", body, as: Suggestions.self).data
    }

    static func suggestions(_ code: String, _ s: Session) async throws -> [SuggestedCreator] {
        try await server(s).get("house/invitations/\(code)/suggestions", as: Suggestions.self).data
    }

    /// Without a date: the first one with a place.
    static func invite(_ username: String, to code: String, slot: Int? = nil, note: String = "", location: Int? = nil, _ s: Session) async throws -> String {
        let trimmed = note.trimmingCharacters(in: .whitespacesAndNewlines)
        let body = InviteBody(username: username, slotId: slot, note: trimmed.isEmpty ? nil : trimmed, locationId: location)
        return try await server(s).post("house/invitations/\(code)/invite", body, as: Invited.self).code
    }

    // MARK: Locations

    static func locations(_ s: Session) async throws -> HouseLocations { try await server(s).get("house/locations") }

    static func searchAddress(_ q: String, _ s: Session) async throws -> [AddressResult] {
        try await server(s).get("house/locations/search?q=\(query(q))", as: Search.self).data
    }

    static func searchCity(_ q: String, _ s: Session) async throws -> [AccountData.City] {
        try await server(s).get("house/locations/cities?q=\(query(q))", as: CityResults.self).data
    }

    static func addLocation(_ pick: PlacePick, _ s: Session) async throws -> HouseLocations {
        try await server(s).post("house/locations", pick)
    }

    /// Another address, or another city or distance. Who is booked there is asked first.
    static func changeLocation(_ id: Int, _ pick: PlacePick, _ s: Session) async throws -> HouseLocations {
        try await server(s).patch("house/locations/\(id)", pick)
    }

    /// One in use needs another that takes over.
    static func removeLocation(_ id: Int, instead: Int? = nil, _ s: Session) async throws -> HouseLocations {
        try await server(s).delete("house/locations/\(id)" + (instead.map { "?instead=\($0)" } ?? ""))
    }

    /// nil: as usual.
    static func saveHours(_ id: Int, _ hours: [AboutData.Day]?, _ s: Session) async throws -> HouseLocations {
        try await server(s).put("house/locations/\(id)/hours", HoursBody(hours: Clearable(hours)))
    }

    // MARK: Everything creators delivered

    static func content(_ invitation: String?, page: Int, _ s: Session) async throws -> DeliveredContent {
        try await server(s).get("house/content?page=\(page)" + (invitation.map { "&invitation=\($0)" } ?? ""))
    }

    /// ... as one ZIP, in a file of its own to share or save.
    static func contentFile(_ invitation: String?, _ s: Session) async throws -> URL {
        try await TrustAPI.keep("api/v1/house/content/download" + (invitation.map { "?invitation=\($0)" } ?? ""), as: "content.zip", s)
    }

    // MARK: The Club and the door

    static func club(_ f: ClubFilters, page: Int, _ s: Session) async throws -> ClubPage {
        var path = "house/club?shelf=1&sort=\(f.sort.rawValue)&page=\(page)"
        let q = f.q.trimmingCharacters(in: .whitespaces), city = f.city.trimmingCharacters(in: .whitespaces)
        if !q.isEmpty { path += "&q=\(query(q))" }
        if !city.isEmpty { path += "&city=\(query(city))" }
        if let niche = f.niche { path += "&niche=\(niche)" }
        if let platform = f.platform { path += "&platform=\(platform)" }
        if f.show != .everyone { path += "&\(f.show.rawValue)=1" }
        if f.minAudience > 0 { path += "&min_audience=\(f.minAudience)" }
        return try await server(s).get(path)
    }

    /// The brand's own list of creators, or a creator's own list of brands
    /// (`brand`); true when they are on it now.
    static func save(_ username: String, _ on: Bool, brand: Bool, _ s: Session) async throws -> Bool {
        let path = brand ? "saved/brands/\(username)" : "house/saved/\(username)"
        let api = try server(s)
        return on ? try await api.put(path, Empty(), as: Saved.self).saved : try await api.delete(path, as: Saved.self).saved
    }

    static func lookUp(_ member: String, _ s: Session) async throws -> ScannedCard {
        try await server(s).get("house/scan/\(member)")
    }

    /// `today`: a booking for another day becomes today's.
    static func checkIn(_ booking: Booking, card: String, typed: Bool, today: Bool = false, _ s: Session) async throws -> Booking {
        try await server(s).post("house/scan", ScanBody(collaborationId: booking.id, card: card, typed: typed, today: today ? true : nil))
    }

    /// Somebody at the door without a booking: they agree on their own phone first.
    static func walkIn(_ invitation: String, card: String, _ s: Session) async throws -> Booking {
        try await server(s).post("house/scan/walk-in", WalkInBody(invitation: invitation, card: card))
    }
}

/// Counts and figures in the web's words (format.ts).
enum HouseText {
    /// Always digits (user decision 2026-12-25): "3", "1,200".
    static func figure(_ n: Int) -> String { n.formatted(.number.locale(Locale(identifier: "en_GB"))) }

    /// `one` for exactly one, `many` for more; without `none`, nothing at all is "No …" there.
    static func count(_ n: Int, _ one: @autoclosure () -> String, _ many: (String) -> String, none: @autoclosure () -> String) -> String {
        n == 1 ? one() : n == 0 ? none() : many(figure(n))
    }

    static func welcome(_ rate: Double?) -> String {
        guard let rate else { return tr("No requests answered yet") }
        if rate >= 75 { return tr("Welcomes most requests") }
        return rate >= 40 ? tr("Welcomes many requests") : tr("Selective with requests")
    }

    static func guests(_ n: Int) -> String { n == 0 ? tr("None") : "\(n)" }
}
