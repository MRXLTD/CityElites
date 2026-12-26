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
    @State private var meta: ClubPage.Meta?
    @State private var failure: String?
    /// The brand's plan doesn't include the Club, in the server's words.
    @State private var leftOut: String?
    @State private var filtering = false
    @State private var loadingMore = false

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 16) {
                if let failure { FormMessage(failure) }
                if let leftOut {
                    EmptyList(systemImage: "lock", title: "Not in your plan", message: leftOut)
                } else if let members {
                    if members.isEmpty {
                        nobody
                    } else if let meta {
                        Text(HouseText.count(meta.total, "member", "members")).font(.subheadline).foregroundStyle(theme.fgMuted)
                    }
                    // A grid of people, never a list (user decision 2026-12-23).
                    LazyVGrid(columns: ProfileScreen.grid, spacing: 12) {
                        ForEach(members) { m in
                            NavigationLink(value: AppRoute.profile(m.username)) { ClubCard(member: m) }
                                .buttonStyle(.plain)
                                .overlay(alignment: .topTrailing) {
                                    if let saved = m.saved { SaveButton(username: m.username, name: m.name, saved: saved) }
                                }
                                .onAppear { if m.id == members.last?.id { Task { await more() } } }
                        }
                    }
                    if loadingMore { ProgressView().frame(maxWidth: .infinity) }
                } else if failure == nil {
                    ProgressView().frame(maxWidth: .infinity).padding(.top, 40)
                }
            }
            .padding(.horizontal, 20)
            .padding(.bottom, 32)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle("The Club")
        .navigationBarTitleDisplayMode(.inline)
        .searchable(text: $filters.q, prompt: "Name or handle")
        .autocorrectionDisabled()
        .textInputAutocapitalization(.never)
        .toolbar {
            ToolbarItem(placement: .topBarTrailing) {
                Button { filtering = true } label: {
                    Image(systemName: filtered ? "line.3.horizontal.decrease.circle.fill" : "line.3.horizontal.decrease.circle")
                }
                .accessibilityLabel("Filters")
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
    }

    @ViewBuilder
    private var nobody: some View {
        switch filters.show {
        case .saved where !narrowed:
            EmptyList(systemImage: "bookmark", title: "Nobody saved yet", message: "Tap the bookmark on a creator to keep them here. Only your team sees this list.")
        case .coming where !narrowed:
            EmptyList(systemImage: "airplane", title: "Nobody is on the way", message: "Creators whose trip leads to a city of yours appear here.")
        default:
            EmptyList(systemImage: "person.2", title: "No members match", message: "Try a wider audience, another city or fewer filters.")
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
            meta = page.meta
            failure = nil
            leftOut = nil
        } catch {
            guard !Task.isCancelled, !(error is CancellationError) else { return }
            session.handle(error)
            let isLeftOut = (error as? APIError)?.code == "plan_limit"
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

/// One creator in the grid: photo, name, status, audience, city and main niche.
private struct ClubCard: View {
    @Environment(\.theme) private var theme
    let member: ClubPage.Member

    var body: some View {
        VStack(spacing: 10) {
            Avatar(name: member.name, imageURL: member.imageUrl.url, size: 88, elite: member.isElite)
            VStack(spacing: 3) {
                Text(member.name).displayFont(17, relativeTo: .headline).foregroundStyle(theme.fg)
                StatusTag(StandingText.statuses[member.standing.status] ?? "Member", isTop: member.isElite)
            }
            VStack(spacing: 3) {
                Text(StandingText.audience(member.audience)).font(.footnote).foregroundStyle(theme.fg)
                if let trip = member.trip {
                    Text(trip.line).font(.footnote).foregroundStyle(theme.accent)
                } else {
                    Text(member.city ?? "@\(member.username)").font(.footnote).foregroundStyle(theme.fgMuted)
                }
                if let niche = member.niches.first {
                    Text(member.niches.count > 1 ? "\(niche) · +\(member.niches.count - 1)" : niche)
                        .controlLabel(size: 9).foregroundStyle(theme.fgSubtle).padding(.top, 2)
                }
            }
        }
        .lineLimit(1)
        .minimumScaleFactor(0.75)
        .frame(maxWidth: .infinity)
        .padding(.horizontal, 10)
        .padding(.vertical, 16)
        // City Elite: an edge in the accent, and its light all around (user decision 2026-12-26).
        .background {
            TokenShape(theme.radius.lg)
                .fill(theme.surface)
                .shadow(color: member.isElite ? theme.action.opacity(0.4) : .clear, radius: 12)
        }
        .overlay {
            TokenShape(theme.radius.lg)
                .strokeBorder(member.isElite ? theme.accent : theme.border, lineWidth: member.isElite ? 1.5 : 1)
        }
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }
}

/// The bookmark on a creator: the brand's own list, seen by its team alone
/// (user decision 2026-12-25; the web's `SaveButton`).
struct SaveButton: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let username: String
    let name: String
    private let saved: Bool
    @State private var isOn: Bool
    @State private var working = false

    init(username: String, name: String, saved: Bool) {
        self.username = username
        self.name = name
        self.saved = saved
        _isOn = State(initialValue: saved)
    }

    var body: some View {
        Button { Task { await toggle() } } label: {
            Image(systemName: isOn ? "bookmark.fill" : "bookmark")
                .font(.system(size: 17, weight: .medium))
                .foregroundStyle(isOn ? theme.accent : theme.fgMuted)
                .frame(width: 44, height: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .disabled(working)
        // Changed elsewhere, on the profile for example.
        .onChange(of: saved) { isOn = saved }
        .sensoryFeedback(.selection, trigger: isOn)
        .accessibilityLabel(isOn ? "Remove \(name) from your saved creators" : "Save \(name)")
    }

    /// At once on the screen; back again when the server says no.
    private func toggle() async {
        let want = !isOn
        isOn = want
        working = true
        defer { working = false }
        do {
            isOn = try await HouseAPI.save(username, want, session)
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
                    FormGroup("Show") {
                        TabSlider("Show", selection: $filters.show, options: ClubFilters.Show.allCases.map { (value: $0, label: $0.label) })
                    }
                    FormGroup("Audience") {
                        TabSlider("Audience", selection: $filters.minAudience, options: [(0, "Any"), (10_000, "10K+"), (50_000, "50K+"), (100_000, "100K+")].map { (value: $0.0, label: $0.1) })
                    }
                    FormGroup("Order") {
                        TabSlider("Order", selection: $filters.sort, options: ClubFilters.Sort.allCases.map { (value: $0, label: $0.label) })
                    }
                    FilledField("City") { TextField("", text: $filters.city).autocorrectionDisabled().accessibilityLabel("City") }
                    if let options {
                        FormGroup("Platform") {
                            FlowLayout(spacing: 8) {
                                ChoicePill("All platforms", on: filters.platform == nil) { filters.platform = nil }
                                ForEach(options.platforms, id: \.self) { p in
                                    ChoicePill(Platform.name(p), on: filters.platform == p) { filters.platform = p }
                                }
                            }
                        }
                        FormGroup("Niche") {
                            FlowLayout(spacing: 8) {
                                ChoicePill("All niches", on: filters.niche == nil) { filters.niche = nil }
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
            .navigationTitle("Filters")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    Button("Clear") {
                        let q = filters.q
                        filters = ClubFilters()
                        filters.q = q
                    }
                }
                ToolbarItem(placement: .confirmationAction) { Button("Done") { dismiss() } }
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
                            EmptyList(systemImage: "envelope.open", title: "No live invitations", message: session.me?.brandWaiting == true
                                ? "We’re still looking at your brand. You can publish and invite once it’s approved."
                                : "Publish an invitation with an open date first.")
                        } else {
                            form(invitations)
                        }
                    } else if failure == nil {
                        ProgressView().frame(maxWidth: .infinity).padding(.top, 40)
                    }
                    if let failure { FormMessage(failure) }
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle("Invite \(name)")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel") { dismiss() } } }
            .task { await load() }
        }
        .presentationDetents([.large])
    }

    @ViewBuilder
    private func form(_ list: [HouseInvitation]) -> some View {
        FormGroup("Choose an invitation") {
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
                        .overlay { TokenShape(theme.radius.lg).strokeBorder(on ? theme.accent : theme.border, lineWidth: 1) }
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(i.title)
                    .accessibilityAddTraits(on ? .isSelected : [])
                }
            }
        }
        if let chosen {
            FormGroup("Date") {
                FlowLayout(spacing: 8) {
                    ForEach(Self.open(chosen)) { s in ChoicePill(s.label, on: slot == s.id) { slot = s.id } }
                }
            }
            if chosen.locations.count > 1 {
                FormGroup("Location") {
                    FlowLayout(spacing: 8) {
                        ForEach(chosen.locations) { l in ChoicePill(l.name, on: place == l.id) { place = l.id } }
                    }
                }
            }
            LongField("A note (optional)", text: $note, limit: 500)
            Button("Send invitation") { Task { await send(chosen) } }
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
            let list = try await HouseAPI.invitations("live", session).filter { $0.isLive && !Self.open($0).isEmpty }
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
