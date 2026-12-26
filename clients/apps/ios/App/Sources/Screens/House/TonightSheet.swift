import DesignSystem
import SwiftUI

/// Places for later today, booked at once; eligible creators nearby are told
/// (user decision 2026-12-25; the web's `TonightCard`).
struct TonightSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let invitation: HouseInvitation
    let offered: @MainActor (Tonight) -> Void

    @State private var time = Self.soon
    @State private var places = 2
    @State private var place: Int?
    @State private var failure: String?
    @State private var working = false

    /// The next full hour, an hour from now at the least; the last one of the day in the evening.
    private static var soon: Date {
        let calendar = Calendar.current, now = Date()
        let later = now.addingTimeInterval(2 * 3600)
        let hour = calendar.isDate(later, inSameDayAs: now) ? calendar.component(.hour, from: later) : 23
        return calendar.date(bySettingHour: hour, minute: 0, second: 0, of: now) ?? now
    }

    private var location: Int? { invitation.locations.count == 1 ? invitation.locations[0].id : place }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 22) {
                    Text("Eligible creators nearby get a notice. Whoever is first is booked at once, without your approval.")
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                    if let failure { FormMessage(failure) }
                    Card {
                        VStack(spacing: 0) {
                            DatePicker("Time", selection: $time, displayedComponents: .hourAndMinute).padding(.vertical, 8)
                            Divider().overlay(theme.border)
                            Stepper("Places: \(places)", value: $places, in: 1 ... 20).padding(.vertical, 8)
                        }
                        .font(.subheadline)
                        .foregroundStyle(theme.fg)
                        .tint(theme.accent)
                        .environment(\.locale, Locale(identifier: "en_GB"))
                    }
                    if invitation.locations.count > 1 {
                        FormGroup("Location") {
                            FlowLayout(spacing: 8) {
                                ForEach(invitation.locations) { one in
                                    ChoicePill(one.name, on: place == one.id) { place = one.id }
                                }
                            }
                        }
                    }
                    Button("Offer tonight") { Task { await offer() } }
                        .buttonStyle(.primary)
                        .disabled(working || location == nil)
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationTitle("Offer places tonight")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel") { dismiss() } } }
        }
        .presentationDetents([.medium, .large])
    }

    private func offer() async {
        working = true
        failure = nil
        defer { working = false }
        do {
            let answer = try await HouseAPI.offerTonight(invitation.code, at: time, places: places, location: location, session)
            offered(answer)
            dismiss()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
