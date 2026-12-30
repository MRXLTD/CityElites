import Foundation
import Observation

// The brand's side of the API (`/house/*`): the desk, invitations and their
// dates, photos, locations, the Club, inviting and checking in.

/// `GET /house/desk`
struct Desk: Decodable, Sendable {
    struct Counts: Decodable, Sendable {
        let requests: Int
        let today: Int
        let upcoming: Int
        let toApprove: Int
    }

    struct Insights: Decodable, Sendable {
        struct Top: Decodable, Sendable, Identifiable {
            let code: String
            let title: String
            let coverUrl: String?
            let requests: Int
            var id: String { code }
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

    let requests: [Booking]
    let arrivals: [Booking]
    /// Who comes next, up to eight, the first one first.
    var coming: [Coming]? = nil
    /// A few of the Club's members, for its tile.
    var clubFaces: [String]? = nil
    /// "4.9/5", once there are enough ratings.
    var rating: String? = nil

    func isToday(_ c: Coming) -> Bool { arrivals.contains { $0.id == c.id } }
}

/// `GET /house/options`: what the builder and the Club's filters offer.
struct HouseOptions: Decodable, Sendable {
    struct Niche: Decodable, Sendable, Hashable, Identifiable { let id: Int; let name: String }
    struct Location: Decodable, Sendable, Hashable, Identifiable {
        let id: Int
        let address: String
        /// Street and city.
        let label: String?
        var name: String { label ?? address }
    }

    struct Limits: Decodable, Sendable {
        let minFollowers: Int
        let descriptionMin: Int
        let descriptionMax: Int
        let maxNiches: Int
    }

    /// What the brand's plan leaves room for (nil: a server before 0.15.0).
    struct Room: Decodable, Sendable {
        /// Why no more invitations can go live, in the server's words.
        let full: String?
        let instantBook: Bool
        var tonight: Bool? = nil
    }

    /// A status a brand can choose for its perks: "Club and up".
    struct Status: Decodable, Sendable, Hashable, Identifiable {
        let status: String
        let label: String
        var id: String { status }
    }

    let niches: [Niche]
    let platforms: [String]
    let locations: [Location]
    let limits: Limits
    let plan: Room?
    var statuses: [Status]? = nil

    var hasInstantBook: Bool { plan?.instantBook ?? true }
    var hasTonight: Bool { plan?.tonight ?? true }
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
        let capacity: Int
        let held: Int
        let pending: Int
        let partySizeMax: Int
        let instantBook: Bool
        /// Takes no new requests; its bookings stay.
        let closed: Bool?
        /// Booked at once from this status up only.
        var instantStatus: String? = nil
        /// Offered for the same day, at one place.
        var tonight: Bool? = nil
        var locationId: Int? = nil

        var isClosed: Bool { closed == true }
        /// "Tonight · 19:30" as long as it is that day.
        var isTonight: Bool { tonight == true && Calendar.current.isDateInToday(BookingText.parse(startsAt) ?? .distantPast) }
        var label: String {
            let day = BookingText.slot(startsAt, anyTime: anyTime)
            guard isTonight, let time = day.components(separatedBy: " · ").last else { return day }
            return "Tonight · \(time)"
        }
        var isTaken: Bool { held + pending > 0 }
        var isAhead: Bool { (BookingText.parse(startsAt) ?? .distantPast) > Date() }
    }

    struct Counts: Decodable, Sendable { let requests: Int; let upcoming: Int; let completed: Int }

    let id: Int
    let code: String
    let title: String
    let status: String
    let description: String?
    let brief: String?
    let collaborationType: String?
    let images: [Photo]
    let rewards: [Invitation.Reward]
    let minFollowers: Int?
    let platforms: [String]?
    let nicheIds: [Int]?
    let allowIneligibleToApply: Bool
    let guestsAllowed: Int
    let deliverDays: Int?
    let contentReuse: String?
    let repeatAllowed: Bool?
    let locationMode: String?
    let locations: [HouseOptions.Location]
    let slots: [Slot]
    let counts: Counts
    /// Only from this status up, and what it adds for higher ones.
    var minStatus: String? = nil
    var minStatusLabel: String? = nil
    var extra: Invitation.Extra? = nil

    var isLive: Bool { status == "active" }
    /// Its next date, or "9 dates from 05/01/2027".
    var dates: String? {
        let ahead = slots.filter(\.isAhead).sorted { $0.startsAt < $1.startsAt }
        guard let first = ahead.first else { return nil }
        let day = BookingText.day(first.startsAt, anyTime: first.anyTime)
        return ahead.count > 1 ? "\(ahead.count) dates from \(day)" : day
    }
    var imageURLs: [URL] { images.compactMap { URL(string: $0.url) } }
}

/// A date as the API takes it. A time is this phone's local time, sent with
/// its offset; without one the bare calendar day goes.
struct SlotBody: Encodable, Sendable, Equatable {
    let startsAt: String
    let anyTime: Bool
    let capacity: Int
    let partySizeMax: Int
    let instantBook: Bool
    /// Booked at once from this status up; nil: everyone.
    var instantStatus: String? = nil

    static func moment(_ date: Date, anyTime: Bool) -> String {
        guard anyTime else { return date.formatted(.iso8601) }
        let parts = Calendar.current.dateComponents([.year, .month, .day], from: date)
        return String(format: "%04d-%02d-%02d", parts.year ?? 2000, parts.month ?? 1, parts.day ?? 1)
    }
}

struct RewardBody: Encodable, Sendable { let type: String; let details: String }

struct ExtraBody: Encodable, Sendable { let status: String; let guests: Int; let details: String? }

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
    let description: String
    let brief: String
    let collaborationType: String
    let rewards: [RewardBody]
    let minFollowers: Int
    let platforms: [String]
    let nicheIds: [Int]
    let allowIneligibleToApply: Bool
    let guestsAllowed: Int
    let deliverDays: Int
    let contentReuse: String
    let repeatAllowed: Bool
    let locationMode: String
    let locationIds: [Int]?
    let slots: [SlotBody]
    let minStatus: String?
    let extra: ExtraBody?
}

/// `PATCH /house/invitations/{code}`: only what changed.
struct InvitationPatch: Encodable, Sendable {
    var title: String?
    var description: String?
    var brief: String?
    var rewards: [RewardBody]?
    var minFollowers: Int?
    var guestsAllowed: Int?
    var allowIneligibleToApply: Bool?
    var deliverDays: Int?
    var contentReuse: String?
    var repeatAllowed: Bool?
    var locationMode: String?
    var locationIds: [Int]?
    var status: String?
    var minStatus: Clearable<String>?
    var extra: Clearable<ExtraBody>?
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
        let lat: Double
        let lng: Double
        let inUse: Bool
        var name: String { label ?? address }
    }

    let data: [Place]
    let max: Int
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
        var label: String { rawValue.capitalized }
    }

    enum Show: String, CaseIterable, Sendable {
        case everyone, saved
        var label: String { self == .everyone ? "Everyone" : "Saved" }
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

    let member: Member
    let bookings: [Booking]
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
    private struct PlaceBody: Encodable, Sendable { let placeId: String }
    private struct KeysBody: Encodable, Sendable { let images: [String] }
    private struct Staged: Decodable, Sendable { let cover: String; let url: String }
    private struct Suggestions: Decodable, Sendable { let data: [SuggestedCreator] }
    private struct Saved: Decodable, Sendable { let saved: Bool }
    private struct TonightBody: Encodable, Sendable { let startsAt: String; let capacity: Int; let locationId: Int? }
    private struct ClosedBody: Encodable, Sendable { let closed: Bool }
    private struct InviteBody: Encodable, Sendable { let username: String; let slotId: Int; let note: String?; let locationId: Int? }
    private struct Invited: Decodable, Sendable { let code: String }
    private struct ScanBody: Encodable, Sendable { let collaborationId: Int; let card: String; let typed: Bool }

    private static func server(_ session: Session) throws -> APIClient {
        guard let api = session.api, session.me != nil else {
            throw APIError(status: 0, code: "preview", message: "This preview build has no server.")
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

    /// Places for later today, booked at once; the answer says how many creators were told.
    static func offerTonight(_ code: String, at: Date, places: Int, location: Int?, _ s: Session) async throws -> Tonight {
        try await server(s).post("house/invitations/\(code)/tonight", TonightBody(startsAt: SlotBody.moment(at, anyTime: false), capacity: places, locationId: location))
    }

    static func suggestions(_ code: String, _ s: Session) async throws -> [SuggestedCreator] {
        try await server(s).get("house/invitations/\(code)/suggestions", as: Suggestions.self).data
    }

    static func invite(_ username: String, to code: String, slot: Int, note: String, location: Int?, _ s: Session) async throws -> String {
        let trimmed = note.trimmingCharacters(in: .whitespacesAndNewlines)
        let body = InviteBody(username: username, slotId: slot, note: trimmed.isEmpty ? nil : trimmed, locationId: location)
        return try await server(s).post("house/invitations/\(code)/invite", body, as: Invited.self).code
    }

    // MARK: Locations

    static func locations(_ s: Session) async throws -> HouseLocations { try await server(s).get("house/locations") }

    static func searchAddress(_ q: String, _ s: Session) async throws -> [AddressResult] {
        try await server(s).get("house/locations/search?q=\(query(q))", as: Search.self).data
    }

    static func addLocation(_ placeId: String, _ s: Session) async throws -> HouseLocations {
        try await server(s).post("house/locations", PlaceBody(placeId: placeId))
    }

    static func removeLocation(_ id: Int, _ s: Session) async throws -> HouseLocations {
        try await server(s).delete("house/locations/\(id)")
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

    static func checkIn(_ booking: Booking, card: String, typed: Bool, _ s: Session) async throws -> Booking {
        try await server(s).post("house/scan", ScanBody(collaborationId: booking.id, card: card, typed: typed))
    }
}

/// The answer to an offer for tonight.
struct Tonight: Decodable, Sendable {
    let invitation: HouseInvitation
    let told: Int

    var words: String {
        switch told {
        case 0: return "Offered for tonight"
        case 1: return "Offered for tonight. 1 creator nearby knows."
        default: return "Offered for tonight. \(HouseText.figure(told)) creators nearby know."
        }
    }
}

/// Counts and figures in the web's words (format.ts).
enum HouseText {
    /// Always digits (user decision 2026-12-25): "3", "1,200".
    static func figure(_ n: Int) -> String { n.formatted(.number.locale(Locale(identifier: "en_GB"))) }

    static func count(_ n: Int, _ one: String, _ many: String) -> String { n == 1 ? "1 \(one)" : "\(n == 0 ? "No" : figure(n)) \(many)" }

    static func welcome(_ rate: Double?) -> String {
        guard let rate else { return "No requests answered yet" }
        if rate >= 75 { return "Welcomes most requests" }
        return rate >= 40 ? "Welcomes many requests" : "Selective with requests"
    }

    static func guests(_ n: Int) -> String { n == 0 ? "None" : "\(n)" }
}
