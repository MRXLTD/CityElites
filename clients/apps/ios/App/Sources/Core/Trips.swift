import CoreLocation
import Foundation

/// A creator's trip (`/trips`): brands there see that they are coming, and
/// Discover shows what is open on those days (user decision 2026-12-25).
struct Trip: Decodable, Sendable, Identifiable, Hashable {
    let id: Int
    let cityId: Int
    let city: String
    let country: String?
    let lat: Double?
    let lng: Double?
    /// The first and the last day: "2027-02-12".
    let startsOn: String
    let endsOn: String

    var days: String { TripText.days(startsOn, endsOn) }
    var place: String { country.map { "\(city), \($0)" } ?? city }
    var point: CLLocation? {
        guard let lat, let lng else { return nil }
        return CLLocation(latitude: lat, longitude: lng)
    }
}

struct TripList: Decodable, Sendable {
    let data: [Trip]
    let max: Int
}

/// Where a creator is going, as others see it (the Club, a brand's suggestions, a profile).
struct TripNote: Decodable, Sendable, Hashable {
    let city: String
    let startsOn: String
    let endsOn: String

    var days: String { TripText.days(startsOn, endsOn) }
    var line: String { "In \(city), \(days)" }
}

enum TripText {
    /// "12–15 May", "28 Dec – 2 Jan", "12 May" (the web's `formatDays`).
    static func days(_ from: String, _ to: String) -> String {
        guard let first = day(from), let last = day(to) else { return "" }
        if from == to { return dayMonth(first) }
        if from.prefix(7) == to.prefix(7) { return "\(number(first))–\(dayMonth(last))" }
        return "\(dayMonth(first)) – \(dayMonth(last))"
    }

    /// "2027-02-12" as midday of that day on this phone, for a date picker.
    static func day(_ text: String) -> Date? {
        let parts = text.prefix(10).split(separator: "-").compactMap { Int($0) }
        guard parts.count == 3 else { return nil }
        return Calendar.current.date(from: DateComponents(year: parts[0], month: parts[1], day: parts[2], hour: 12))
    }

    private static func number(_ date: Date) -> String { "\(Calendar.current.component(.day, from: date))" }

    private static func dayMonth(_ date: Date) -> String {
        date.formatted(Date.FormatStyle().locale(Locale(identifier: "en_GB")).day().month(.abbreviated))
    }
}

@MainActor
enum TripsAPI {
    private struct Body: Encodable, Sendable { let cityId: Int; let startsOn: String; let endsOn: String }

    static func list(_ session: Session) async throws -> TripList {
        guard let api = session.api, session.me != nil else { return TripList(data: Sample.trips, max: 10) }
        return try await api.get("trips")
    }

    static func save(_ id: Int?, city: Int, from: Date, to: Date, _ session: Session) async throws -> TripList {
        let api = try AccountAPI.server(session)
        let body = Body(cityId: city, startsOn: SlotBody.moment(from, anyTime: true), endsOn: SlotBody.moment(to, anyTime: true))
        if let id { return try await api.put("trips/\(id)", body) }
        return try await api.post("trips", body)
    }

    static func remove(_ id: Int, _ session: Session) async throws -> TripList {
        try await AccountAPI.server(session).delete("trips/\(id)")
    }
}
