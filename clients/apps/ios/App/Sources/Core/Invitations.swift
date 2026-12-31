import CoreLocation
import DesignSystem
import Foundation

/// `InvitationResource`: an invitation a creator can browse and request.
struct Invitation: Decodable, Sendable, Identifiable {
    struct Brand: Decodable, Sendable {
        let name: String
        let username: String
        let imageUrl: String?
        /// "4.9/5", once there are enough.
        var rating: String? = nil
    }

    /// What the creator makes, chosen by the brand: "2 Reels", "Instagram".
    struct Content: Codable, Sendable, Hashable {
        let kind: String
        var platform: String? = nil
        var platformLabel: String? = nil
        let format: String
        let count: Int
        let label: String
    }

    struct Language: Decodable, Sendable, Hashable {
        let code: String
        let name: String
    }

    /// Something sent, picked up or opened, with nothing to visit.
    struct Gift: Decodable, Sendable {
        /// post, pickup or code
        let by: String
        let label: String
        /// Whoever comes first has it at once.
        let firstCome: Bool
        let until: String
        let left: Int?
    }

    struct Reward: Decodable, Sendable, Hashable {
        let type: String
        let details: String
    }

    struct Location: Decodable, Sendable, Identifiable {
        let id: Int
        let address: String
        /// Street and city.
        let label: String?
        var city: String? = nil
        /// Around a city, for a brand without a place of its own.
        var radiusKm: Int? = nil
        let lat: Double
        let lng: Double
        var name: String { label ?? address }
        var coordinate: CLLocationCoordinate2D { .init(latitude: lat, longitude: lng) }
    }

    struct Slot: Decodable, Sendable, Identifiable {
        let id: Int
        let startsAt: String
        let anyTime: Bool
        let capacity: Int
        let remaining: Int
        let partySizeMax: Int
        let instantBook: Bool
        /// Any time between two hours, "12:00".
        var anyFrom: String? = nil
        var anyUntil: String? = nil

        /// "19.12.2026 · 19:30"
        var label: String { "\(day) · \(time)" }
        var day: String { BookingText.day(startsAt, anyTime: anyTime) }
        var time: String {
            guard !anyTime, let date = BookingText.parse(startsAt) else { return BookingText.anyTime(anyFrom, anyUntil) }
            return BookingText.time(date)
        }
    }

    /// From which status up: "Club and up".
    struct FromStatus: Decodable, Sendable, Hashable {
        let status: String
        let label: String
    }

    struct Eligibility: Decodable, Sendable {
        let eligible: Bool
        let mayRequest: Bool
    }

    struct Mine: Decodable, Sendable {
        let code: String
        let status: String
        /// The brand invited them.
        var byBrand: Bool? = nil
    }

    let id: Int
    let code: String
    let title: String
    let description: String?
    let brief: String?
    let collaborationType: String?
    let coverUrl: String?
    let images: [String]
    let brand: Brand
    let rewards: [Reward]
    let platforms: [String]
    let guestsAllowed: Int
    /// Days after the visit to deliver; 0: whenever it suits.
    let deliverDays: Int?
    var content: [Content]? = nil
    var contentSummary: String? = nil
    var languages: [Language]? = nil
    var gift: Gift? = nil
    /// With a brand that has no place of its own.
    var remote: Bool? = nil
    let locations: [Location]
    let niches: [String]
    let createdAt: String
    let slots: [Slot]
    let eligibility: Eligibility?
    let myCollaboration: Mine?
    /// They may ask (again) although there has been a booking.
    let mayRepeat: Bool?
    /// fresh, repeat (they have been here), by_request, over or open.
    var ask: String? = nil
    /// Only from this status up.
    var minStatus: FromStatus? = nil
    /// Higher statuses see it first: when it opens to this member (nil: it is open).
    var opensAt: String? = nil
    /// Their status shows it to them before everyone else, said as who: "an Insider Member".
    var early: Bool? = nil
    var earlyAs: String? = nil

    var canAsk: Bool { myCollaboration == nil || mayRepeat == true }

    var isIneligible: Bool { eligibility.map { !$0.eligible } ?? false }

    /// Only the brand can ask them: nothing here to send.
    var isClosed: Bool { eligibility.map { !$0.eligible && !$0.mayRequest } ?? false }

    /// Published in the last seven days: the card's "New" tag.
    var isNew: Bool {
        guard let created = BookingText.parse(createdAt) else { return false }
        return Date().timeIntervalSince(created) < 7 * 24 * 3600
    }

    var imageURLs: [URL] {
        let list = images.isEmpty ? [coverUrl].compactMap { $0 } : images
        return list.compactMap(URL.init(string:))
    }

    /// "Experience + Gift card"
    var rewardsLine: String { rewards.map { InvitationText.reward($0.type) }.joined(separator: " + ") }

    /// Kilometres to the nearest of the brand's places.
    func km(from point: CLLocation?) -> Double? {
        guard let point else { return nil }
        // A remote brand works all around its city, so there is no way to it within that.
        return locations.map { place -> Double in
            let far: Double = CLLocation(latitude: place.lat, longitude: place.lng).distance(from: point) / 1000
            return max(0, far - Double(remote == true ? place.radiusKm ?? 0 : 0))
        }.min()
    }

    /// A date that books at once (the "Instant" tag).
    var isInstant: Bool { slots.contains { $0.instantBook && $0.remaining > 0 } }
    /// The next date that still has a place; what has none comes last.
    var nextOpen: Date {
        let days: [Date] = slots.filter { $0.remaining > 0 }.compactMap { BookingText.parse($0.startsAt) }
        return days.filter { $0 > Date() }.min() ?? .distantFuture
    }
    /// Every date is taken.
    var isFull: Bool { !slots.isEmpty && slots.allSatisfy { $0.remaining <= 0 } }

    /// The dates still ahead, the next one first.
    var ahead: [Slot] {
        slots.filter { (BookingText.parse($0.startsAt) ?? .distantPast) > Date() }.sorted { $0.startsAt < $1.startsAt }
    }

    /// "05.01.2027"
    var nextDay: String? { ahead.first.map { BookingText.day($0.startsAt, anyTime: $0.anyTime) } }

    /// When it takes place: its one date (with the time where there is room), or "9 dates from 05.01.2027" (on a narrow card the next one alone).
    func dates(short: Bool) -> String? {
        guard let first = ahead.first, let day = nextDay else { return nil }
        if short { return day }
        if ahead.count > 1 { return tr("\(ahead.count) dates from \(day)") }
        return first.anyTime ? day : first.label
    }

    /// The question "When?" of its page: a gift says until when there is one.
    var when: (value: String, detail: String?) {
        guard let first = ahead.first else { return (tr("Date to be confirmed"), nil) }
        return ahead.count > 1 ? (tr("\(ahead.count) dates"), tr("From \(first.day)")) : (first.day, first.time)
    }

    /// "2 left", only when they are about to be gone; once they are, the tag says Waitlist.
    var placesLine: String? {
        let left = slots.reduce(0) { $0 + $1.remaining }
        return (1...3).contains(left) ? tr("\(left) left") : nil
    }

    /// One word on its photo: what matters most about it. Every invitation has one (user decision 2026-12-31).
    var photoTag: PhotoTag? {
        // Asked or booked already, or been there: how that stands.
        if let mine = myCollaboration, ask == "open" || ask == "over" {
            return PhotoTag(BookingText.status(mine.status), tone: BookingText.tone(mine.status))
        }
        // Not a match, but the brand takes requests all the same.
        if let eligibility, !eligibility.eligible {
            return eligibility.mayRequest ? PhotoTag(tr("By request"), tone: .warning) : PhotoTag(tr("By invitation"), tone: .neutral)
        }
        if isFull { return PhotoTag(tr("Waitlist"), tone: .warning) }
        if early == true { return PhotoTag(tr("Early access"), tone: .accent) }
        if isInstant { return PhotoTag(tr("Instant"), systemImage: "clock", tone: .positive) }
        if isNew { return PhotoTag(tr("New"), tone: .brand) }
        // In the member's own accent; nothing to take while it has no date or isn't open to them yet.
        return slots.isEmpty || opensAt != nil ? nil : PhotoTag(tr("Available"), tone: .accent)
    }
}

/// `POST /invitations/{code}/requests`
struct RequestBody: Encodable, Sendable {
    let slotId: Int
    let partySize: Int
    let note: String?
    let locationId: Int?
}

/// The web's words for invitations (en.ts `invitation.*`, `rewards.*`).
enum InvitationText {
    /// "Review", "Advertisement", "Attendance" (en.ts `collabType.*`).
    static func type(_ type: String?) -> String? {
        switch type {
        case "review": return tr("Review")
        case "advertisement": return tr("Advertisement")
        case "attendance": return tr("Attendance")
        case "gift": return tr("Gift")
        default: return nil
        }
    }

    /// Each kind has one icon, everywhere (user decision 2026-12-30).
    static func typeIcon(_ type: String?) -> String {
        switch type {
        case "review": return "star"
        case "advertisement": return "megaphone"
        case "attendance": return "ticket"
        case "gift": return "gift"
        default: return "envelope"
        }
    }

    /// How long there is for the content after the visit.
    static func deadline(_ days: Int?) -> String {
        guard let days, days > 0 else { return tr("No deadline") }
        return tr("Within \(days) days")
    }

    /// "In English or Latvian."
    static func languages(_ names: [String]) -> String? {
        guard let last = names.last else { return nil }
        return names.count > 1 ? tr("In \(names.dropLast().joined(separator: ", ")) or \(last).") : tr("In \(last).")
    }

    static func reward(_ type: String) -> String {
        switch type {
        case "experience": return tr("Experience")
        case "product": return tr("Product")
        case "gift_card": return tr("Gift card")
        case "custom": return tr("Custom terms")
        default: return type.capitalized
        }
    }
}

/// Invitation calls. Without a server (a preview build) they use sample data.
@MainActor
enum InvitationsAPI {
    static func list(eligibleOnly: Bool, query: String, session: Session) async throws -> [Invitation] {
        guard let api = session.api, session.me != nil else {
            let all = Sample.allInvitations.filter { !eligibleOnly || !$0.isIneligible }
            let q = query.trimmingCharacters(in: .whitespaces).lowercased()
            return q.isEmpty ? all : all.filter { $0.title.lowercased().contains(q) || $0.brand.name.lowercased().contains(q) }
        }
        var path = "invitations?per_page=50"
        if eligibleOnly { path += "&eligible=1" }
        let q = query.trimmingCharacters(in: .whitespaces)
        if !q.isEmpty, let encoded = q.addingPercentEncoding(withAllowedCharacters: .urlQueryAllowed.subtracting(CharacterSet(charactersIn: "&+=?"))) {
            path += "&q=\(encoded)"
        }
        let page: Page<Invitation> = try await api.get(path)
        return page.data
    }

    /// The brands a creator keeps; nobody else sees the list.
    static func savedBrands(session: Session) async throws -> [Profile.Person] {
        struct Answer: Decodable, Sendable { let brands: [Profile.Person] }
        guard let api = session.api, session.me != nil else { return Sample.savedBrands }
        let answer: Answer = try await api.get("saved/brands")
        return answer.brands
    }

    static func show(_ code: String, session: Session) async throws -> Invitation {
        guard let api = session.api, session.me != nil else {
            guard let item = Sample.allInvitations.first(where: { $0.code == code }) else {
                throw APIError(status: 404, code: "not_found", message: tr("That invitation could not be found."))
            }
            return item
        }
        return try await api.get("invitations/\(code)")
    }

    /// Up to three others they are eligible for: this one is full, declined or over.
    static func similar(_ code: String, session: Session) async throws -> [Invitation] {
        guard let api = session.api, session.me != nil else { return Array(Sample.allInvitations.filter { $0.code != code && !$0.isIneligible }.prefix(3)) }
        let page: Page<Invitation> = try await api.get("invitations/\(code)/similar")
        return page.data
    }

    static func request(_ code: String, body: RequestBody, session: Session) async throws -> Booking {
        guard let api = session.api, session.me != nil else {
            throw APIError(status: 0, code: "preview", message: tr("This preview build has no server, so nothing can change."))
        }
        return try await api.post("invitations/\(code)/requests", body)
    }

}

/// One fix of the device's location, asking permission the first time.
@MainActor
final class LocationFetcher: NSObject, CLLocationManagerDelegate {
    enum Failure: Error { case denied, unavailable }

    private let manager = CLLocationManager()
    private var waiting: CheckedContinuation<CLLocation, Error>?

    override init() {
        super.init()
        manager.delegate = self
        manager.desiredAccuracy = kCLLocationAccuracyHundredMeters
    }

    func current() async throws -> CLLocation {
        switch manager.authorizationStatus {
        case .denied, .restricted: throw Failure.denied
        default: break
        }
        if let last = manager.location, Date().timeIntervalSince(last.timestamp) < 300 { return last }
        return try await withCheckedThrowingContinuation { continuation in
            waiting?.resume(throwing: Failure.unavailable)
            waiting = continuation
            if manager.authorizationStatus == .notDetermined {
                manager.requestWhenInUseAuthorization()
            } else {
                manager.requestLocation()
            }
        }
    }

    private func finish(_ result: Result<CLLocation, Error>) {
        waiting?.resume(with: result)
        waiting = nil
    }

    nonisolated func locationManagerDidChangeAuthorization(_ manager: CLLocationManager) {
        let status = manager.authorizationStatus
        Task { @MainActor in
            guard self.waiting != nil else { return }
            switch status {
            case .authorizedWhenInUse, .authorizedAlways: self.manager.requestLocation()
            case .denied, .restricted: self.finish(.failure(Failure.denied))
            default: break
            }
        }
    }

    nonisolated func locationManager(_ manager: CLLocationManager, didUpdateLocations locations: [CLLocation]) {
        guard let location = locations.last else { return }
        Task { @MainActor in self.finish(.success(location)) }
    }

    nonisolated func locationManager(_ manager: CLLocationManager, didFailWithError error: Error) {
        let denied = (error as? CLError)?.code == .denied
        Task { @MainActor in self.finish(.failure(denied ? Failure.denied : Failure.unavailable)) }
    }
}
