import DesignSystem
import SwiftUI

/// The brand's locations as pills, "All locations" first (the builder and the edit sheet).
struct PlacePicker: View {
    let locations: [HouseOptions.Location]
    @Binding var chosen: ChosenPlaces

    var body: some View {
        FlowLayout(spacing: 8) {
            ChoicePill(tr("All locations"), on: chosen.all) { chosen = ChosenPlaces() }
            ForEach(locations) { place in
                ChoicePill(place.name, on: chosen.has(place.id)) { chosen.toggle(place.id, own: locations.map(\.id)) }
            }
        }
    }
}
