import CoreLocation
import DesignSystem
import MapKit
import SwiftUI

/// Discover (the web's /discover): the map across the top, and the list
/// sliding up over it as it scrolls (the map fades out as it is covered).
/// Open invitations, eligible first, sorted near the member (device location,
/// else the saved city), latest or earliest; those of the brands one has saved,
/// with the brands above. Two rows of pills choose: the order and what to show,
/// then the niches (user decision 2026-12-30).
struct DiscoverScreen: View {
    enum Show: String, CaseIterable, Identifiable {
        case eligible, all, saved, remote
        var id: String { rawValue }
        var label: String {
            switch self {
            case .eligible: return tr("For you")
            case .all: return tr("All")
            case .saved: return tr("Saved")
            case .remote: return tr("Remote")
            }
        }
    }

    enum Sort: String, CaseIterable, Identifiable {
        /// By when they were published.
        case near, newest, oldest
        var id: String { rawValue }
        var label: String {
            switch self {
            case .near: return tr("Near you")
            case .newest: return tr("Latest")
            case .oldest: return tr("Earliest")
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
    /// Picked here: two tall cards in a row, or one large one (user decision 2026-12-30). Nil: as the account has it.
    @State private var pickedGrid: Bool? = LaunchOptions.showsGrid ? true : nil
    /// Empty: all of them.
    @State private var niche = ""
    /// Every niche of the club (the All tab's pills), from join/options.
    @State private var allNiches: [String]?
    /// Where the map moves to after the location button (its own place, one per tap).
    @State private var focus: DiscoverMap.Focus?
    @State private var isLocating = false
    @State private var items: [Invitation]?
    @State private var failure: String?
    @State private var origin: Origin?
    @State private var path: [AppRoute] = LaunchOptions.openInvitation.map { [.invitation($0)] }
        ?? LaunchOptions.openProfile.map { [.profile($0)] } ?? []
    @State private var locator = LocationFetcher()
    /// How far the list has scrolled up over the map (0 at rest).
    @State private var scrolled: CGFloat = 0
    @State private var restY: CGFloat?
    /// The map nearly fills the screen: the list was drawn down (user decision 2026-12-30).
    @State private var mapOpen = false
    @State private var canTurn = true

    /// How far the list's rounded top reaches over the map (the web's -mt-6).
    private let overlap: CGFloat = 24
    /// The cards glide to their new places whenever the list changes (user decision 2026-12-24).
    private static let glide = Animation.snappy(duration: 0.4)
    /// The map's share of the screen below the clock.
    private static let mapShare: CGFloat = 0.42

    var body: some View {
        NavigationStack(path: $path) {
            GeometryReader { geo in
                // Open, a little of the list stays in sight: it can be drawn up again.
                let mapHeight: CGFloat = mapOpen ? geo.size.height + geo.safeAreaInsets.top - 110 : geo.size.height * Self.mapShare + geo.safeAreaInsets.top
                PageScrollView {
                    VStack(spacing: 0) {
                        Color.clear.frame(height: 0)
                            .onGeometryChange(for: CGFloat.self) { $0.frame(in: .scrollView).minY } action: { y in
                                if restY == nil { restY = y }
                                scrolled = max(0, (restY ?? y) - y)
                                drawMap(by: y - (restY ?? y))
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
        }
    }

    /// Drawn down from its rest the list opens the map, drawn up from the open map it closes it; one turn per touch.
    private func drawMap(by pulled: CGFloat) {
        if abs(pulled) < 4 { canTurn = true }
        guard canTurn, mapOpen ? pulled < -30 : pulled > 70 else { return }
        canTurn = false
        turnMap()
    }

    private func turnMap() {
        withAnimation(.spring(duration: 0.45, bounce: 0.1)) { mapOpen.toggle() }
        UIImpactFeedbackGenerator(style: .light).impactOccurred()
        Task { await load() }
    }

    private var title: some View {
        Text(tr("Discover"))
            .displayFont(34, relativeTo: .largeTitle)
            .foregroundStyle(theme.fg)
            .lineLimit(1)
    }

    // MARK: - Map

    /// The map stays where it is while the list slides up over it, and fades
    /// out over its own height as it is covered (the web's useMapFade).
    private func mapBlock(height: CGFloat, topInset: CGFloat) -> some View {
        let fade = min(1, scrolled / max(1, height - overlap))
        return DiscoverMap(items: shown.map(\.item), center: origin?.point, bottomInset: overlap + 12, focus: focus)
            .frame(height: height)
            .overlay(alignment: .topTrailing) {
                GlassIconButton(tr("Use my location"), systemImage: isLocating ? "location.fill" : "location") {
                    withAnimation(Self.glide) { sort = .near }
                    Task { await showWhereIAm() }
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
            Button { turnMap() } label: {
                Capsule().fill(theme.borderStrong).frame(width: 36, height: 5).frame(width: 88, height: 28).contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .frame(maxWidth: .infinity)
            .accessibilityLabel(mapOpen ? tr("Close the map") : tr("Open the map"))
            .padding(.top, -overlap + 2)
            .padding(.bottom, -18)
            VStack(alignment: .leading, spacing: 6) {
                // Its line is kept while there is nothing to say yet, so the list never jumps.
                Text(locationLine ?? " ")
                    .controlLabel(size: 11)
                    .foregroundStyle(theme.accent)
                    .lineLimit(1)
                    .minimumScaleFactor(0.7)
                    .accessibilityHidden(locationLine == nil)
                HStack(spacing: 12) {
                    title.accessibilityAddTraits(.isHeader)
                    Spacer(minLength: 0)
                    ViewSwitch(tr("Show invitations as"), selection: view, options: Self.views)
                }
            }
            if let note = locationBanner {
                Label(note, systemImage: "location")
                    .font(.footnote)
                    .foregroundStyle(theme.noticeInk)
                    .padding(14)
                    .frame(maxWidth: .infinity, alignment: .leading)
                    .background(theme.noticeSoft, in: TokenShape(theme.radius.lg))
            }

            // The pills keep room around them for the finger, so the rows need little.
            VStack(alignment: .leading, spacing: 0) {
                FilterChips(tr("Show"), selection: $show.animation(Self.glide), options: choices.map { (value: $0, label: $0.label) }) {
                    ChipMenu(tr("Sort by"), selection: $sort.animation(Self.glide), options: Sort.allCases.map { (value: $0, label: $0.label) })
                }
                if !niches.isEmpty {
                    FoldChips(label: tr("Content niche"), selection: $niche.animation(Self.glide), options: [(value: "", label: tr("All niches"))] + niches.map { (value: $0, label: $0) })
                        .padding(.horizontal, 20)
                }
            }
            .padding(.horizontal, -20)
            if let failure {
                FormMessage(failure)
            }

            if show == .saved { saved }

            if let items {
                if shown.isEmpty, show != .saved {
                    EmptyList(
                        systemImage: "sparkles",
                        title: tr("Nothing here yet"),
                        message: items.isEmpty ? tr("New invitations appear as brands publish them.") : tr("Try another niche.")
                    )
                }
                // The same cards in both views, so they glide to their new places.
                LazyVGrid(columns: columns, spacing: 12) {
                    ForEach(shown) { entry in InvitationLink(invitation: entry.item, km: entry.km, shape: isGrid ? .small : .large) }
                }
            } else if failure == nil {
                LoadingCards(isGrid ? 6 : 3, small: isGrid)
            }
        }
        .padding(.horizontal, 20)
        .padding(.top, overlap)
        .padding(.bottom, 32)
    }

    private static var views: [ViewSwitch<Bool>.Option] { [
        .init(false, tr("List"), systemImage: "rectangle.grid.1x2"),
        .init(true, tr("Grid"), systemImage: "square.grid.2x2"),
    ] }

    private var isGrid: Bool { pickedGrid ?? (session.me?.discoverView == "grid") }

    private var columns: [GridItem] {
        Array(repeating: GridItem(.flexible(), spacing: 12, alignment: .top), count: isGrid ? 2 : 1)
    }

    /// Seen at once, then kept with the account.
    private var view: Binding<Bool> {
        Binding(get: { isGrid }, set: { grid in
            withAnimation(Self.glide) { pickedGrid = grid }
            Task { await session.saveDiscoverView(grid ? "grid" : "list") }
        })
    }

    /// The brands themselves, as large cards, above what they offer.
    @ViewBuilder
    private var saved: some View {
        if let brands = SavedBrands.shared.list {
            if brands.isEmpty {
                EmptyList(systemImage: "heart", title: tr("No brand saved yet"), message: tr("Tap the heart on a brand’s profile to keep it here. Only you see this list."))
            } else {
                VStack(alignment: .leading, spacing: 14) {
                    SectionTitle(tr("Saved brands"))
                    TwoColumns(items: brands, spacing: 12) { brand in savedCard(brand) }
                    SectionTitle(tr("Their open invitations")).padding(.top, 12)
                    if items != nil, shown.isEmpty {
                        Text(tr("None of them has an open invitation right now.")).font(.subheadline).foregroundStyle(theme.fgMuted)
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

    // MARK: - Filtering and sorting

    /// For you: "All niches" and the member's own; All: every niche, their own first
    /// (user decisions 2026-12-18 and 30).
    private var niches: [String] {
        let fromItems = Array(Set((items ?? []).flatMap(\.niches))).sorted()
        if show == .eligible { return session.me?.niches ?? fromItems }
        let own = session.me?.niches ?? []
        return own + (allNiches ?? fromItems).filter { !own.contains($0) }
    }

    struct Entry: Identifiable {
        let item: Invitation
        let km: Double?
        var id: Int { item.id }
    }

    /// Remote only where there is any (user decision 2026-12-30).
    private var choices: [Show] {
        let any: Bool = show == .remote || (items ?? []).contains { $0.remote == true }
        return any ? Show.allCases : [.eligible, .all, .saved]
    }

    private var shown: [Entry] {
        // Always with the distance: a card stays as tall in every order.
        let point = origin?.point
        let kept = SavedBrands.shared
        var list = (items ?? [])
            .filter { niche.isEmpty || $0.niches.contains(niche) }
            .filter { show != .saved || kept.has($0.brand.username) }
            .filter { show != .remote || $0.remote == true }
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
        if sort == .newest { return tr("Showing the latest invitations") }
        if sort == .oldest { return tr("Showing the earliest invitations") }
        guard let origin else { return nil }
        switch origin {
        case .device: return tr("Showing invitations near you")
        case .city(let city, _, _): return tr("Showing invitations near \(city)")
        case .none: return tr("Showing the latest invitations")
        }
    }

    /// Said in a banner while the phone's location cannot be used, in every
    /// sort: a notice that came and went would move the list.
    private var locationBanner: String? {
        guard let origin else { return nil }
        switch origin {
        case .city(_, _, denied: true): return tr("Location access denied, so “Near you” uses your saved city.")
        case .none: return tr("Location unavailable, so “Near you” shows the latest first.")
        default: return nil
        }
    }

    // MARK: - Loading

    private func load() async {
        do {
            let loaded = try await InvitationsAPI.list(eligibleOnly: show == .eligible, query: "", session: session)
            await SavedBrands.shared.load(session)
            withAnimation(items == nil ? nil : Self.glide) { items = loaded }
            failure = nil
            if !niche.isEmpty, !niches.contains(niche) { niche = "" }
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

    /// The location button: first where that is, then the map goes there, once and
    /// close in. (Until 0.19.0 it moved at once to where the member had been, and
    /// back out again when the answer came.)
    private func showWhereIAm() async {
        guard !isLocating else { return }
        isLocating = true
        await locate()
        isLocating = false
        guard let point = origin?.point else { return }
        var close = false
        if case .device? = origin { close = true }
        focus = .init(tap: (focus?.tap ?? 0) + 1, point: point.coordinate, span: close ? 0.03 : 0.15)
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
    /// Set by the location button: the map goes there.
    var focus: Focus?

    struct Focus: Equatable {
        let tap: Int
        let point: CLLocationCoordinate2D
        /// How much of the map shows, in degrees.
        let span: Double

        static func == (a: Focus, b: Focus) -> Bool { a.tap == b.tap }
    }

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
                        if let point = proxy.convert(pin.coordinate, to: .local) { dot(pin).position(point) }
                    }
                }
            }
        }
        .overlay(alignment: .bottom) {
            if let pin = pins.first(where: { $0.id == selected }) { about(pin.item) }
        }
        .onAppear { frame() }
        // Which invitations, not their order: sorting leaves the map where it is.
        .onChange(of: Set(items.map(\.id))) { frame() }
        // Once, when it is first known where the member is; never after the button has moved the map.
        .onChange(of: center == nil) { if focus == nil { frame() } }
        .onChange(of: focus) {
            guard let focus else { return }
            let span = MKCoordinateSpan(latitudeDelta: focus.span, longitudeDelta: focus.span)
            withAnimation(.smooth(duration: 0.6)) { position = .region(MKCoordinateRegion(center: focus.point, span: span)) }
        }
    }

    private func dot(_ pin: Pin) -> some View {
        let size: CGFloat = selected == pin.id ? 26 : 18
        return Button {
            selected = pin.id
        } label: {
            // Not eligible (All tab): a muted pin (user decision 2026-12-18).
            Circle()
                .fill(pin.item.isIneligible ? theme.surfaceRaised : theme.action)
                .frame(width: size, height: size)
                .overlay { Circle().strokeBorder(Color.black.opacity(0.6), lineWidth: 2) }
                .frame(width: 44, height: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(pin.item.title)
    }

    /// The invitation behind the pin that was tapped.
    private func about(_ item: Invitation) -> some View {
        NavigationLink(value: AppRoute.invitation(item.code)) {
            HStack(spacing: 12) {
                ZStack {
                    if let cover = item.imageURLs.first { RemotePhoto(url: cover, seed: item.id) } else { PhotoPlaceholder(seed: item.id) }
                }
                    .saturation(item.isIneligible ? 0 : 1)
                    .frame(width: 96, height: 54)
                    .clipShape(TokenShape(theme.radius.md))
                VStack(alignment: .leading, spacing: 2) {
                    Text(item.title).displayFont(17, relativeTo: .headline).foregroundStyle(theme.fg).lineLimit(1)
                    Text(item.brand.name).font(.subheadline).foregroundStyle(theme.fgMuted).lineLimit(1)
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

    private var pins: [Pin] {
        items.filter { $0.remote != true }.flatMap { item in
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
