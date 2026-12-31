import DesignSystem
import SwiftUI

/// The Club (the web's /club): the creators a brand can meet. Search by name
/// or handle; the filter button holds audience, order, city, platform and niche.
struct ClubScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var filters = ClubFilters()
    @State private var options: HouseOptions?
    @State private var members: [ClubPage.Member]?
    @State private var elites: [ClubPage.Member] = []
    @State private var meta: ClubPage.Meta?
    @State private var failure: String?
    /// The brand's plan doesn't include the Club, in the server's words.
    @State private var leftOut: String?
    /// The plan that has it.
    @State private var upgrade: HouseOptions.Upgrade?
    @State private var filtering = false
    @State private var loadingMore = false

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 16) {
                if let failure { FormMessage(failure) }
                if leftOut != nil, let upgrade {
                    UpgradeCard(upgrade: upgrade, shape: .page)
                } else if let leftOut {
                    EmptyList(systemImage: "lock", title: tr("Not in your plan"), message: leftOut)
                } else if let members {
                    if members.isEmpty, elites.isEmpty { nobody }
                    if !elites.isEmpty { part { shelf } }
                    if !members.isEmpty { part { everybody(members) } }
                    if loadingMore { LoadingPortraits(2) }
                } else if failure == nil {
                    LoadingPortraits()
                }
            }
            .padding(.horizontal, 20)
            .padding(.bottom, 32)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle(tr("The Club"))
        .navigationBarTitleDisplayMode(.inline)
        .searchable(text: $filters.q, prompt: tr("Name or handle"))
        .autocorrectionDisabled()
        .textInputAutocapitalization(.never)
        .toolbar {
            ToolbarItem(placement: .topBarTrailing) {
                Button { filtering = true } label: {
                    Image(systemName: filtered ? "line.3.horizontal.decrease.circle.fill" : "line.3.horizontal.decrease.circle")
                }
                .accessibilityLabel(tr("Filters"))
            }
        }
        .sheet(isPresented: $filtering) { ClubFilterSheet(filters: $filters, options: options) }
        // Typing waits a moment; every other change loads at once with it.
        .task(id: filters) {
            if members != nil { try? await Task.sleep(for: .milliseconds(350)) }
            guard !Task.isCancelled else { return }
            await load()
        }
        .task { if options == nil { options = try? await HouseAPI.options(session) } }
        .afterPayment { options = try? await HouseAPI.options(session); await load() }
    }

    /// City Elites in a row of their own, larger, before everybody else (user decision 2026-12-26).
    private var shelf: some View {
        VStack(alignment: .leading, spacing: 12) {
            heading(tr("City Elites"), elites.count, spoken: HouseText.count(elites.count, tr("1 City Elite"), { tr("\($0) City Elites") }, none: tr("City Elites")), crown: true)
            ScrollView(.horizontal, showsIndicators: false) {
                HStack(spacing: 12) {
                    ForEach(elites) { m in card(m, wide: true).frame(width: 208) }
                }
                .scrollTargetLayout()
            }
            .scrollTargetBehavior(.viewAligned)
            .scrollClipDisabled()
        }
        .padding(.bottom, 10)
    }

    /// A grid of people, never a list (user decision 2026-12-23).
    private func everybody(_ members: [ClubPage.Member]) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            heading(tr("Members"), meta?.total ?? members.count, spoken: HouseText.count(meta?.total ?? members.count, tr("1 member"), { tr("\($0) members") }, none: tr("Members")))
            LazyVGrid(columns: ProfileScreen.grid, spacing: 12) {
                ForEach(members) { m in
                    card(m).onAppear { if m.id == members.last?.id { Task { await more() } } }
                }
            }
        }
    }

    private func card(_ m: ClubPage.Member, wide: Bool = false) -> some View {
        NavigationLink(value: AppRoute.profile(m.username)) { ClubCard(member: m, wide: wide) }
            .buttonStyle(.plain)
            .overlay(alignment: .topTrailing) {
                if let saved = m.saved { SaveButton(username: m.username, name: m.name, saved: saved, onPhoto: true).padding(4) }
            }
    }

    private func heading(_ title: String, _ count: Int, spoken: String, crown: Bool = false) -> some View {
        HStack(spacing: 8) {
            if crown { LogoMark(crown: theme.brand, bar: theme.brand).frame(height: 16) }
            Text(title).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
            Text(String(count)).font(.subheadline).foregroundStyle(theme.fgMuted)
        }
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(spoken)
        .accessibilityAddTraits(.isHeader)
    }

    @ViewBuilder
    private var nobody: some View {
        switch filters.show {
        case .saved where !narrowed:
            EmptyList(systemImage: "heart", title: tr("Nobody saved yet"), message: tr("Tap the heart on a creator to keep them here. Only your team sees this list."))
        default:
            EmptyList(systemImage: "person.2", title: tr("No members match"), message: tr("Try a wider audience, another city or fewer filters."))
        }
    }

    /// Something besides Show leaves people out.
    private var narrowed: Bool {
        var plain = ClubFilters()
        plain.show = filters.show
        plain.sort = filters.sort
        return filters != plain
    }

    private var filtered: Bool {
        var plain = ClubFilters()
        plain.q = filters.q
        return filters != plain
    }

    private func load() async {
        let wanted = filters
        do {
            let page = try await HouseAPI.club(wanted, page: 1, session)
            guard wanted == filters else { return }
            members = page.data
            elites = page.elites ?? []
            meta = page.meta
            failure = nil
            leftOut = nil
        } catch {
            guard !Task.isCancelled, !(error is CancellationError) else { return }
            session.handle(error)
            let isLeftOut = (error as? APIError)?.code == "plan_limit"
            if isLeftOut { upgrade = (try? await HouseAPI.options(session))?.upgrade("club") }
            leftOut = isLeftOut ? error.localizedDescription : nil
            failure = isLeftOut ? nil : error.localizedDescription
        }
    }

    private func more() async {
        guard let meta, meta.page < meta.lastPage, !loadingMore else { return }
        let wanted = filters
        loadingMore = true
        defer { loadingMore = false }
        guard let page = try? await HouseAPI.club(wanted, page: meta.page + 1, session), wanted == filters else { return }
        let known = Set((members ?? []).map(\.id))
        members = (members ?? []) + page.data.filter { !known.contains($0.id) }
        self.meta = page.meta
    }
}

/// One creator: a large photo with the status, name, city and audience on it
/// (user decision 2026-12-26; the web's `PortraitCard`). `wide`: in the City
/// Elites' own row.
struct ClubCard: View {
    @Environment(\.theme) private var theme
    private let name: String
    private let photoURL: URL?
    private let status: String
    private let elite: Bool
    private let city: String?
    private let audience: Int?
    private let wide: Bool
    private let rated: Bool

    init(member: ClubPage.Member, wide: Bool = false) {
        name = member.name
        photoURL = (wide ? member.photoUrl ?? member.imageUrl : member.imageUrl).url
        status = StandingText.statuses[member.standing.status] ?? tr("Member")
        elite = member.isElite
        city = member.city
        audience = member.audience
        rated = false
        self.wide = wide
    }

    /// On a profile: whom they have worked with; a brand has no audience.
    init(person: Profile.Person) {
        name = person.name
        photoURL = person.imageUrl.url
        status = person.status
        elite = person.elite
        city = person.city
        audience = person.audience
        rated = person.rating != nil
        wide = false
    }

    var body: some View {
        photo
            .overlay {
                LinearGradient(colors: [theme.scrim, .clear], startPoint: .bottom, endPoint: UnitPoint(x: 0.5, y: 0.4))
                    .allowsHitTesting(false)
            }
            .overlay(alignment: .topLeading) { StatusPill(status, elite: elite, rated: rated).padding(wide ? 16 : 10) }
            .overlay(alignment: .bottomLeading) { words.padding(wide ? 16 : 12) }
            .clipShape(TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
            .contentShape(TokenShape(theme.radius.lg))
            .accessibilityElement(children: .combine)
    }

    private var photo: some View {
        Color.clear
            .aspectRatio(1, contentMode: .fit)
            .overlay {
                if let url = photoURL {
                    RemotePhoto(url: url)
                } else {
                    Text(initials).displayFont(wide ? 72 : 48, relativeTo: .largeTitle).foregroundStyle(theme.fgSubtle).padding(.bottom, wide ? 30 : 16)
                        .accessibilityHidden(true)
                }
            }
            .background(theme.surfaceRaised)
    }

    private var words: some View {
        VStack(alignment: .leading, spacing: 3) {
            Text(name).displayFont(wide ? 21 : 18, relativeTo: .headline).foregroundStyle(theme.onPhoto)
            Text(place).font(wide ? .subheadline : .footnote).foregroundStyle(theme.onPhoto.opacity(0.8))
                .accessibilityLabel([city, audience.map { StandingText.audience($0) }].compactMap { $0 }.joined(separator: ", "))
        }
        .lineLimit(1)
        .minimumScaleFactor(0.75)
    }

    private var place: String { [city, audience.map(StandingText.short)].compactMap { $0 }.joined(separator: " · ") }

    private var initials: String {
        name.split(separator: " ").prefix(2).compactMap { $0.first.map(String.init) }.joined().uppercased()
    }
}

/// The heart (never a bookmark, user decision 2026-12-26; the web's `SaveButton`), red once
/// saved whatever the accent (2026-12-30).
/// On a creator: the brand's own list, seen by its team alone. On a `brand`:
/// the creator's own.
struct SaveButton: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let username: String
    let name: String
    private let saved: Bool
    private let brand: Bool
    /// On somebody's photo: in a circle of glass.
    private let onPhoto: Bool
    @State private var isOn: Bool
    @State private var working = false

    init(username: String, name: String, saved: Bool, brand: Bool = false, onPhoto: Bool = false) {
        self.username = username
        self.name = name
        self.saved = saved
        self.brand = brand
        self.onPhoto = onPhoto
        _isOn = State(initialValue: saved)
    }

    var body: some View {
        Button { Task { await toggle() } } label: {
            icon.frame(width: 44, height: 44).contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .disabled(working)
        // Changed elsewhere, on the profile for example.
        .onChange(of: saved) { isOn = saved }
        .sensoryFeedback(.selection, trigger: isOn)
        .accessibilityLabel(isOn ? (brand ? tr("Remove \(name) from your saved brands") : tr("Remove \(name) from your saved creators")) : tr("Save \(name)"))
    }

    @ViewBuilder
    private var icon: some View {
        let heart = Image(systemName: isOn ? "heart.fill" : "heart")
        if onPhoto {
            heart.font(.system(size: 15, weight: .medium)).foregroundStyle(isOn ? theme.badge : theme.fg)
                .frame(width: 36, height: 36).glassSurface(Circle()).darkOnPhoto(true)
        } else {
            heart.font(.system(size: 17, weight: .medium)).foregroundStyle(isOn ? theme.badge : theme.fgMuted)
        }
    }

    /// At once on the screen; back again when the server says no.
    private func toggle() async {
        let want = !isOn
        isOn = want
        working = true
        defer { working = false }
        do {
            isOn = try await HouseAPI.save(username, want, brand: brand, session)
            if brand { SavedBrands.shared.changed(username, saved: isOn) }
        } catch {
            session.handle(error)
            isOn = !want
        }
    }
}

private struct ClubFilterSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Binding var filters: ClubFilters
    let options: HouseOptions?

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 26) {
                    FormGroup(tr("Show")) {
                        TabSlider(tr("Show"), selection: $filters.show, options: ClubFilters.Show.allCases.map { (value: $0, label: $0.label) })
                    }
                    FormGroup(tr("Audience")) {
                        TabSlider(tr("Audience"), selection: $filters.minAudience, options: [(0, tr("Any")), (10_000, "10K+"), (50_000, "50K+"), (100_000, "100K+")].map { (value: $0.0, label: $0.1) })
                    }
                    FormGroup(tr("Order")) {
                        TabSlider(tr("Order"), selection: $filters.sort, options: ClubFilters.Sort.allCases.map { (value: $0, label: $0.label) })
                    }
                    FilledField(tr("City")) { TextField("", text: $filters.city).autocorrectionDisabled().accessibilityLabel(tr("City")) }
                    if let options {
                        FormGroup(tr("Platform")) {
                            FlowLayout(spacing: 8) {
                                ChoicePill(tr("All platforms"), on: filters.platform == nil) { filters.platform = nil }
                                ForEach(options.platforms, id: \.self) { p in
                                    ChoicePill(Platform.name(p), on: filters.platform == p) { filters.platform = p }
                                }
                            }
                        }
                        FormGroup(tr("Niche")) {
                            FlowLayout(spacing: 8) {
                                ChoicePill(tr("All niches"), on: filters.niche == nil) { filters.niche = nil }
                                ForEach(options.niches) { n in
                                    ChoicePill(n.name, on: filters.niche == n.id) { filters.niche = n.id }
                                }
                            }
                        }
                    }
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationTitle(tr("Filters"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    Button(tr("Clear")) {
                        let q = filters.q
                        filters = ClubFilters()
                        filters.q = q
                    }
                }
                ToolbarItem(placement: .confirmationAction) { Button(tr("Done")) { dismiss() } }
            }
        }
        .presentationDetents([.large])
    }
}

/// Invite this creator: one of your live invitations, a date, the location
/// when there are several, and a note.
struct InviteSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let username: String
    let name: String
    let sent: (String) -> Void

    @State private var invitations: [HouseInvitation]?
    @State private var chosen: HouseInvitation?
    @State private var slot: Int?
    @State private var place: Int?
    @State private var note = ""
    @State private var failure: String?
    @State private var working = false

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 26) {
                    if let invitations {
                        if invitations.isEmpty {
                            EmptyList(systemImage: "envelope.open", title: tr("No live invitations"), message: session.me?.brandWaiting == true
                                ? tr("We’re still looking at your brand. You can publish and invite once it’s approved.")
                                : tr("Publish an invitation with an open date first."))
                        } else {
                            form(invitations)
                        }
                    } else if failure == nil {
                        LoadingForm([2, 1])
                    }
                    if let failure { FormMessage(failure) }
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(tr("Invite \(name)"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Cancel")) { dismiss() } } }
            .task { await load() }
        }
        .presentationDetents([.large])
    }

    @ViewBuilder
    private func form(_ list: [HouseInvitation]) -> some View {
        FormGroup(tr("Choose an invitation"), hint: tr("You can invite \(name) to any of them, whatever the invitation asks for.")) {
            VStack(spacing: 10) {
                ForEach(list) { i in
                    let on = chosen?.id == i.id
                    Button { choose(i) } label: {
                        HStack(spacing: 14) {
                            Group { if let url = i.imageURLs.first { RemotePhoto(url: url, seed: i.id) } else { PhotoPlaceholder(seed: i.id) } }
                                .frame(width: 88, height: 50)
                                .clipShape(TokenShape(theme.radius.md))
                            Text(i.title).font(.headline).foregroundStyle(theme.fg).lineLimit(2).multilineTextAlignment(.leading)
                            Spacer(minLength: 8)
                            Image(systemName: on ? "checkmark.circle.fill" : "circle").foregroundStyle(on ? theme.accent : theme.fgSubtle)
                        }
                        .padding(12)
                        .background(theme.surface, in: TokenShape(theme.radius.lg))
                        .overlay { TokenShape(theme.radius.lg).strokeBorder(on ? theme.action : theme.border, lineWidth: 1) }
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(i.title)
                    .accessibilityAddTraits(on ? .isSelected : [])
                }
            }
        }
        if let chosen {
            FormGroup(tr("Date")) {
                FlowLayout(spacing: 8) {
                    ForEach(Self.open(chosen)) { s in ChoicePill(s.label, on: slot == s.id) { slot = s.id } }
                }
            }
            if chosen.locations.count > 1 {
                FormGroup(tr("Location")) {
                    FlowLayout(spacing: 8) {
                        ForEach(chosen.locations) { l in ChoicePill(l.name, on: place == l.id) { place = l.id } }
                    }
                }
            }
            LongField(tr("A note (optional)"), text: $note, limit: 500)
            Button(tr("Send invitation")) { Task { await send(chosen) } }
                .buttonStyle(.primary)
                .disabled(working || slot == nil || (chosen.locations.count > 1 && place == nil))
        }
    }

    /// Dates ahead with a place left: a brand cannot invite into a full one.
    private static func open(_ i: HouseInvitation) -> [HouseInvitation.Slot] { i.slots.filter { $0.isAhead && $0.held < $0.capacity } }

    private func choose(_ i: HouseInvitation) {
        chosen = i
        let dates = Self.open(i)
        slot = dates.count == 1 ? dates[0].id : nil
        place = nil
    }

    private func load() async {
        do {
            let list = try await HouseAPI.invitations("live", session).filter { $0.isLive != false && !Self.open($0).isEmpty }
            invitations = list
            if list.count == 1 { choose(list[0]) }
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func send(_ i: HouseInvitation) async {
        guard let slot else { return }
        working = true
        failure = nil
        defer { working = false }
        do {
            let code = try await HouseAPI.invite(username, to: i.code, slot: slot, note: note, location: place, session)
            dismiss()
            sent(code)
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
