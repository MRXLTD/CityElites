import DesignSystem
import SwiftUI

/// Discover's filters in a sheet, as in the Club (user decision 2026-12-25):
/// near you or on one of your trips, the order, for you or all, and the niche.
struct DiscoverFilters: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    @Binding var show: DiscoverScreen.Show
    @Binding var sort: DiscoverScreen.Sort
    @Binding var niche: String?
    @Binding var trip: Trip?
    let niches: [String]
    /// Why "Near you" cannot use the phone's location.
    let note: String?
    /// Back to the start; nil while nothing is chosen.
    let clear: (() -> Void)?

    @State private var trips: TripList?
    @State private var adds = false

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 26) {
                    FormGroup("Where") { places }
                    FormGroup("Sort by") {
                        TabSlider("Sort by", selection: $sort, options: DiscoverScreen.Sort.allCases.map { (value: $0, label: $0.label) })
                        if let note { Text(note).font(.footnote).foregroundStyle(theme.fgMuted) }
                    }
                    FormGroup("Show") {
                        TabSlider("Show", selection: $show, options: DiscoverScreen.Show.allCases.map { (value: $0, label: $0.label) })
                    }
                    if !niches.isEmpty { FormGroup("Niche") { nichePills } }
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationTitle("Filters")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) { Button("Clear") { clear?() }.disabled(clear == nil) }
                ToolbarItem(placement: .confirmationAction) { Button("Done") { dismiss() } }
            }
            .task { trips = try? await TripsAPI.list(session) }
            .sheet(isPresented: $adds) {
                TripSheet(trip: nil) { list, mine in
                    trips = list
                    if let mine { trip = mine }
                }
            }
        }
        .presentationDetents([.large])
    }

    private var places: some View {
        FlowLayout(spacing: 8) {
            ChoicePill("Near me", on: trip == nil) { trip = nil }
            ForEach(trips?.data ?? []) { one in
                ChoicePill("\(one.city), \(one.days)", on: trip?.id == one.id) { trip = one }
            }
            if let trips, trips.data.count < trips.max {
                ChoicePill("+ Add a trip", on: false) { adds = true }.accessibilityLabel("Add a trip")
            }
        }
    }

    private var nichePills: some View {
        FlowLayout(spacing: 8) {
            ChoicePill("All niches", on: niche == nil) { niche = nil }
            ForEach(niches, id: \.self) { name in
                ChoicePill(name, on: niche == name) { niche = niche == name ? nil : name }
            }
        }
    }
}
