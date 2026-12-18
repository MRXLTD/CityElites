import CoreLocation
import DesignSystem
import MapKit
import SwiftUI

/// Discover (the web's /discover): open invitations, eligible first, sorted
/// near the member (device location, else the saved city), newest or oldest;
/// search, niche filter, and a map of where they are.
struct DiscoverScreen: View {
    enum Show: String, CaseIterable, Identifiable {
        case eligible, all
        var id: String { rawValue }
        var label: String { self == .eligible ? "Eligible" : "All" }
    }

    enum Sort: String, CaseIterable, Identifiable {
        case near, newest, oldest
        var id: String { rawValue }
        var label: String {
            switch self {
            case .near: return "Near me"
            case .newest: return "Newest"
            case .oldest: return "Oldest"
            }
        }
    }

    /// Where "Near me" measures from, and what the banner says about it.
    enum Origin: Equatable {
        case device(CLLocation)
        case city(String, CLLocation, denied: Bool)
        case none

        var point: CLLocation? {
            switch self {
            case .device(let p), .city(_, let p, _): return p
            case .none: return nil
            }
        }
    }

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var showsCard: Bool

    @State private var show: Show = .eligible
    @State private var sort: Sort = .near
    @State private var niche: String?
    @State private var query = ""
    @State private var showsMap = LaunchOptions.discoverMap
    @State private var items: [Invitation]?
    @State private var failure: String?
    @State private var origin: Origin?
    @State private var path: [AppRoute] = LaunchOptions.openInvitation.map { [.invitation($0)] }
        ?? LaunchOptions.openProfile.map { [.profile($0)] } ?? []
    @State private var locator = LocationFetcher()

    var body: some View {
        NavigationStack(path: $path) {
            Group {
                if showsMap {
                    // Inside a (still) scroll view, the bar keeps the heading
                    // font, as it does over the list.
                    ScrollView {
                        DiscoverMap(items: shown.map(\.item), center: origin?.point)
                            .containerRelativeFrame([.horizontal, .vertical])
                    }
                    .scrollDisabled(true)
                } else {
                    list
                }
            }
            .background(theme.bg)
            .navigationTitle("Discover")
            .searchable(text: $query, prompt: "Brands, places, experiences")
            .toolbar {
                ToolbarItem(placement: .topBarTrailing) {
                    Menu {
                        Picker("Sort by", selection: $sort) {
                            ForEach(Sort.allCases) { Text($0.label).tag($0) }
                        }
                    } label: {
                        Image(systemName: "arrow.up.arrow.down")
                    }
                    .accessibilityLabel("Sort by")
                }
                ToolbarItem(placement: .topBarTrailing) {
                    Button {
                        showsMap.toggle()
                    } label: {
                        Image(systemName: showsMap ? "list.bullet" : "map")
                    }
                    .accessibilityLabel(showsMap ? "List" : "Map")
                }
            }
            .appRoutes(showsCard: $showsCard)
            .task(id: LoadKey(show: show, query: query)) {
                if !query.isEmpty { try? await Task.sleep(for: .milliseconds(350)) }
                guard !Task.isCancelled else { return }
                await load()
            }
            .task(id: sort) {
                if sort == .near, origin == nil { await locate() }
            }
            .refreshable { await load() }
        }
    }

    private struct LoadKey: Equatable {
        let show: Show
        let query: String
    }

    // MARK: - List

    private var list: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 20) {
                Picker("Show", selection: $show) {
                    ForEach(Show.allCases) { Text($0.label).tag($0) }
                }
                .pickerStyle(.segmented)

                if !niches.isEmpty {
                    nichePills
                }
                if let note = originNote {
                    Label(note, systemImage: "location")
                        .font(.footnote)
                        .foregroundStyle(theme.fgMuted)
                }
                if let failure {
                    FormMessage(failure)
                }

                if let items {
                    if shown.isEmpty {
                        EmptyList(
                            systemImage: "sparkles",
                            title: "Nothing here yet",
                            message: items.isEmpty ? "New invitations appear as brands publish them." : "Try another niche or search."
                        )
                    }
                    LazyVStack(spacing: 28) {
                        ForEach(shown) { entry in
                            NavigationLink(value: AppRoute.invitation(entry.item.code)) {
                                InvitationCard(invitation: entry.item, km: entry.km)
                            }
                            .buttonStyle(.plain)
                        }
                    }
                } else if failure == nil {
                    ProgressView().frame(maxWidth: .infinity).padding(.top, 40)
                }
            }
            .padding(.horizontal, 20)
            .padding(.bottom, 32)
        }
    }

    private var nichePills: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 8) {
                choice("All niches", on: niche == nil) { niche = nil }
                ForEach(niches, id: \.self) { name in
                    choice(name, on: niche == name) { niche = niche == name ? nil : name }
                }
            }
        }
        .scrollClipDisabled()
    }

    private func choice(_ text: String, on: Bool, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Text(text)
                .controlLabel(size: 11)
                .padding(.horizontal, 14)
                .frame(height: 36)
                .foregroundStyle(on ? theme.actionFg : theme.fg)
                .background(on ? theme.action : Color.clear, in: TokenShape(theme.radius.control))
                .overlay { if !on { TokenShape(theme.radius.control).strokeBorder(theme.borderStrong, lineWidth: 1) } }
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(on ? .isSelected : [])
    }

    // MARK: - Filtering and sorting

    private var niches: [String] {
        Array(Set((items ?? []).flatMap(\.niches))).sorted()
    }

    struct Entry: Identifiable {
        let item: Invitation
        let km: Double?
        var id: Int { item.id }
    }

    private var shown: [Entry] {
        let point = sort == .near ? origin?.point : nil
        var list = (items ?? [])
            .filter { niche == nil || $0.niches.contains(niche!) }
            .map { Entry(item: $0, km: $0.km(from: point)) }
        switch sort {
        case .near where point != nil:
            list.sort { ($0.km ?? .infinity) < ($1.km ?? .infinity) }
        case .oldest:
            list.sort { $0.item.createdAt < $1.item.createdAt }
        default:
            list.sort { $0.item.createdAt > $1.item.createdAt }
        }
        return list
    }

    private var originNote: String? {
        guard sort == .near, let origin else { return nil }
        switch origin {
        case .device: return "Showing invitations near you"
        case .city(let city, _, let denied):
            return denied ? "Location access denied. Showing results near your saved city instead." : "Showing invitations near \(city)"
        case .none: return "Location unavailable. Sorted by newest instead."
        }
    }

    // MARK: - Loading

    private func load() async {
        do {
            let loaded = try await InvitationsAPI.list(eligibleOnly: show == .eligible, query: query, session: session)
            items = loaded
            failure = nil
            if let niche, !loaded.contains(where: { $0.niches.contains(niche) }) { self.niche = nil }
        } catch is CancellationError {
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }

    /// Device location; else the saved city (and say why); a preview uses its sample city.
    private func locate() async {
        let home = session.me?.home ?? (session.api == nil ? Sample.home : nil)
        let fallback = { (denied: Bool) -> Origin in
            guard let home else { return .none }
            return .city(home.city, CLLocation(latitude: home.lat, longitude: home.lng), denied: denied)
        }
        guard session.api != nil else {
            origin = fallback(false)
            return
        }
        do {
            origin = .device(try await locator.current())
        } catch LocationFetcher.Failure.denied {
            origin = fallback(true)
        } catch {
            origin = fallback(false)
        }
    }
}

/// One invitation in a list: photos, tag, title, brand, rewards (and distance).
struct InvitationCard: View {
    let invitation: Invitation
    var km: Double?

    var body: some View {
        PhotoCard(
            title: invitation.title,
            subtitle: invitation.brand.name,
            detail: detail,
            tag: invitation.isIneligible ? "Ineligible" : (invitation.isNew ? "New" : nil),
            seed: invitation.id,
            images: invitation.imageURLs,
            muted: invitation.isIneligible
        )
    }

    private var detail: String {
        guard let km else { return invitation.rewardsLine }
        let distance = km < 10 ? String(format: "%.1f km", km) : "\(Int(km.rounded())) km"
        return "\(invitation.rewardsLine) · \(distance)"
    }
}

/// The map of invitations: greyscale streets (as on the web), pins in the
/// accent; a pin shows its invitation, which opens the page.
struct DiscoverMap: View {
    struct Pin: Identifiable {
        let id: String
        let coordinate: CLLocationCoordinate2D
        let item: Invitation
    }

    @Environment(\.theme) private var theme
    let items: [Invitation]
    let center: CLLocation?

    @State private var position: MapCameraPosition = .automatic
    @State private var selected: String?
    @State private var cameraTick = 0

    var body: some View {
        MapReader { proxy in
            Map(position: $position, interactionModes: [.pan, .zoom]) {
                UserAnnotation()
            }
            .mapStyle(.standard(emphasis: .muted, pointsOfInterest: .excludingAll))
            .saturation(0)
            .onMapCameraChange(frequency: .continuous) { cameraTick &+= 1 }
            // The pins sit over the greyscale map so they keep the accent.
            .overlay {
                ZStack {
                    let _ = cameraTick
                    ForEach(pins) { pin in
                        if let point = proxy.convert(pin.coordinate, to: .local) {
                            Button {
                                selected = pin.id
                            } label: {
                                Circle()
                                    .fill(theme.action)
                                    .frame(width: selected == pin.id ? 26 : 18, height: selected == pin.id ? 26 : 18)
                                    .overlay { Circle().strokeBorder(Color.black.opacity(0.6), lineWidth: 2) }
                                    .frame(width: 44, height: 44)
                                    .contentShape(Rectangle())
                            }
                            .buttonStyle(.plain)
                            .accessibilityLabel(pin.item.title)
                            .position(point)
                        }
                    }
                }
            }
        }
        .overlay(alignment: .bottom) {
            if let pin = pins.first(where: { $0.id == selected }) {
                NavigationLink(value: AppRoute.invitation(pin.item.code)) {
                    HStack(spacing: 12) {
                        PhotoCarousel(images: Array(pin.item.imageURLs.prefix(1)), seed: pin.item.id, muted: pin.item.isIneligible)
                            .frame(width: 96, height: 54)
                            .clipShape(TokenShape(theme.radius.md))
                        VStack(alignment: .leading, spacing: 2) {
                            Text(pin.item.title)
                                .displayFont(17, relativeTo: .headline)
                                .foregroundStyle(theme.fg)
                                .lineLimit(1)
                            Text(pin.item.brand.name)
                                .font(.subheadline)
                                .foregroundStyle(theme.fgMuted)
                                .lineLimit(1)
                        }
                        Spacer(minLength: 0)
                        Image(systemName: "chevron.right").foregroundStyle(theme.fgSubtle)
                    }
                    .padding(12)
                    .glassSurface(TokenShape(theme.radius.lg))
                }
                .buttonStyle(.plain)
                .padding(.horizontal, 16)
                .padding(.bottom, 96)
            }
        }
        .onAppear { frame() }
        .onChange(of: items.map(\.id)) { frame() }
    }

    private var pins: [Pin] {
        items.flatMap { item in
            item.locations.map { Pin(id: "\(item.id)-\($0.id)", coordinate: $0.coordinate, item: item) }
        }
    }

    /// Fit every pin (and the member, when known) on screen.
    private func frame() {
        var coordinates = pins.map(\.coordinate)
        if let center { coordinates.append(center.coordinate) }
        guard !coordinates.isEmpty else { return }
        let lats = coordinates.map(\.latitude), lngs = coordinates.map(\.longitude)
        let span = MKCoordinateSpan(
            latitudeDelta: max(0.02, (lats.max()! - lats.min()!) * 1.4),
            longitudeDelta: max(0.02, (lngs.max()! - lngs.min()!) * 1.4)
        )
        let middle = CLLocationCoordinate2D(latitude: (lats.max()! + lats.min()!) / 2, longitude: (lngs.max()! + lngs.min()!) / 2)
        position = .region(MKCoordinateRegion(center: middle, span: span))
    }
}
