import DesignSystem
import SwiftUI

/// The brand's invitations (the web's /invitations): live, ended or all, in
/// two columns, swiped like Bookings; the plus publishes a new one.
struct InvitationsScreen: View {
    enum Scope: String, CaseIterable { case live, ended, all }

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var scope = Scope.live
    /// Each list as last loaded, so a swipe lands on cards, not on a spinner.
    @State private var lists: [Scope: [HouseInvitation]] = [:]
    @State private var failure: String?
    @State private var path: [AppRoute] = []
    @State private var building = false

    var body: some View {
        NavigationStack(path: $path) {
            TabPages(
                "Invitations",
                title: "\(scope.rawValue.capitalized) invitations",
                selection: $scope,
                options: Scope.allCases.map { (value: $0, label: $0.rawValue.capitalized) }
            ) {
                HStack(spacing: 10) {
                    GlassIconButton("New invitation", systemImage: "plus", accent: true) { building = true }
                    GlassIconButton("Scan a card", systemImage: "qrcode.viewfinder") { path.append(.scan) }
                }
            } page: { page in
                part { list(page) }
            }
            .background(theme.bg)
            .toolbar(.hidden, for: .navigationBar)
            .appRoutes(showsCard: .constant(false), path: $path)
            .onAppear { Task { await load() } }
            .onChange(of: scope) {
                failure = nil
                Task { await load() }
            }
            .fullScreenCover(isPresented: $building) {
                BuilderScreen { published in
                    building = false
                    scope = .live
                    path = [.houseInvitation(published.code)]
                }
            }
        }
    }

    private func list(_ page: Scope) -> some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 18) {
                if page == scope, let failure { FormMessage(failure) }
                if let items = lists[page] {
                    if items.isEmpty {
                        EmptyList(systemImage: "envelope.open", title: page == .all ? "No invitations yet" : "No \(page.rawValue) invitations",
                                  message: "Publish an invitation so creators can request a spot.",
                                  action: ("New invitation", { building = true }))
                    }
                    // Small cards, two in a row (user decision 2026-12-30).
                    LazyVGrid(columns: ProfileScreen.grid, alignment: .leading, spacing: 12) {
                        ForEach(items) { item in
                            NavigationLink(value: AppRoute.houseInvitation(item.code)) {
                                PhotoCard(.small, eyebrow: item.dates ?? "No open dates", title: item.title,
                                          facts: [.init(item.counts.upcoming == 0 ? "None booked" : "\(item.counts.upcoming) booked", systemImage: "person.2")],
                                          tag: tag(item), seed: item.id, images: item.imageURLs, muted: !item.isLive)
                            }
                            .buttonStyle(.plain)
                        }
                    }
                } else if page != scope || failure == nil {
                    ProgressView().frame(maxWidth: .infinity).padding(.top, 40)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            .padding(.horizontal, 20)
            .padding(.top, 10)
            .padding(.bottom, 32)
        }
        .refreshable { await load() }
    }

    private func tag(_ i: HouseInvitation) -> PhotoTag? {
        if !i.isLive { return PhotoTag("Paused", tone: .warning) }
        return i.counts.requests > 0 ? PhotoTag(HouseText.count(i.counts.requests, "request", "requests"), tone: .accent) : nil
    }

    private func load() async {
        let wanted = scope
        do {
            lists[wanted] = try await HouseAPI.invitations(wanted.rawValue, session)
            if wanted == scope { failure = nil }
        } catch is CancellationError {
            return
        } catch {
            session.handle(error)
            if wanted == scope { failure = error.localizedDescription }
            return
        }
        // The other lists quietly, once, so they are there when swiped to.
        for other in Scope.allCases where lists[other] == nil {
            guard let loaded = try? await HouseAPI.invitations(other.rawValue, session) else { continue }
            if lists[other] == nil { lists[other] = loaded }
        }
    }
}

/// One of the brand's invitations: as creators see it, with its switch, the
/// people waiting, the dates and the photos.
struct HouseInvitationScreen: View {
    @Environment(\.theme) private var theme
    @Environment(\.openRoute) private var openRoute
    @Environment(Session.self) private var session
    let code: String

    @State private var invitation: HouseInvitation?
    @State private var failure: String?
    @State private var working = false
    @State private var editing = false
    @State private var slot: HouseInvitation.Slot?
    @State private var addsDate = false
    /// Repeat invitation: the builder with everything but the dates filled in (user decision 2026-12-25).
    @State private var repeating = false
    @State private var suggested: [SuggestedCreator] = []
    @State private var options: HouseOptions?
    /// Offering places for tonight, and what came of it.
    @State private var offersTonight = false
    @State private var told: String?

    var body: some View {
        PageScrollView {
            if let invitation {
                content(invitation)
            } else if let failure {
                FormMessage(failure).padding(20)
            } else {
                ProgressView().padding(.top, 60)
            }
        }
        .topGlass()
        .background(theme.bg)
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            if invitation != nil {
                ToolbarItem(placement: .topBarTrailing) { Button("Edit") { editing = true } }
            }
        }
        .task { await load() }
        .refreshable { await load() }
        .sheet(isPresented: $editing) {
            if let invitation { EditInvitationSheet(invitation: invitation) { self.invitation = $0 } }
        }
        .sheet(item: $slot) { slot in
            SlotSheet(code: code, slot: slot, party: (invitation?.guestsAllowed ?? 0) + 1) { Task { await load() } }
        }
        .sheet(isPresented: $addsDate) {
            SlotSheet(code: code, slot: nil, party: (invitation?.guestsAllowed ?? 0) + 1) { Task { await load() } }
        }
        .sheet(isPresented: $offersTonight) {
            if let invitation {
                TonightSheet(invitation: invitation) { answer in
                    self.invitation = answer.invitation
                    told = answer.words
                }
            }
        }
        .fullScreenCover(isPresented: $repeating) {
            BuilderScreen(repeating: invitation) { published in
                repeating = false
                openRoute(.houseInvitation(published.code))
            }
        }
    }

    private func content(_ i: HouseInvitation) -> some View {
        VStack(alignment: .leading, spacing: 24) {
            PhotoCarousel(images: i.imageURLs, seed: i.id)
                .aspectRatio(16 / 9, contentMode: .fit)
                .clipShape(TokenShape(theme.radius.lg))
            VStack(alignment: .leading, spacing: 8) {
                Text(i.rewards.map { InvitationText.reward($0.type) }.joined(separator: " + "))
                    .controlLabel(size: 11).foregroundStyle(theme.accent)
                Text(i.title).displayFont(28).foregroundStyle(theme.fg)
            }
            if let failure { FormMessage(failure) }

            VStack(spacing: 0) {
                Toggle(isOn: Binding(get: { i.isLive }, set: { live in Task { await set(live) } })) {
                    Text(i.isLive ? "Open" : "Paused").foregroundStyle(theme.fg)
                }
                .tint(theme.switchOn)
                .disabled(working)
                .padding(16)
                Divider().overlay(theme.border)
                FactRow("Requests", i.counts.requests == 0 ? "None" : HouseText.figure(i.counts.requests))
                Divider().overlay(theme.border)
                FactRow("Booked", i.counts.upcoming == 0 ? "None" : HouseText.figure(i.counts.upcoming))
                if let type = InvitationText.type(i.collaborationType) {
                    Divider().overlay(theme.border)
                    FactRow("Type", type)
                }
                if let reach = i.minFollowers {
                    Divider().overlay(theme.border)
                    FactRow("Minimum reach", StandingText.short(reach) + "+")
                }
                if let status = i.minStatusLabel {
                    Divider().overlay(theme.border)
                    FactRow("Open to", status)
                }
                Divider().overlay(theme.border)
                FactRow("Guests allowed", HouseText.guests(i.guestsAllowed))
                part { contentFacts(i) }
            }
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }

            if i.isLive, options?.hasTonight == true { part { tonight } }
            part { dates(i) }
            if !suggested.isEmpty { part { suggestions } }

            if let description = i.description, !description.isEmpty {
                Text(description).foregroundStyle(theme.fgMuted)
            }
            if !i.rewards.isEmpty {
                RewardsSection(rewards: i.rewards, brand: session.me?.displayName ?? "you", title: "What the creator receives")
            }
            if let extra = i.extra { ExtraCard(extra: extra) }
            if let brief = i.brief, !brief.isEmpty {
                VStack(alignment: .leading, spacing: 8) {
                    Text("What you need from the creator").controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                    Text(brief).foregroundStyle(theme.fg)
                }
            }
            FormGroup("Photos") {
                GalleryEditor(photos: i.images) { photos in Task { await arrange(photos) } }.disabled(working)
            }
            Button("Repeat invitation") { repeating = true }.buttonStyle(.secondary)
        }
        .padding(20)
        .padding(.bottom, 24)
    }

    @ViewBuilder
    private func contentFacts(_ i: HouseInvitation) -> some View {
        if i.collaborationType != "attendance" {
            Divider().overlay(theme.border)
            FactRow("Content due", "\(i.deliverDays ?? 14) days after the visit")
            Divider().overlay(theme.border)
            FactRow("Use of the content", BookingText.reuse(i.contentReuse, brand: true))
        }
    }

    /// Places for later today (user decision 2026-12-25).
    private var tonight: some View {
        VStack(alignment: .leading, spacing: 10) {
            Button { offersTonight = true } label: {
                HStack(spacing: 14) {
                    Image(systemName: "moon")
                        .foregroundStyle(theme.accent)
                        .frame(width: 40, height: 40)
                        .background(theme.surfaceRaised, in: Circle())
                    VStack(alignment: .leading, spacing: 3) {
                        Text("Offer places tonight").displayFont(17, relativeTo: .headline).foregroundStyle(theme.fg)
                        Text("A free table today? Creators nearby hear about it at once.")
                            .font(.subheadline)
                            .multilineTextAlignment(.leading)
                            .foregroundStyle(theme.fgMuted)
                    }
                    Spacer(minLength: 8)
                    Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
                }
                .padding(16)
                .background(theme.surface, in: TokenShape(theme.radius.lg))
                .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityElement(children: .combine)
            if let told { Text(told).font(.subheadline).foregroundStyle(theme.accent) }
        }
    }

    /// Creators who fit, the best known first; a tap opens the profile, with Invite.
    private var suggestions: some View {
        FormGroup("Creators who fit", hint: "Chosen by city, niche and followers. Open a profile to invite them.") {
            VStack(spacing: 0) {
                ForEach(suggested) { creator in
                    NavigationLink(value: AppRoute.profile(creator.username)) { suggestion(creator) }.buttonStyle(.plain)
                    if creator.id != suggested.last?.id { Divider().overlay(theme.border) }
                }
            }
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        }
    }

    private func suggestion(_ creator: SuggestedCreator) -> some View {
        HStack(spacing: 14) {
            Avatar(name: creator.name, imageURL: creator.imageUrl.url, size: 48, elite: creator.badge?.isTop == true)
            VStack(alignment: .leading, spacing: 3) {
                Text(creator.name).displayFont(17, relativeTo: .headline).foregroundStyle(theme.fg).lineLimit(1)
                if !creator.line.isEmpty { Text(creator.line).font(.footnote).foregroundStyle(theme.fgMuted).lineLimit(1) }
                Text(StandingText.audience(creator.audience))
                    .font(.footnote)
                    .foregroundStyle(theme.fgMuted)
            }
            Spacer(minLength: 8)
            StatusTag(badge: creator.badge)
            Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
        }
        .padding(14)
        .contentShape(Rectangle())
    }

    private func dates(_ i: HouseInvitation) -> some View {
        FormGroup("Dates") {
            VStack(spacing: 0) {
                ForEach(i.slots) { s in
                    Button { slot = s } label: {
                        HStack(spacing: 12) {
                            VStack(alignment: .leading, spacing: 3) {
                                Text(s.label).displayFont(17, relativeTo: .body).foregroundStyle(theme.fg)
                                Text(line(s, i)).font(.footnote).foregroundStyle(theme.fgMuted)
                            }
                            Spacer(minLength: 8)
                            if s.isAhead { Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle) }
                        }
                        .padding(16)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .disabled(!s.isAhead)
                    if s.id != i.slots.last?.id { Divider().overlay(theme.border) }
                }
            }
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
            Button("Add a date") { addsDate = true }.buttonStyle(.secondary)
        }
    }

    private func line(_ s: HouseInvitation.Slot, _ i: HouseInvitation) -> String {
        var parts = ["\(s.held) of \(s.capacity) taken"]
        if s.pending > 0 { parts.append("\(s.pending) waiting") }
        if s.instantBook, s.tonight != true {
            let status = options?.statuses?.first { $0.status == s.instantStatus }?.label
            parts.append(status.map { "Instant Book for \($0)" } ?? "Instant Book")
        }
        if let id = s.locationId, i.locations.count > 1, let place = i.locations.first(where: { $0.id == id }) { parts.append(place.name) }
        if s.isClosed { parts.append("Closed") }
        return parts.joined(separator: " · ")
    }

    private func set(_ live: Bool) async {
        await run { try await HouseAPI.update(code, InvitationPatch(status: live ? "active" : "inactive"), session) }
    }

    private func arrange(_ photos: [HouseInvitation.Photo]) async {
        await run { try await HouseAPI.arrange(code, photos.map(\.key), session) }
    }

    private func load() async {
        await run { try await HouseAPI.invitation(code, session) }
        if options == nil { options = try? await HouseAPI.options(session) }
        // Only a live one looks for creators; without an answer the page simply goes without.
        guard invitation?.isLive == true else { suggested = []; return }
        if let found = try? await HouseAPI.suggestions(code, session) { suggested = found }
    }

    private func run(_ call: () async throws -> HouseInvitation) async {
        working = true
        defer { working = false }
        do {
            invitation = try await call()
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// Add a date, or change one: its day and time are fixed once someone is
/// booked or waiting; places and Instant Book never are.
struct SlotSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let code: String
    let slot: HouseInvitation.Slot?
    let party: Int
    let saved: () -> Void

    @State private var draft: SlotDraft
    @State private var failure: String?
    @State private var working = false
    @State private var hasInstantBook = true
    @State private var statuses: [HouseOptions.Status] = []

    init(code: String, slot: HouseInvitation.Slot?, party: Int, saved: @escaping () -> Void) {
        self.code = code
        self.slot = slot
        self.party = party
        self.saved = saved
        _draft = State(initialValue: slot.map(SlotDraft.init) ?? .fresh)
    }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 18) {
                    if slot?.isTaken == true {
                        Text("Someone is booked or waiting, so the day and time stay. Propose another date from the booking instead.")
                            .font(.subheadline).foregroundStyle(theme.fgMuted)
                    }
                    Card { SlotFields(draft: $draft, dateFixed: slot?.isTaken == true, minPlaces: slot?.held ?? 1, hasInstantBook: hasInstantBook, isTonight: slot?.tonight == true, statuses: statuses) }
                    if let failure { FormMessage(failure) }
                    Button(slot == nil ? "Add this date" : "Save") { Task { await save() } }.buttonStyle(.primary)
                    if let slot {
                        Button(slot.isClosed ? "Reopen this date" : "Close this date") { Task { await close(slot) } }.buttonStyle(.secondary)
                        Text(slot.isClosed ? "It takes no new requests." : "A closed date takes no new requests. Its bookings stay.")
                            .font(.footnote).foregroundStyle(theme.fgMuted)
                    }
                    if let slot, !slot.isTaken {
                        Button("Remove this date", role: .destructive) { Task { await remove(slot) } }.buttonStyle(.secondary)
                    }
                }
                .disabled(working)
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationTitle(slot == nil ? "Add a date" : "Edit date")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel") { dismiss() } } }
            .task {
                guard let options = try? await HouseAPI.options(session) else { return }
                hasInstantBook = options.hasInstantBook
                statuses = options.statuses ?? []
            }
        }
        .presentationDetents([.medium, .large])
    }

    private func save() async {
        await run {
            if let slot {
                let edited = draft.body(party: slot.partySizeMax)
                // An untouched moment goes back exactly as it was.
                let body = slot.isTaken
                    ? SlotBody(startsAt: slot.anyTime ? String(slot.startsAt.prefix(10)) : slot.startsAt, anyTime: slot.anyTime,
                               capacity: edited.capacity, partySizeMax: edited.partySizeMax, instantBook: edited.instantBook, instantStatus: edited.instantStatus)
                    : edited
                try await HouseAPI.updateSlot(slot.id, body, session)
            } else {
                _ = try await HouseAPI.addSlot(code, draft.body(party: party), session)
            }
        }
    }

    private func close(_ slot: HouseInvitation.Slot) async {
        await run { try await HouseAPI.close(slot.id, !slot.isClosed, session) }
    }

    private func remove(_ slot: HouseInvitation.Slot) async {
        await run { try await HouseAPI.removeSlot(slot.id, session) }
    }

    private func run(_ call: () async throws -> Void) async {
        working = true
        failure = nil
        defer { working = false }
        do {
            try await call()
            saved()
            dismiss()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// Everything the brand wrote when publishing.
struct EditInvitationSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let invitation: HouseInvitation
    let saved: (HouseInvitation) -> Void

    @State private var title: String
    @State private var description: String
    @State private var brief: String
    @State private var rewards: [String: String]
    @State private var reach: String
    @State private var guests: Int
    @State private var allowsOthers: Bool
    @State private var places: ChosenPlaces
    @State private var content: ContentRules
    @State private var minStatus: String?
    @State private var extra: ExtraDraft
    @State private var options: HouseOptions?
    @State private var failure: String?
    @State private var working = false

    init(invitation i: HouseInvitation, saved: @escaping (HouseInvitation) -> Void) {
        invitation = i
        self.saved = saved
        _title = State(initialValue: i.title)
        _description = State(initialValue: i.description ?? "")
        _brief = State(initialValue: i.brief ?? "")
        _rewards = State(initialValue: Dictionary(i.rewards.map { ($0.type, $0.details) }, uniquingKeysWith: { a, _ in a }))
        _reach = State(initialValue: i.minFollowers.map(String.init) ?? "")
        _guests = State(initialValue: i.guestsAllowed)
        _allowsOthers = State(initialValue: i.allowIneligibleToApply)
        _content = State(initialValue: ContentRules(i))
        _minStatus = State(initialValue: i.minStatus)
        _extra = State(initialValue: ExtraDraft(i.extra))
        _places = State(initialValue: ChosenPlaces(all: i.locationMode != "specific", ids: Set(i.locations.map(\.id))))
    }

    private var limits: HouseOptions.Limits? { options?.limits }
    private var own: [HouseOptions.Location] { options?.locations ?? [] }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 26) {
                    if invitation.counts.upcoming > 0 {
                        Text("Creators already booked keep what you agreed on until they accept a new reward, brief, number of guests or use of the content.")
                            .font(.subheadline)
                            .foregroundStyle(theme.accent)
                    }
                    WordsFields(title: $title, description: $description, brief: $brief, limits: limits)
                    FormGroup("What the creator receives", hint: "Choose one or more.") { RewardsEditor(rewards: $rewards) }
                    RulesFields(reach: $reach, guests: $guests, allowsOthers: $allowsOthers, limits: limits)
                    if own.count > 1 {
                        FormGroup("Locations") { PlacePicker(locations: own, chosen: $places) }
                    }
                    if let statuses = options?.statuses { PerksFields(statuses: statuses, minStatus: $minStatus, extra: $extra) }
                    ContentFields(rules: $content, delivers: invitation.collaborationType != "attendance")
                    if let failure { FormMessage(failure) }
                    Button("Save changes") { Task { await save() } }.buttonStyle(.primary).disabled(working)
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle("Edit invitation")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel") { dismiss() } } }
            .task { options = try? await HouseAPI.options(session) }
        }
        .interactiveDismissDisabled()
    }

    private func save() async {
        working = true
        failure = nil
        defer { working = false }
        do {
            var patch = InvitationPatch(title: title, description: description, brief: brief, rewards: RewardsEditor.bodies(rewards),
                                        minFollowers: Int(reach), guestsAllowed: guests, allowIneligibleToApply: allowsOthers,
                                        deliverDays: content.deliverDays, contentReuse: content.reuse, repeatAllowed: content.repeats)
            // Known only once the page has them: until then they stay as they are.
            if options?.statuses != nil {
                patch.minStatus = Clearable(minStatus)
                patch.extra = Clearable(extra.body)
            }
            if own.count > 1 {
                patch.locationMode = places.all ? "all" : "specific"
                patch.locationIds = places.all ? nil : places.ids.sorted()
            }
            saved(try await HouseAPI.update(invitation.code, patch, session))
            dismiss()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// Name, the experience and the brief (the builder and the edit sheet).
struct WordsFields: View {
    @Environment(\.theme) private var theme
    @Binding var title: String
    /// Not asked for in the short form: it waits under More options.
    var description: Binding<String>?
    @Binding var brief: String
    let limits: HouseOptions.Limits?

    var body: some View {
        VStack(alignment: .leading, spacing: 16) {
            FilledField("Name") {
                TextField("", text: $title)
                    .accessibilityLabel("Name")
                    .onChange(of: title) { if title.count > 60 { title = String(title.prefix(60)) } }
            }
            if let description { part { long("The experience", description, needed: false) } }
            part { long("What you need from the creator", $brief, needed: true) }
        }
    }

    private func long(_ label: String, _ text: Binding<String>, needed: Bool) -> some View {
        VStack(alignment: .leading, spacing: 6) {
            LongField(label, text: text, limit: limits?.descriptionMax ?? 500)
            if needed, let limits {
                Text("\(text.wrappedValue.count) of \(limits.descriptionMax), at least \(limits.descriptionMin) characters")
                    .font(.footnote).foregroundStyle(theme.fgMuted)
            }
        }
    }
}

/// Minimum followers, guests, and whether others may ask anyway.
struct RulesFields: View {
    @Environment(\.theme) private var theme
    @Binding var reach: String
    @Binding var guests: Int
    @Binding var allowsOthers: Bool
    let limits: HouseOptions.Limits?

    var body: some View {
        VStack(alignment: .leading, spacing: 18) {
            VStack(alignment: .leading, spacing: 6) {
                FilledField("Minimum followers") {
                    TextField("", text: $reach).keyboardType(.numberPad).accessibilityLabel("Minimum followers")
                }
                if let limits {
                    Text("\(limits.minFollowers.formatted(.number.locale(Locale(identifier: "en_GB")))) or more.").font(.footnote).foregroundStyle(theme.fgMuted)
                }
            }
            Card {
                VStack(spacing: 0) {
                    Stepper("Guests allowed: \(guests)", value: $guests, in: 0 ... 5)
                    Divider().overlay(theme.border).padding(.vertical, 10)
                    Toggle("Let creators outside these rules request anyway", isOn: $allowsOthers).tint(theme.switchOn)
                }
                .font(.subheadline)
                .foregroundStyle(theme.fg)
                .tint(theme.accent)
            }
        }
    }
}

/// How the content is due, what the brand may do with it, and whether creators
/// may come again (user decisions 2026-12-25).
struct ContentRules: Equatable, Sendable {
    var deliverDays = 14
    var reuse = "none"
    var repeats = false

    init(_ invitation: HouseInvitation? = nil) {
        guard let invitation else { return }
        deliverDays = invitation.deliverDays ?? 14
        reuse = invitation.contentReuse ?? "none"
        repeats = invitation.repeatAllowed ?? false
    }
}

struct ContentFields: View {
    @Environment(\.theme) private var theme
    @Binding var rules: ContentRules
    /// An event has nothing to deliver.
    let delivers: Bool

    var body: some View {
        if delivers {
            FormGroup("Content due after the visit") {
                FlowLayout(spacing: 8) {
                    ForEach([3, 7, 14, 30], id: \.self) { days in
                        ChoicePill("\(days) days", on: rules.deliverDays == days) { rules.deliverDays = days }
                    }
                }
            }
            FormGroup("What you may do with the content") {
                FlowLayout(spacing: 8) {
                    ForEach(["none", "own", "ads"], id: \.self) { value in
                        ChoicePill(BookingText.reuse(value, brand: true), on: rules.reuse == value) { rules.reuse = value }
                    }
                }
            }
        }
        Card {
            Toggle("Creators who have been here may come again on another date", isOn: $rules.repeats)
                .font(.subheadline)
                .foregroundStyle(theme.fg)
                .tint(theme.switchOn)
        }
    }
}
