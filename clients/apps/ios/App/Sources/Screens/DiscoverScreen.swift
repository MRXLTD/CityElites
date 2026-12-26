import CoreLocation
import DesignSystem
import MapKit
import SwiftUI

/// Discover (the web's /discover): the map across the top, and the list
/// sliding up over it as it scrolls (the map fades out as it is covered).
/// Open invitations, eligible first, sorted near the member (device location,
/// else the saved city), newest or oldest; those of the brands one has saved,
/// with the brands above; a niche filter.
struct DiscoverScreen: View {
    enum Show: String, CaseIterable, Identifiable {
        case eligible, all, saved
        var id: String { rawValue }
        var label: String {
            switch self {
            case .eligible: return "For you"
            case .all: return "All"
            case .saved: return "Saved"
            }
        }
    }

    enum Sort: String, CaseIterable, Identifiable {
        case near, newest, oldest
        var id: String { rawValue }
        var label: String {
            switch self {
            case .near: return "Near you"
            case .newest: return "Latest"
            case .oldest: return "Earliest"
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

    @State private var show: Show = Show(rawValue: LaunchOptions.discoverShow) ?? .eligible
    @State private var sort: Sort = .near
    @State private var niche: String?
    /// Every niche of the club (the All tab's pills), from join/options.
    @State private var allNiches: [String]?
    /// Asks the map to move to the member (the locate button).
    @State private var locateTick = 0
    @State private var items: [Invitation]?
    /// The brands this creator keeps, the last one saved first (user decision 2026-12-26).
    @State private var savedBrands: [Profile.Person]?
    @State private var failure: String?
    @State private var origin: Origin?
    @State private var path: [AppRoute] = LaunchOptions.openInvitation.map { [.invitation($0)] }
        ?? LaunchOptions.openProfile.map { [.profile($0)] } ?? []
    @State private var locator = LocationFetcher()
    /// How far the list has scrolled up over the map (0 at rest).
    @State private var scrolled: CGFloat = 0
    @State private var restY: CGFloat?

    /// How far the list's rounded top reaches over the map (the web's -mt-6).
    private let overlap: CGFloat = 24
    /// The cards glide to their new places whenever the list changes (user decision 2026-12-24).
    private static let glide = Animation.snappy(duration: 0.4)
    /// The map's share of the screen below the clock.
    private static let mapShare: CGFloat = 0.42

    var body: some View {
        NavigationStack(path: $path) {
            GeometryReader { geo in
                let mapHeight = geo.size.height * Self.mapShare + geo.safeAreaInsets.top
                PageScrollView {
                    VStack(spacing: 0) {
                        Color.clear.frame(height: 0)
                            .onGeometryChange(for: CGFloat.self) { $0.frame(in: .scrollView).minY } action: { y in
                                if restY == nil { restY = y }
                                scrolled = max(0, (restY ?? y) - y)
                            }
                        mapBlock(height: mapHeight, topInset: geo.safeAreaInsets.top)
                        sheet
                            .frame(minHeight: geo.size.height + geo.safeAreaInsets.top, alignment: .top)
                            .background(theme.bg, in: UnevenRoundedRectangle(topLeadingRadius: theme.radius.xl, topTrailingRadius: theme.radius.xl, style: .continuous))
                            .padding(.top, -overlap)
                            .zIndex(1)
                    }
                }
                .ignoresSafeArea(.container, edges: .top)
                .scrollDismissesKeyboard(.interactively)
            }
            .background(theme.bg)
            .overlay(alignment: .top) {
                GeometryReader { geo in
                    // Behind the clock alone, from where the list has covered the map: the title
                    // scrolls away with the list (user decision 2026-12-25).
                    let under: CGFloat = scrolled + overlap - geo.size.height * Self.mapShare
                    let cover: CGFloat = min(max(under / 16, 0), 1)
                    HeaderGlass(depth: Double(cover)).frame(height: 0)
                }
                .allowsHitTesting(false)
            }
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: $showsCard, path: $path)
            .task(id: show) { await load() }
            .task(id: sort) {
                if sort == .near, origin == nil { await locate() }
            }
            .refreshable { await load() }
        }
    }

    private var title: some View {
        Text("Discover")
            .displayFont(34, relativeTo: .largeTitle)
            .foregroundStyle(theme.fg)
            .lineLimit(1)
    }

    // MARK: - Map

    /// The map stays where it is while the list slides up over it, and fades
    /// out over its own height as it is covered (the web's useMapFade).
    private func mapBlock(height: CGFloat, topInset: CGFloat) -> some View {
        let fade = min(1, scrolled / max(1, height - overlap))
        return DiscoverMap(items: shown.map(\.item), center: origin?.point, bottomInset: overlap + 12, locateTick: locateTick)
            .frame(height: height)
            .overlay(alignment: .topTrailing) {
                GlassIconButton("Use my location", systemImage: "location") {
                    withAnimation(Self.glide) { sort = .near }
                    locateTick &+= 1
                    Task { await locate() }
                }
                .padding(.trailing, 16)
                .padding(.top, topInset + 8)
            }
            .offset(y: scrolled)
            .opacity(1 - fade)
            .allowsHitTesting(fade < 1)
    }

    // MARK: - List

    private var sheet: some View {
        VStack(alignment: .leading, spacing: 16) {
            VStack(alignment: .leading, spacing: 6) {
                // Its line is kept while there is nothing to say yet, so the list never jumps.
                Text(locationLine ?? " ")
                    .controlLabel(size: 11)
                    .foregroundStyle(theme.accent)
                    .lineLimit(1)
                    .minimumScaleFactor(0.7)
                    .accessibilityHidden(locationLine == nil)
                title
                    .accessibilityAddTraits(.isHeader)
            }
            if let note = locationBanner {
                Label(note, systemImage: "location")
                    .font(.footnote)
                    .foregroundStyle(theme.fg)
                    .padding(14)
                    .frame(maxWidth: .infinity, alignment: .leading)
                    .background(theme.accent.opacity(0.12), in: TokenShape(theme.radius.lg))
            }

            filter("Sort by") {
                TabSlider("Sort by", selection: $sort.animation(Self.glide), options: Sort.allCases.map { (value: $0, label: $0.label) })
            }
            filter("Show") {
                TabSlider("Show", selection: $show.animation(Self.glide), options: Show.allCases.map { (value: $0, label: $0.label) })
            }

            if !niches.isEmpty {
                nichePills
            }
            if let failure {
                FormMessage(failure)
            }

            if show == .saved { saved }

            if let items {
                if shown.isEmpty, show != .saved {
                    EmptyList(
                        systemImage: "sparkles",
                        title: "Nothing here yet",
                        message: items.isEmpty ? "New invitations appear as brands publish them." : "Try another niche."
                    )
                }
                // Two columns (user decision 2026-12-18), as the web does on phones.
                LazyVGrid(columns: ProfileScreen.grid, alignment: .leading, spacing: 22) {
                    ForEach(shown) { entry in
                        NavigationLink(value: AppRoute.invitation(entry.item.code)) {
                            InvitationCard(invitation: entry.item, km: entry.km, compact: true)
                        }
                        .buttonStyle(.plain)
                    }
                }
                .padding(.top, 8)
            } else if failure == nil {
                ProgressView().frame(maxWidth: .infinity).padding(.top, 40)
            }
        }
        .padding(.horizontal, 20)
        .padding(.top, overlap)
        .padding(.bottom, 32)
    }

    /// The brands themselves, as large cards, above what they offer.
    @ViewBuilder
    private var saved: some View {
        if let brands = savedBrands {
            if brands.isEmpty {
                EmptyList(systemImage: "heart", title: "No brand saved yet", message: "Tap the heart on a brand’s profile to keep it here. Only you see this list.")
            } else {
                VStack(alignment: .leading, spacing: 14) {
                    SectionTitle("Saved brands")
                    TwoColumns(items: brands, spacing: 12) { brand in savedCard(brand) }
                    SectionTitle("Their open invitations").padding(.top, 12)
                    if items != nil, shown.isEmpty {
                        Text("None of them has an open invitation right now.").font(.subheadline).foregroundStyle(theme.fgMuted)
                    }
                }
                .padding(.top, 8)
            }
        }
    }

    private func savedCard(_ brand: Profile.Person) -> some View {
        NavigationLink(value: AppRoute.profile(brand.username)) { ClubCard(person: brand) }
            .buttonStyle(.plain)
            .overlay(alignment: .topTrailing) {
                SaveButton(username: brand.username, name: brand.name, saved: true, brand: true, onPhoto: true).padding(4)
            }
    }

    private func filter<Content: View>(_ label: String, @ViewBuilder content: () -> Content) -> some View {
        VStack(alignment: .leading, spacing: 6) {
            Text(label)
                .controlLabel(size: 11)
                .foregroundStyle(theme.fgMuted)
                .padding(.leading, 4)
                .accessibilityHidden(true)
            content()
        }
    }

    private var nichePills: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 8) {
                choice("All niches", on: niche == nil) { withAnimation(Self.glide) { niche = nil } }
                ForEach(niches, id: \.self) { name in
                    choice(name, on: niche == name) { withAnimation(Self.glide) { niche = niche == name ? nil : name } }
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

    /// Eligible: "All niches" and the member's own; All: every niche
    /// (user decision 2026-12-18).
    private var niches: [String] {
        let fromItems = Array(Set((items ?? []).flatMap(\.niches))).sorted()
        if show == .eligible { return session.me?.niches ?? fromItems }
        return allNiches ?? fromItems
    }

    struct Entry: Identifiable {
        let item: Invitation
        let km: Double?
        var id: Int { item.id }
    }

    private var shown: [Entry] {
        // Always with the distance: a card stays as tall in every order.
        let point = origin?.point
        let kept: Set<String> = Set((savedBrands ?? []).map(\.username))
        var list = (items ?? [])
            .filter { niche == nil || $0.niches.contains(niche!) }
            .filter { show != .saved || kept.contains($0.brand.username) }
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

    /// The line over the title: which invitations come first. One for every
    /// sort, so the list never jumps (user decisions 2026-12-19 and
    /// 2026-12-24); nil only while the phone is still being located.
    private var locationLine: String? {
        if sort == .newest { return "Showing the latest invitations" }
        if sort == .oldest { return "Showing the earliest invitations" }
        guard let origin else { return nil }
        switch origin {
        case .device: return "Showing invitations near you"
        case .city(let city, _, _): return "Showing invitations near \(city)"
        case .none: return "Showing the latest invitations"
        }
    }

    /// Said in a banner while the phone's location cannot be used, in every
    /// sort: a notice that came and went would move the list.
    private var locationBanner: String? {
        guard let origin else { return nil }
        switch origin {
        case .city(_, _, denied: true): return "Location access denied, so “Near you” uses your saved city."
        case .none: return "Location unavailable, so “Near you” shows the latest first."
        default: return nil
        }
    }

    // MARK: - Loading

    private func load() async {
        do {
            let loaded = try await InvitationsAPI.list(eligibleOnly: show == .eligible, query: "", session: session)
            let brands: [Profile.Person]? = show == .saved ? try await InvitationsAPI.savedBrands(session: session) : savedBrands
            withAnimation(items == nil ? nil : Self.glide) {
                items = loaded
                savedBrands = brands
            }
            failure = nil
            if let niche, !niches.contains(niche) { self.niche = nil }
            if allNiches == nil, let api = session.api {
                struct Options: Decodable, Sendable { struct Niche: Decodable, Sendable { let name: String }; let niches: [Niche] }
                allNiches = (try? await api.get("join/options", as: Options.self))?.niches.map(\.name)
            }
        } catch is CancellationError {
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    /// Device location; else the saved city (and say why); a preview uses its sample city.
    private func locate() async {
        let home = session.me?.home ?? (session.api == nil ? Sample.home : nil)
        let fallback = { (denied: Bool) -> Origin in
            guard let home else { return .none }
            return .city(home.city, CLLocation(latitude: home.lat, longitude: home.lng), denied: denied)
        }
        let found: Origin
        if session.api == nil {
            found = fallback(false)
        } else {
            do {
                found = .device(try await locator.current())
            } catch LocationFetcher.Failure.denied {
                found = fallback(true)
            } catch {
                found = fallback(false)
            }
        }
        withAnimation(Self.glide) { origin = found }
    }
}

/// One invitation in a list: photos, tag, title, brand, rewards (and distance).
struct InvitationCard: View {
    let invitation: Invitation
    var km: Double?
    /// Grid size (Discover, Home's row).
    var compact = false

    var body: some View {
        PhotoCard(
            title: invitation.title,
            subtitle: invitation.brand.name,
            detail: detail,
            tag: invitation.tag,
            seed: invitation.id,
            images: invitation.imageURLs,
            muted: invitation.isIneligible,
            compact: compact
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
    /// Room kept at the bottom for whatever covers the map's lower edge.
    var bottomInset: CGFloat = 16
    /// Bumped by the locate button: move to the member's location.
    var locateTick = 0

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
                                // Not eligible (All tab): a muted pin (user decision 2026-12-18).
                                Circle()
                                    .fill(pin.item.isIneligible ? theme.surfaceRaised : theme.action)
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
                    // The whole card opens the invitation, not only its photo.
                    .contentShape(TokenShape(theme.radius.lg))
                }
                .buttonStyle(.plain)
                .padding(.horizontal, 16)
                .padding(.bottom, bottomInset)
            }
        }
        .onAppear { frame() }
        // Which invitations, not their order: sorting leaves the map where it is.
        .onChange(of: Set(items.map(\.id))) { frame() }
        .onChange(of: center?.coordinate.latitude) { frame() }
        .onChange(of: locateTick) {
            // The member's location, close in; the system follows it once
            // known (and falls back to the saved city when it is not allowed).
            if let center {
                position = .region(MKCoordinateRegion(center: center.coordinate, span: MKCoordinateSpan(latitudeDelta: 0.03, longitudeDelta: 0.03)))
            }
            withAnimation { position = .userLocation(fallback: position) }
        }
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
