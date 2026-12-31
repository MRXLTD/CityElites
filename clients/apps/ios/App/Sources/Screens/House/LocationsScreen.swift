import DesignSystem
import MapKit
import SwiftUI

/// The brand's locations (the web's /house/locations): where creators visit, or, without a
/// place of its own, the cities it works in (user decision 2026-12-30: "Remote"). One opens to
/// be changed or removed; whoever is booked there is asked about the new address.
struct LocationsScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var places: HouseLocations?
    /// The plan that has room for another one.
    @State private var plan: HouseOptions.Upgrade?
    /// The other way of working, looked at but not chosen yet.
    @State private var picked: Bool?
    @State private var search = AddressSearch()
    @State private var open: HouseLocations.Place?
    @State private var working = false
    @State private var failure: String?

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 24) {
                if let failure { FormMessage(failure) }
                if let places {
                    if !places.data.isEmpty {
                        PlacesMap(places: places.data).frame(height: 220).clipShape(TokenShape(theme.radius.lg))
                            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
                    }
                    part { kind(places) }
                    if isRemote(places) == places.remote, !places.data.isEmpty { part { list(places) } }
                    part { add(places) }
                } else if failure == nil {
                    LoadingPlace()
                    LoadingRows(3, title: 120)
                }
            }
            .padding(20)
            .padding(.bottom, 24)
        }
        .scrollDismissesKeyboard(.interactively)
        .topGlass()
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .ownTitle(tr("Locations"))
        .task { await load() }
        .refreshable { await load() }
        .afterPayment { await load() }
        .sheet(item: $open) { place in
            part { if let places { PlaceSheet(place: place, all: places) { self.places = $0 } } }
        }
    }

    private func isRemote(_ p: HouseLocations) -> Bool { picked ?? p.remote }

    private func kind(_ p: HouseLocations) -> some View {
        let remote: Bool = isRemote(p)
        let hint: String
        if remote != p.remote, !p.data.isEmpty {
            hint = remote ? tr("Your first city replaces your locations.") : tr("Your first address replaces your cities.")
        } else {
            hint = remote
                ? tr("You have no place that creators visit. Choose the cities you work in and how far around them, so creators nearby see your invitations first.")
                : tr("Creators visit you at your address.")
        }
        return VStack(alignment: .leading, spacing: 10) {
            Picker(tr("How you work"), selection: Binding(get: { remote }, set: { new in withAnimation(.snappy) { picked = new } })) {
                Text(tr("At our location")).tag(false)
                Text(tr("Remote")).tag(true)
            }
            .pickerStyle(.segmented)
            Text(hint).font(.footnote).foregroundStyle(theme.fgMuted)
        }
    }

    private func list(_ p: HouseLocations) -> some View {
        FormGroup(p.remote ? tr("Your cities") : tr("Your locations")) {
            RaisedRows(items: p.data, inset: 52) { place in
                Button { open = place } label: { row(place) }.buttonStyle(.plain)
            }
        }
    }

    private func row(_ place: HouseLocations.Place) -> some View {
        let detail: String = place.remote ? tr("\(place.radiusKm ?? 0) km around") : place.hours == nil ? tr("Your usual opening hours") : tr("Its own hours")
        return HStack(spacing: 14) {
            Image(systemName: "mappin.and.ellipse").foregroundStyle(theme.accent).frame(width: 22).accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 3) {
                Text(place.name)
                Text(detail).font(.footnote).foregroundStyle(theme.fgMuted)
            }
            .multilineTextAlignment(.leading)
            Spacer(minLength: 8)
            Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle).accessibilityHidden(true)
        }
        .padding(16)
        .contentShape(Rectangle())
    }

    @ViewBuilder
    private func add(_ p: HouseLocations) -> some View {
        let remote: Bool = isRemote(p)
        let stays: Bool = remote == p.remote
        FormGroup(remote ? tr("Add a city") : tr("Add a location"), hint: remote || (stays && p.data.count >= p.max) ? nil : tr("Street and number, then pick it from the list.")) {
            if stays, p.data.count >= p.max {
                Text(tr("You have the maximum of \(p.max) locations. Remove one to add another.")).font(.subheadline).foregroundStyle(theme.fgMuted)
            } else if stays, let plan {
                UpgradeCard(upgrade: plan, shape: .row)
            } else if remote {
                AreaFields(radius: p.radius, action: tr("Add a city"), busy: working) { pick in Task { await add(pick) } }
            } else {
                AddressFinder(search: search) { found in Task { await add(PlacePick(placeId: found.placeId)) } }.disabled(working)
            }
        }
    }

    private func add(_ pick: PlacePick) async {
        await run { try await HouseAPI.addLocation(pick, session) }
        if failure == nil { picked = nil }
        await allowance()
    }

    private func load() async {
        await run { try await HouseAPI.locations(session) }
        await allowance()
    }

    private func allowance() async {
        if let options = try? await HouseAPI.options(session) { plan = options.upgrade("locations") }
    }

    private func run(_ call: () async throws -> HouseLocations) async {
        working = true
        defer { working = false }
        do {
            places = try await call()
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// A city from our list and how far around it, for a brand without a place of its own.
private struct AreaFields: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let radius: [Int]
    let action: String
    var busy = false
    let pick: (PlacePick) -> Void
    @State private var words = ""
    @State private var found: [AccountData.City]?
    @State private var city: AccountData.City?
    @State private var km: Int
    /// What it is already: nothing to save until one of them is another.
    private let was: (city: Int, km: Int)?

    init(radius: [Int], start: HouseLocations.Place? = nil, action: String, busy: Bool = false, pick: @escaping (PlacePick) -> Void) {
        self.radius = radius
        self.action = action
        self.busy = busy
        self.pick = pick
        let first: Int = start?.radiusKm ?? radius.first ?? 25
        _km = State(initialValue: first)
        _city = State(initialValue: start.flatMap { place in place.cityId.map { AccountData.City(id: $0, name: place.city ?? place.name, country: nil) } })
        was = start?.cityId.map { ($0, first) }
    }

    private var isSame: Bool { was.map { $0.city == city?.id && $0.km == km } ?? false }

    var body: some View {
        VStack(alignment: .leading, spacing: 18) {
            if let city {
                HStack {
                    Text(city.label).displayFont(18, relativeTo: .headline).foregroundStyle(theme.fg)
                    Spacer(minLength: 8)
                    Button(tr("Change")) { self.city = nil }.buttonStyle(.secondaryCompact)
                }
                .padding(16)
                .background(theme.surface, in: TokenShape(theme.radius.lg))
            } else {
                finder
            }
            VStack(alignment: .leading, spacing: 10) {
                Text(tr("How far around it")).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                HStack(spacing: 8) {
                    ForEach(radius, id: \.self) { far in ChoicePill(tr("\(far) km"), on: km == far) { km = far } }
                }
            }
            Button { if let city { pick(PlacePick(cityId: city.id, radiusKm: km)) } } label: {
                if busy { ProgressView().tint(theme.actionFg) } else { Text(action) }
            }
            .buttonStyle(.primary)
            .disabled(city == nil || busy || isSame)
        }
    }

    private var finder: some View {
        VStack(alignment: .leading, spacing: 10) {
            FilledField(tr("City")) { TextField("", text: $words).autocorrectionDisabled().textContentType(.addressCity).accessibilityLabel(tr("City")) }
            if let found {
                if found.isEmpty {
                    Text(tr("No such city in our list. Try the nearest larger one.")).font(.subheadline).foregroundStyle(theme.fgMuted)
                } else {
                    RaisedRows(items: found, inset: 16) { one in
                        Button {
                            city = one
                            words = ""
                        } label: {
                            Text(one.label).foregroundStyle(theme.fg).frame(maxWidth: .infinity, minHeight: 48, alignment: .leading).padding(.horizontal, 16).contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                    }
                }
            }
        }
        .task(id: words) {
            let q: String = words.trimmingCharacters(in: .whitespaces)
            guard q.count >= 2 else { return found = nil }
            try? await Task.sleep(for: .milliseconds(300))
            guard !Task.isCancelled, let cities = try? await HouseAPI.searchCity(q, session), !Task.isCancelled else { return }
            found = cities
        }
    }
}

/// One location: when it is open (as the brand, or hours of its own), another address, and
/// taking it away, which moves what uses it to another one.
private struct PlaceSheet: View {
    private enum Doing { case change, remove }

    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let place: HouseLocations.Place
    let all: HouseLocations
    let changed: (HouseLocations) -> Void
    @State private var own: Bool
    @State private var week: [AboutData.Day]
    @State private var doing: Doing?
    @State private var search = AddressSearch()
    @State private var next: AddressResult?
    @State private var instead: Int?
    @State private var working = false
    @State private var failure: String?

    init(place: HouseLocations.Place, all: HouseLocations, changed: @escaping (HouseLocations) -> Void) {
        self.place = place
        self.all = all
        self.changed = changed
        _own = State(initialValue: place.hours != nil)
        _week = State(initialValue: WeekFields.full(place.hours ?? all.hours))
    }

    private var others: [HouseLocations.Place] { all.data.filter { $0.id != place.id } }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 22) {
                    switch doing {
                    case .change: part { change }
                    case .remove: part { remove }
                    case nil: part { overview }
                    }
                    if let failure { FormMessage(failure) }
                }
                .disabled(working)
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(place.name)
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    if doing == nil { Button(tr("Close")) { dismiss() } } else { Button(tr("Back")) { back() } }
                }
            }
        }
        .presentationDetents([.large])
    }

    private func back() {
        failure = nil
        if next != nil { next = nil } else { doing = nil }
    }

    @ViewBuilder
    private var overview: some View {
        if place.remote {
            AreaFields(radius: all.radius, start: place, action: tr("Save"), busy: working) { pick in Task { await run { try await HouseAPI.changeLocation(place.id, pick, session) } } }
        } else {
            if place.address != place.name { Text(place.address).font(.subheadline).foregroundStyle(theme.fgMuted) }
            Button(tr("Change the address")) { doing = .change }.buttonStyle(.secondary)
            part { hours }
        }
        if others.isEmpty {
            Text(tr("You need at least one location")).font(.footnote).foregroundStyle(theme.fgMuted).frame(maxWidth: .infinity)
        } else {
            Button {
                if place.inUse, !place.remote { doing = .remove } else { Task { await run { try await HouseAPI.removeLocation(place.id, session) } } }
            } label: { QuietLabel(place.remote ? tr("Remove this city") : tr("Remove this location")) }
                .buttonStyle(.plain)
                .frame(maxWidth: .infinity)
        }
    }

    private var hours: some View {
        let isSame: Bool = own == (place.hours != nil) && (!own || week == WeekFields.full(place.hours))
        return VStack(alignment: .leading, spacing: 16) {
            SectionTitle(tr("Opening hours"))
            Picker(tr("Opening hours"), selection: $own) {
                Text(tr("As usual")).tag(false)
                Text(tr("Its own hours")).tag(true)
            }
            .pickerStyle(.segmented)
            if own {
                WeekFields(week: $week)
            } else if all.hours == nil {
                Text(tr("You haven’t set your usual opening hours yet. They are under Your profile, About.")).font(.subheadline).foregroundStyle(theme.fgMuted)
            }
            Button(tr("Save")) { Task { await run { try await HouseAPI.saveHours(place.id, own ? week : nil, session) } } }
                .buttonStyle(.primary)
                .disabled(isSame || (own && !WeekFields.isReady(week)))
        }
    }

    @ViewBuilder
    private var change: some View {
        if let next {
            Text(next.label).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
            if place.inUse { asked }
            Button(tr("Use this address")) { Task { await run { try await HouseAPI.changeLocation(place.id, PlacePick(placeId: next.placeId), session) } } }.buttonStyle(.primary)
        } else {
            AddressFinder(search: search) { next = $0 }
        }
    }

    @ViewBuilder
    private var remove: some View {
        Text(tr("Invitations or bookings use this location. Where do they move?")).foregroundStyle(theme.fgMuted)
        RaisedRows(items: others, inset: 52) { other in
            Button { instead = other.id } label: {
                HStack(spacing: 14) {
                    Image(systemName: "mappin.and.ellipse").foregroundStyle(theme.accent).frame(width: 22).accessibilityHidden(true)
                    Text(other.name).foregroundStyle(theme.fg).multilineTextAlignment(.leading)
                    Spacer(minLength: 8)
                    if instead == other.id { Image(systemName: "checkmark").foregroundStyle(theme.accent) }
                }
                .padding(16)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityAddTraits(instead == other.id ? .isSelected : [])
        }
        asked
        Button(tr("Move and remove")) { Task { await run { try await HouseAPI.removeLocation(place.id, instead: instead, session) } } }
            .buttonStyle(.primary)
            .disabled(instead == nil)
    }

    private var asked: some View {
        Notice(tr("Your invitations move along. Creators who are booked are asked first, and keep the old address until they agree."), tone: .neutral)
    }

    private func run(_ call: () async throws -> HouseLocations) async {
        working = true
        failure = nil
        defer { working = false }
        do {
            changed(try await call())
            dismiss()
        } catch {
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
        .accessibilityLabel(tr("Map of your locations"))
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
