import CoreLocation
import DesignSystem
import Foundation

/// `InvitationResource`: an invitation a creator can browse and request.
struct Invitation: Decodable, Sendable, Identifiable {
    struct Brand: Decodable, Sendable {
        let name: String
        let username: String
        let imageUrl: String?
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
        /// Offered for today: booked at once, at one place of the brand's.
        var tonight: Bool? = nil
        var locationId: Int? = nil

        var isTonight: Bool { tonight == true }
        /// "Tonight · 19:30", or the day and time.
        var label: String {
            let day = BookingText.slot(startsAt, anyTime: anyTime)
            guard isTonight, let time = day.components(separatedBy: " · ").last else { return day }
            return "Tonight · \(time)"
        }
    }

    /// From which status up: "Club and up".
    struct FromStatus: Decodable, Sendable, Hashable {
        let status: String
        let label: String
    }

    /// What the brand adds from a status up (user decision 2026-12-25); `yours`: this member has it.
    struct Extra: Decodable, Sendable, Hashable {
        let status: String
        let label: String
        let guests: Int
        let details: String?
        let yours: Bool?

        /// "1 more guest", "2 more guests"
        var guestsLine: String? { guests == 0 ? nil : guests == 1 ? "1 more guest" : "\(guests) more guests" }
    }

    struct Eligibility: Decodable, Sendable {
        struct Reasons: Decodable, Sendable {
            struct Followers: Decodable, Sendable { let ok: Bool; let need: Int?; let have: Int }
            struct Niche: Decodable, Sendable { let ok: Bool }
            struct Platforms: Decodable, Sendable { let ok: Bool; let need: [String] }
            struct Status: Decodable, Sendable { let ok: Bool }
            let followers: Followers
            let niche: Niche
            let platform: Platforms
            var status: Status? = nil
        }

        let eligible: Bool
        let mayRequest: Bool
        let reasons: Reasons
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
    let minFollowers: Int?
    let platforms: [String]
    let guestsAllowed: Int
    /// Days after the visit to deliver, and what the brand may do with the content (none, own, ads).
    let deliverDays: Int?
    let contentReuse: String?
    let locations: [Location]
    let niches: [String]
    let createdAt: String
    let slots: [Slot]
    let eligibility: Eligibility?
    let myCollaboration: Mine?
    /// They have been here, and the brand lets them come again on another date.
    let mayRepeat: Bool?
    /// Only from this status up.
    var minStatus: FromStatus? = nil
    var extra: Extra? = nil
    /// Higher statuses see it first: when it opens to this member (nil: it is open).
    var opensAt: String? = nil
    /// Their status shows it to them before everyone else, said as who: "an Insider Member".
    var early: Bool? = nil
    var earlyAs: String? = nil

    var canAsk: Bool { myCollaboration == nil || mayRepeat == true }

    var isIneligible: Bool { eligibility.map { !$0.eligible } ?? false }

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
        return locations.map { CLLocation(latitude: $0.lat, longitude: $0.lng).distance(from: point) / 1000 }.min()
    }

    /// A date that books at once (the "Instant" tag).
    var isInstant: Bool { slots.contains { $0.instantBook && $0.remaining > 0 } }
    var isTonight: Bool { slots.contains { $0.isTonight && $0.remaining > 0 } }
    /// The next date that still has a place; what has none comes last.
    var nextOpen: Date {
        let days: [Date] = slots.filter { $0.remaining > 0 }.compactMap { BookingText.parse($0.startsAt) }
        return days.filter { $0 > Date() }.min() ?? .distantFuture
    }
    /// Every date is taken.
    var isFull: Bool { !slots.isEmpty && slots.allSatisfy { $0.remaining <= 0 } }

    /// The dates still ahead, the next one first.
    private var ahead: [Slot] {
        slots.filter { (BookingText.parse($0.startsAt) ?? .distantPast) > Date() }.sorted { $0.startsAt < $1.startsAt }
    }

    /// "05.01.2027"
    var nextDay: String? { ahead.first.map { BookingText.day($0.startsAt, anyTime: $0.anyTime) } }

    /// When it takes place: its one date (with the time where there is room), or "9 dates from 05.01.2027" (on a narrow card "From 05.01.2027").
    func dates(short: Bool) -> String? {
        guard let first = ahead.first, let day = nextDay else { return nil }
        if ahead.count > 1 { return short ? "From \(day)" : "\(ahead.count) dates from \(day)" }
        return short || first.anyTime ? day : BookingText.slot(first.startsAt, anyTime: false)
    }

    /// "2 left", only when they are about to be gone.
    var placesLine: String? {
        let left = slots.reduce(0) { $0 + $1.remaining }
        guard !slots.isEmpty, left <= 3 else { return nil }
        return left > 0 ? "\(left) left" : "Full"
    }

    /// One word on its photo: what matters most about it.
    var photoTag: PhotoTag? {
        // Not a match, but the brand takes requests all the same.
        if let eligibility, !eligibility.eligible {
            return eligibility.mayRequest ? PhotoTag("By request", tone: .warning) : PhotoTag("By invitation", tone: .neutral)
        }
        if isTonight { return PhotoTag("Tonight", tone: .accent) }
        if early == true { return PhotoTag("Early access", tone: .accent) }
        if isInstant { return PhotoTag("Instant", systemImage: "clock", tone: .positive) }
        return isNew ? PhotoTag("New", tone: .brand) : nil
    }

    /// The reasons a creator is not eligible, in the web's words.

    var ineligibleReasons: [String] {
        guard let r = eligibility?.reasons else { return [] }
        var out: [String] = []
        if !r.followers.ok, let need = r.followers.need {
            _ = need
            out.append("This invitation requires a bigger audience.")
        }
        if !r.platform.ok {
            out.append("This invitation needs \(r.platform.need.map(Platform.name).joined(separator: ", ")).")
        }
        if !r.niche.ok {
            out.append("This invitation is for different niches than yours.")
        }
        if r.status?.ok == false, let minStatus {
            out.append("This invitation is for \(minStatus.label).")
        }
        return out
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
        case "review": return "Review"
        case "advertisement": return "Advertisement"
        case "attendance": return "Attendance"
        default: return nil
        }
    }

    static func typeHint(_ type: String?) -> String? {
        switch type {
        case "review": return "You share your own honest opinion."
        case "advertisement": return "You make the content as agreed, and the brand approves it."
        case "attendance": return "You come along. Nothing to deliver."
        default: return nil
        }
    }

    static func reward(_ type: String) -> String {
        switch type {
        case "experience": return "Experience"
        case "product": return "Product"
        case "gift_card": return "Gift card"
        case "custom": return "Custom terms"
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
                throw APIError(status: 404, code: "not_found", message: "That invitation could not be found.")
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
            throw APIError(status: 0, code: "preview", message: "This preview build has no server, so nothing can change.")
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
