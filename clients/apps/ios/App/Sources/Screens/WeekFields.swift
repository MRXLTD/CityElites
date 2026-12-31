import DesignSystem
import SwiftUI

/// Opening hours (the web's `HoursFields`): seven days, each open or closed; the first
/// one's hours can be used for all. A brand's own, and those of one of its locations.
struct WeekFields: View {
    @Environment(\.theme) private var theme
    @Binding var week: [AboutData.Day]

    /// All seven days, what is not known closed.
    static func full(_ kept: [AboutData.Day]?) -> [AboutData.Day] {
        (1 ... 7).map { day in kept?.first { $0.day == day } ?? AboutData.Day(day: day, opens: nil, closes: nil) }
    }

    static func isReady(_ week: [AboutData.Day]) -> Bool { week.contains { $0.opens != nil && $0.closes != nil } }

    private var first: AboutData.Day? { week.first { $0.opens != nil && $0.closes != nil } }

    var body: some View {
        VStack(alignment: .leading, spacing: 16) {
            VStack(spacing: 0) {
                ForEach(week.indices, id: \.self) { i in
                    if i > 0 { Divider().overlay(theme.border) }
                    row(i)
                }
            }
            if let first, let opens = first.opens, let closes = first.closes {
                Button(tr("Every day \(opens) to \(closes)")) {
                    week = week.map { AboutData.Day(day: $0.day, opens: opens, closes: closes) }
                }
                .buttonStyle(.secondaryCompact)
            }
        }
    }

    private func row(_ i: Int) -> some View {
        let name: String = AboutLook.day(week[i].day)
        let isOpen: Bool = week[i].opens != nil
        return HStack(spacing: 8) {
            Toggle(name, isOn: Binding(get: { isOpen }, set: { open(i, $0) }))
                .labelsHidden()
                .tint(theme.switchOn)
            Text(String(name.prefix(3))).padding(.leading, 6).accessibilityHidden(true)
            Spacer(minLength: 4)
            if isOpen {
                time(tr("\(name), opens at"), Binding(get: { week[i].opens }, set: { week[i].opens = $0 }))
                time(tr("\(name), closes at"), Binding(get: { week[i].closes }, set: { week[i].closes = $0 }))
            } else {
                Text(tr("Closed")).foregroundStyle(theme.fgMuted)
            }
        }
        .frame(minHeight: 56)
    }

    private func open(_ i: Int, _ on: Bool) {
        let like = first
        week[i].opens = on ? like?.opens ?? "12:00" : nil
        week[i].closes = on ? like?.closes ?? "22:00" : nil
    }

    private func time(_ label: String, _ value: Binding<String?>) -> some View {
        let date = Binding<Date>(
            get: { Self.clock.date(from: value.wrappedValue ?? "12:00") ?? Date() },
            set: { value.wrappedValue = Self.clock.string(from: $0) }
        )
        return DatePicker(label, selection: date, displayedComponents: .hourAndMinute)
            .labelsHidden()
            .environment(\.locale, Locale(identifier: "en_GB"))
            .environment(\.timeZone, Self.clock.timeZone)
    }

    /// The server's "18:30", whatever the phone's own clock looks like.
    private static let clock: DateFormatter = {
        let format = DateFormatter()
        format.calendar = Calendar(identifier: .gregorian)
        format.locale = Locale(identifier: "en_US_POSIX")
        format.timeZone = TimeZone(identifier: "UTC") ?? .current
        format.dateFormat = "HH:mm"
        return format
    }()
}
