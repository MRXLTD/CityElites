import DesignSystem
import Foundation

/// When a place is open, held against the dates of an invitation (user decision
/// 2026-12-30; the web's `hours.ts`).
enum HouseHours {
    typealias Week = [AboutData.Day]

    struct Range: Equatable, Sendable { let from: String; let until: String }
    struct Place: Sendable { let label: String; let hours: Week? }

    /// What is set for a day: two hours, or a time.
    struct Chosen: Sendable { let day: Date; var range: Range?; var at: String? }

    enum On: Equatable { case unknown, closed, open(Range) }

    /// "2026-12-30", the calendar day on this phone.
    static func dayKey(_ date: Date) -> String {
        let parts = Calendar(identifier: .gregorian).dateComponents([.year, .month, .day], from: date)
        return String(format: "%04d-%02d-%02d", parts.year ?? 2000, parts.month ?? 1, parts.day ?? 1)
    }

    static func on(_ week: Week?, _ day: Date) -> On {
        guard let week else { return .unknown }
        // Apple's week begins on Sunday, ours on Monday.
        let number: Int = (Calendar(identifier: .gregorian).component(.weekday, from: day) + 5) % 7 + 1
        guard let hours = week.first(where: { $0.day == number }), let opens = hours.opens, let closes = hours.closes else { return .closed }
        return .open(Range(from: opens, until: closes))
    }

    /// What "Any time" begins with: the hours of the first place that is open, or the brand's.
    static func usual(_ places: [Place], _ brand: Week?, _ day: Date) -> Range? {
        let known: [On] = places.isEmpty ? [on(brand, day)] : places.map { on($0.hours ?? brand, day) }
        for case let .open(range) in known { return range }
        return nil
    }

    /// Beside one date.
    static func notices(_ places: [Place], _ brand: Week?, _ chosen: Chosen) -> [String] {
        others(places, brand, chosen).map { place, open in
            open.map { tr("\(place) is open \($0.from) – \($0.until) that day.") } ?? tr("\(place) is closed that day.")
        }
    }

    /// Below the places themselves: a line for each place and its hours, with the dates.
    static func notices(_ places: [Place], _ brand: Week?, _ dates: [Chosen]) -> [String] {
        var lines: [(place: String, open: Range?, days: [String])] = []
        for chosen in dates {
            let day: String = BookingText.numbers(chosen.day)
            for (place, open) in others(places, brand, chosen) {
                if let i = lines.firstIndex(where: { $0.place == place && $0.open == open }) {
                    if !lines[i].days.contains(day) { lines[i].days.append(day) }
                } else {
                    lines.append((place, open, [day]))
                }
            }
        }
        return lines.map { line in
            let days: String = line.days.joined(separator: ", ")
            return line.open.map { tr("\(line.place) is open \($0.from) – \($0.until) on \(days).") } ?? tr("\(line.place) is closed on \(days).")
        }
    }

    /// The places that are closed that day (nil), or open at other hours than the ones that are set.
    private static func others(_ places: [Place], _ brand: Week?, _ chosen: Chosen) -> [(String, Range?)] {
        let usual: On = on(brand, chosen.day)
        return places.compactMap { place in
            switch on(place.hours, chosen.day) {
            case .unknown: return nil
            case .closed: return (place.label, nil)
            case .open(let open):
                if let at = chosen.at { return isOpen(at: minutes(at), open) ? nil : (place.label, open) }
                guard let range = chosen.range else { return nil }
                let fits: Bool = inside(range, open) && (usual == .open(open) || range == open)
                return fits ? nil : (place.label, open)
            }
        }
    }

    private static func minutes(_ clock: String) -> Int {
        let parts = clock.split(separator: ":").compactMap { Int($0) }
        return (parts.first ?? 0) * 60 + (parts.count > 1 ? parts[1] : 0)
    }

    /// An end before the start is after midnight.
    private static func span(_ r: Range) -> (Int, Int) {
        let from = minutes(r.from), until = minutes(r.until)
        return (from, until <= from ? until + 1440 : until)
    }

    private static func inside(_ r: Range, _ open: Range) -> Bool {
        let (a, b) = span(r), (from, until) = span(open)
        return (a >= from && b <= until) || (a + 1440 >= from && b + 1440 <= until)
    }

    private static func isOpen(at: Int, _ open: Range) -> Bool {
        let (from, until) = span(open)
        return (at >= from && at < until) || at + 1440 < until
    }

    /// The server's "18:30", whatever the phone's own clock looks like.
    static let clock: DateFormatter = {
        let format = DateFormatter()
        format.calendar = Calendar(identifier: .gregorian)
        format.locale = Locale(identifier: "en_US_POSIX")
        format.dateFormat = "HH:mm"
        return format
    }()
}
