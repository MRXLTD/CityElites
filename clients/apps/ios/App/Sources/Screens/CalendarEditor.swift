import EventKit
import EventKitUI
import SwiftUI

/// A confirmed visit in the iPhone's own form for a new event: the member picks
/// the calendar (Google's and Outlook's are there too once added to the phone)
/// and saves. iOS keeps the form to itself, so the app needs no access to anyone's calendar.
struct CalendarEditor: UIViewControllerRepresentable {
    let visit: Booking.Calendar
    let done: @MainActor () -> Void

    func makeCoordinator() -> Coordinator { Coordinator(done: done) }

    func makeUIViewController(context: Context) -> EKEventEditViewController {
        let store = EKEventStore()
        let event = EKEvent(eventStore: store)
        event.title = visit.title
        event.location = visit.place
        event.notes = visit.note
        event.url = visit.url.flatMap(URL.init(string:))
        event.isAllDay = visit.allDay
        if visit.allDay {
            let day = Self.day(visit.startsAt) ?? Date()
            event.startDate = day
            event.endDate = day
        } else {
            let start = BookingText.parse(visit.startsAt) ?? Date()
            event.startDate = start
            event.endDate = BookingText.parse(visit.endsAt) ?? start.addingTimeInterval(7200)
        }
        // The day before (at ten in the morning when it is any time that day), and two hours before.
        event.addAlarm(EKAlarm(relativeOffset: visit.allDay ? -14 * 3600 : -24 * 3600))
        if !visit.allDay { event.addAlarm(EKAlarm(relativeOffset: -2 * 3600)) }

        let form = EKEventEditViewController()
        form.eventStore = store
        form.event = event
        form.editViewDelegate = context.coordinator
        return form
    }

    /// "2027-02-12" as midday of that day on this phone.
    private static func day(_ text: String) -> Date? {
        let parts = text.prefix(10).split(separator: "-").compactMap { Int($0) }
        guard parts.count == 3 else { return nil }
        return Calendar.current.date(from: DateComponents(year: parts[0], month: parts[1], day: parts[2], hour: 12))
    }

    func updateUIViewController(_ form: EKEventEditViewController, context: Context) {}

    @MainActor
    final class Coordinator: NSObject, @preconcurrency EKEventEditViewDelegate {
        private let done: @MainActor () -> Void

        init(done: @escaping @MainActor () -> Void) { self.done = done }

        func eventEditViewController(_ controller: EKEventEditViewController, didCompleteWith action: EKEventEditViewAction) {
            done()
        }
    }
}
