import DesignSystem
import MapKit
import SwiftUI

/// The brand's locations (the web's /house/locations): a map, the list
/// (swipe to remove, never the last nor one in use) and an address search.
struct LocationsScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var places: HouseLocations?
    @State private var q = ""
    @State private var results: [AddressResult]?
    @State private var searching = false
    @State private var working = false
    @State private var failure: String?
    @State private var asksRemove: HouseLocations.Place?

    var body: some View {
        List {
            if let failure { FormMessage(failure).listRowBackground(Color.clear) }
            if let places {
                if !places.data.isEmpty {
                    Section {
                        PlacesMap(places: places.data).frame(height: 220).listRowInsets(EdgeInsets()).listRowBackground(theme.surface)
                    }
                }
                Section {
                    if places.data.isEmpty {
                        Text("Add your first location so creators know where to go.").font(.subheadline).foregroundStyle(theme.fgMuted)
                            .listRowBackground(theme.surface)
                    }
                    ForEach(places.data) { place in row(place, last: places.data.count == 1) }
                } header: {
                    Text("Your locations · \(places.data.count) of \(places.max)")
                }
                if !places.data.isEmpty, session.me?.imageUrl == nil {
                    Section {
                        NavigationLink(value: AppRoute.account) { Label("Add a profile picture", systemImage: "person.crop.circle.badge.plus") }
                            .listRowBackground(theme.surface)
                    } footer: {
                        Text("One more step: add a profile picture.")
                    }
                }
                add(places)
            } else if failure == nil {
                ProgressView().frame(maxWidth: .infinity).listRowBackground(Color.clear)
            }
        }
        .scrollContentBackground(.hidden)
        .scrollDismissesKeyboard(.interactively)
        .topGlass()
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .navigationTitle("Locations")
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
        .task(id: q) { await search() }
        .confirmationDialog("Remove this location?", isPresented: Binding(get: { asksRemove != nil }, set: { if !$0 { asksRemove = nil } }), titleVisibility: .visible, presenting: asksRemove) { place in
            Button("Remove", role: .destructive) { Task { await run { try await HouseAPI.removeLocation(place.id, session) } } }
        } message: { Text($0.name) }
    }

    private func row(_ place: HouseLocations.Place, last: Bool) -> some View {
        let fixed = last || place.inUse
        return HStack(spacing: 12) {
            VStack(alignment: .leading, spacing: 3) {
                Text(place.name).font(.subheadline)
                if place.address != place.name { Text(place.address).font(.footnote).foregroundStyle(theme.fgMuted) }
                if place.inUse {
                    Text("Used by an invitation or an open booking").font(.footnote).foregroundStyle(theme.fgMuted)
                } else if last {
                    Text("You need at least one location").font(.footnote).foregroundStyle(theme.fgMuted)
                }
            }
            Spacer(minLength: 8)
            if !fixed {
                Button { asksRemove = place } label: {
                    Image(systemName: "minus.circle").foregroundStyle(theme.fgMuted).frame(width: 44, height: 44).contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel("Remove \(place.name)")
            }
        }
        .listRowBackground(theme.surface)
        .disabled(working)
    }

    @ViewBuilder
    private func add(_ places: HouseLocations) -> some View {
        Section {
            if places.data.count >= places.max {
                Text("You have the maximum of \(places.max) locations. Remove one to add another.").font(.subheadline).foregroundStyle(theme.fgMuted)
                    .listRowBackground(theme.surface)
            } else {
                HStack {
                    TextField("Search an address", text: $q).autocorrectionDisabled().textContentType(.fullStreetAddress)
                    if searching { ProgressView() }
                }
                .listRowBackground(theme.surface)
                if let results {
                    if results.isEmpty {
                        Text("No matching address. Try the street and city.").font(.subheadline).foregroundStyle(theme.fgMuted).listRowBackground(theme.surface)
                    }
                    ForEach(results) { r in
                        Button {
                            Task {
                                await run { try await HouseAPI.addLocation(r.placeId, session) }
                                if failure == nil { q = ""; self.results = nil }
                            }
                        } label: {
                            Label(r.label, systemImage: "plus").font(.subheadline)
                        }
                        .disabled(working)
                        .listRowBackground(theme.surface)
                    }
                }
            }
        } header: {
            Text("Add a location")
        } footer: {
            Text("Street and number, then pick it from the list.")
        }
    }

    private func search() async {
        let text = q.trimmingCharacters(in: .whitespaces)
        guard text.count >= 3 else { results = nil; return }
        try? await Task.sleep(for: .milliseconds(450))
        guard !Task.isCancelled else { return }
        searching = true
        defer { searching = false }
        do {
            let found = try await HouseAPI.searchAddress(text, session)
            guard !Task.isCancelled else { return }
            results = found
            failure = nil
        } catch {
            guard !Task.isCancelled, !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func load() async { await run { try await HouseAPI.locations(session) } }

    private func run(_ call: () async throws -> HouseLocations) async {
        working = true
        defer { working = false }
        do {
            let before = places?.profileComplete
            let now = try await call()
            places = now
            failure = nil
            // The first location (with a photo) opens the account for publishing.
            if before != now.profileComplete, session.me?.profileComplete != now.profileComplete { await session.reloadMe() }
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// A greyscale map with an accent pin per location, as on Discover.
private struct PlacesMap: View {
    @Environment(\.theme) private var theme
    let places: [HouseLocations.Place]
    @State private var position: MapCameraPosition = .automatic
    @State private var tick = 0

    var body: some View {
        MapReader { proxy in
            Map(position: $position, interactionModes: [.pan, .zoom])
                .mapStyle(.standard(emphasis: .muted, pointsOfInterest: .excludingAll))
                .saturation(0)
                .onMapCameraChange(frequency: .continuous) { tick &+= 1 }
                .overlay {
                    ZStack {
                        let _ = tick
                        ForEach(places) { p in
                            if let point = proxy.convert(CLLocationCoordinate2D(latitude: p.lat, longitude: p.lng), to: .local) {
                                Circle().fill(theme.action).frame(width: 18, height: 18)
                                    .overlay { Circle().strokeBorder(theme.actionFg, lineWidth: 2) }
                                    .position(point)
                            }
                        }
                    }
                    .allowsHitTesting(false)
                }
        }
        .accessibilityElement(children: .ignore)
        .accessibilityLabel("Map of your locations")
        .onAppear(perform: frame)
        .onChange(of: places) { frame() }
    }

    private func frame() {
        let lats = places.map(\.lat), lngs = places.map(\.lng)
        guard let south = lats.min(), let north = lats.max(), let west = lngs.min(), let east = lngs.max() else { return }
        position = .region(MKCoordinateRegion(
            center: CLLocationCoordinate2D(latitude: (south + north) / 2, longitude: (west + east) / 2),
            span: MKCoordinateSpan(latitudeDelta: max(0.02, (north - south) * 1.6), longitudeDelta: max(0.02, (east - west) * 1.6))
        ))
    }
}
