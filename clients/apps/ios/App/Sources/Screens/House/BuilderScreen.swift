import DesignSystem
import SwiftUI

/// A new invitation in four steps (user decision 2026-12-30, pictures 3 to 3C; the web's
/// builder): what one offers; what they receive and create; who, when and where; a last
/// look with the creators to invite. `repeating`: another one, copied but for its dates.
struct BuilderScreen: View {
    private static let steps = 4

    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    private let source: HouseInvitation?
    private let published: (HouseInvitation) -> Void

    @State private var options: HouseOptions?
    @State private var draft: InvitationDraft
    @State private var step = 1
    @State private var reach: ReachAnswer?
    @State private var people: [SuggestedCreator] = []
    @State private var invited: [String] = []
    /// The date that is open, a new one too.
    @State private var date: SlotDraft?
    @State private var failure: String?
    @State private var working = false
    @State private var asksLeave = false

    init(repeating source: HouseInvitation? = nil, published: @escaping (HouseInvitation) -> Void) {
        self.source = source
        self.published = published
        _draft = State(initialValue: source.map(InvitationDraft.init) ?? InvitationDraft())
    }

    var body: some View {
        NavigationStack {
            PageScrollView {
                if let options {
                    part { form(options) }
                } else if let failure {
                    FormMessage(failure).padding(20)
                } else {
                    part { VStack(alignment: .leading, spacing: 28) { LoadingPlace(); LoadingForm([2, 1, 3]) }.padding(20) }
                }
            }
            // Each step begins at its top.
            .id(step)
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(source == nil ? tr("New invitation") : tr("Repeat invitation"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { leave } }
            .sheet(item: $date) { one in part { dateSheet(one) } }
            .afterPayment { if let fresh = try? await HouseAPI.options(session) { options = fresh } }
            .task { await load() }
            .task(id: draft.reach) { await count() }
            .task(id: step) { await suggest() }
        }
    }

    private var touched: Bool { source != nil || !draft.photos.isEmpty || !draft.title.isEmpty }

    @ViewBuilder
    private var leave: some View {
        if step > 1 {
            Button(tr("Back")) { step -= 1 }
        } else {
            Button(tr("Cancel")) { if touched { asksLeave = true } else { dismiss() } }
                .confirmationDialog(tr("Discard this invitation?"), isPresented: $asksLeave, titleVisibility: .visible) {
                    Button(tr("Discard"), role: .destructive) { dismiss() }
                    Button(tr("Keep editing"), role: .cancel) {}
                }
        }
    }

    /// Why nothing can be published now: our team hasn't approved the brand yet, or
    /// its plan has no room for another live invitation. Said before anything is filled in.
    private func notYet(_ o: HouseOptions) -> String? {
        if session.me?.brandWaiting == true { return tr("As soon as your brand is approved, you can publish invitations here. We’ll email you.") }
        return o.plan.full
    }

    private func form(_ o: HouseOptions) -> some View {
        VStack(alignment: .leading, spacing: 28) {
            StepBars(step: step, of: Self.steps)
            if source != nil, step == 1 {
                Text(tr("Everything is copied. Choose new dates and publish.")).font(.subheadline).foregroundStyle(theme.fgMuted)
            }
            if let stop = notYet(o) { Notice(stop, tone: .warning) }
            switch step {
            case 1: part { offer(o) }
            case 2: part { exchange(o) }
            case 3: part { whenAndWho(o) }
            default: part { look(o) }
            }
            if let failure { FormMessage(failure) }
            part { foot(o) }
        }
        .padding(20)
        .padding(.bottom, 24)
    }

    // MARK: 1. What do you offer?

    private func offer(_ o: HouseOptions) -> some View {
        VStack(alignment: .leading, spacing: 28) {
            FormGroup(tr("What do you offer?")) {
                LazyVGrid(columns: ProfileScreen.grid, spacing: 12) {
                    ForEach(KindText.all, id: \.self) { type in kind(type, o) }
                }
            }
            FormGroup(tr("Photos")) { GalleryEditor(photos: draft.photos) { draft.photos = $0 } }
            part { NameField(title: $draft.title) }
            LongField(tr("Description"), text: $draft.description, limit: o.limits.descriptionMax, counts: true)
        }
    }

    private func kind(_ type: String, _ o: HouseOptions) -> some View {
        // Without a place of their own nobody can come by (user decision 2026-12-30).
        let shut: Bool = type == "attendance" && o.remote
        // Dimmed too, and it says which plan has it (user decision 2026-12-31).
        let plan: HouseOptions.Upgrade? = type == "advertisement" ? o.upgrade("advertisements") : nil
        let hint: String = shut ? tr("Needs a location. Add one under Locations.") : plan.map { tr("Included in \($0.plan)") } ?? KindText.hint(type)
        let on: Bool = draft.type == type
        return Button { if plan == nil { draft.choose(type) } else if session.me?.access != "staff" { WebDrawer.openPlan(session) } } label: {
            VStack(alignment: .leading, spacing: 6) {
                Image(systemName: InvitationText.typeIcon(type)).font(.system(size: 20)).padding(.bottom, 6)
                Text(KindText.label(type)).displayFont(18, relativeTo: .headline)
                Text(hint)
                    .font(.footnote).opacity(0.8)
                Spacer(minLength: 0)
            }
            .multilineTextAlignment(.leading)
            .frame(maxWidth: .infinity, minHeight: 124, alignment: .topLeading)
            .padding(16)
            .choiceGlass(TokenShape(theme.radius.lg), on: on)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .disabled(shut)
        .opacity(shut || plan != nil ? 0.4 : 1)
        .accessibilityAddTraits(on ? .isSelected : [])
    }

    // MARK: 2. What they receive and create

    private func exchange(_ o: HouseOptions) -> some View {
        VStack(alignment: .leading, spacing: 28) {
            FormGroup(tr("What they receive")) { RewardsEditor(rewards: $draft.rewards) }
            if draft.creates {
                FormGroup(tr("What they create"), hint: draft.pieces.isEmpty ? tr("Tap what you need.") : nil) { ContentEditor(kinds: o.content, pieces: $draft.pieces) }
                LongField(tr("What to show"), hint: tr("For example the open kitchen and 2 signature dishes."), text: $draft.brief, limit: o.limits.descriptionMax, min: o.limits.descriptionMin, counts: true)
                FormGroup(tr("Language of the content")) { ContentLanguages(languages: o.languages, chosen: $draft.languages) }
                FormGroup(tr("Commitments due")) { DeadlinePicker(limits: o.deliverDays, days: $draft.days) }
            }
            if draft.isGift { GiftHow(ways: o.giftBy, by: $draft.giftBy, details: $draft.giftDetails) }
        }
    }

    // MARK: 3. Who, when and where

    private func chosenPlaces(_ o: HouseOptions) -> [HouseHours.Place] {
        guard draft.own == nil, !o.remote else { return [] }
        return o.locations.filter { draft.places.has($0.id) }.map { .init(label: $0.name, hours: $0.hours) }
    }

    private func whenAndWho(_ o: HouseOptions) -> some View {
        VStack(alignment: .leading, spacing: 28) {
            if draft.isGift { part { giftUntil } } else { part { dates(o) } }
            if draft.isSomewhere {
                FormGroup(tr("Where")) {
                    WherePicker(options: o, pickup: draft.isGift, dates: draft.isGift ? [] : draft.slots.map(\.chosen), chosen: $draft.places, own: $draft.own)
                }
            }
            if !draft.isGift { GuestsRow(guests: $draft.guests) }
            FormGroup(tr("Eligible members")) {
                StatusChoice(options: o, status: $draft.minStatus)
                ReachCard(reach: reach)
            }
            FormGroup(tr("Niches"), hint: tr("Up to \(o.limits.maxNiches), or none for every niche.")) {
                NichePicker(niches: o.niches.map { .init(id: $0.id, name: $0.name) }, max: o.limits.maxNiches, chosen: $draft.niches)
            }
            part { switches(o) }
        }
    }

    @ViewBuilder
    private func switches(_ o: HouseOptions) -> some View {
        VStack(spacing: 12) {
            if draft.isGift {
                SwitchCard(tr("First come, first served"), hint: tr("Without asking you first"), isOn: $draft.atOnce)
            } else if o.plan.instantBook || draft.atOnce {
                SwitchCard(tr("Book at once"), hint: tr("Without asking you first"), isOn: $draft.atOnce) {
                    InstantFor(statuses: o.statuses, status: $draft.atOnceFor)
                }
            } else if let plan = o.upgrade("instant_book") {
                UpgradeCard(upgrade: plan, shape: .row)
            }
            SwitchCard(tr("Others may ask too"), hint: tr("Members who don’t fit can send you a request"), isOn: $draft.others)
            if !draft.isGift { SwitchCard(tr("They may come again"), hint: tr("On another date, once they have been"), isOn: $draft.repeats) }
        }
    }

    private var giftUntil: some View {
        FormGroup(tr("Until when, and how many")) {
            if let first = draft.slots.first {
                Card(padding: 0) {
                    VStack(spacing: 0) {
                        DayRow(tr("Last day to ask for it"), day: Binding(get: { first.date }, set: { draft.slots[0].date = $0 }), from: Date()).padding(.vertical, 8)
                        Divider().overlay(theme.border)
                        Stepper(tr("How many there are: \(first.capacity)"), value: Binding(get: { first.capacity }, set: { draft.slots[0].capacity = $0 }), in: 1 ... 200).padding(.vertical, 8)
                    }
                    .foregroundStyle(theme.fg)
                    .padding(.horizontal, 16)
                    .padding(.vertical, 4)
                }
            }
        }
        // A month, until they say otherwise.
        .onAppear {
            guard draft.slots.isEmpty else { return }
            var slot = SlotDraft(date: Calendar.current.date(byAdding: .day, value: 30, to: Date()) ?? Date())
            slot.capacity = 1
            draft.slots = [slot]
        }
    }

    private func dates(_ o: HouseOptions) -> some View {
        FormGroup(tr("When and where")) {
            VStack(spacing: 0) {
                ForEach(draft.slots) { slot in
                    Button { date = slot } label: { SlotLine(title: slot.label, note: SlotLine.places(slot.capacity)) }.buttonStyle(.plain)
                    Divider().overlay(theme.border)
                }
                Button { date = .fresh(chosenPlaces(o), draft.own == nil ? o.hours : nil) } label: {
                    Label(tr("Add a date"), systemImage: "plus")
                        .foregroundStyle(theme.accent)
                        .frame(maxWidth: .infinity, minHeight: 52, alignment: .leading)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
            }
            .padding(.horizontal, 16)
            .background(theme.surface, in: TokenShape(theme.radius.lg))
        }
    }

    @ViewBuilder
    private func dateSheet(_ one: SlotDraft) -> some View {
        if let options {
            let isNew: Bool = !draft.slots.contains { $0.id == one.id }
            DateForm(title: isNew ? tr("Add a date") : tr("Edit date"), button: isNew ? tr("Add a date") : tr("Save"), draft: one,
                     places: chosenPlaces(options), week: draft.own == nil ? options.hours : nil, asksInstant: false, tellsHours: false,
                     remove: isNew ? nil : { draft.slots.removeAll { $0.id == one.id } }) { new in
                draft.slots = (draft.slots.filter { $0.id != new.id } + [new]).sorted { $0.date < $1.date }
            }
        }
    }

    // MARK: 4. A last look

    private func look(_ o: HouseOptions) -> some View {
        let way: String? = draft.isGift ? o.giftBy.first { $0.by == draft.giftBy }?.label : nil
        let when: String = way ?? (draft.slots.count == 1 ? draft.slots[0].label : tr("\(draft.slots.count) dates"))
        let gives: String = RewardsEditor.types.filter { draft.rewards[$0] != nil }.map(InvitationText.reward).joined(separator: " + ")
        return VStack(alignment: .leading, spacing: 20) {
            PhotoCard(.large, title: draft.title, facts: [.init(when, systemImage: way == nil ? "calendar" : "gift"), .init(gives, systemImage: "sparkles")],
                      image: draft.photos.first.flatMap { URL(string: $0.url) })
            if let reach { Text(ReachCard.fits(reach.count)).font(.subheadline).foregroundStyle(theme.fgMuted) }
            if !people.isEmpty {
                part { invites }
            } else if let plan = o.upgrade("invites") ?? o.upgrade("suggestions") {
                UpgradeCard(upgrade: plan)
            }
        }
    }

    private var invites: some View {
        let all: Bool = invited.count == min(people.count, PeopleToInvite.most)
        return VStack(alignment: .leading, spacing: 12) {
            HStack(alignment: .firstTextBaseline) {
                SectionTitle(tr("Invite them right away?"))
                Spacer(minLength: 8)
                Button(all ? tr("None") : tr("All")) { invited = all ? [] : people.prefix(PeopleToInvite.most).map(\.username) }
                    .font(.subheadline)
                    .foregroundStyle(theme.fgMuted)
                    .frame(minHeight: 44)
            }
            PeopleToInvite(people: people, chosen: $invited)
            Text(tr("They get your invitation as soon as it’s live.")).font(.footnote).foregroundStyle(theme.fgMuted)
        }
    }

    // MARK: On to the next

    private var next: String {
        switch step {
        case 1: return tr("Next: what they receive")
        case 2: return tr("Next: who, when and where")
        case 3: return tr("Next: look at it")
        default: return invited.isEmpty ? tr("Publish invitation") : tr("Publish and invite \(invited.count)")
        }
    }

    private func foot(_ o: HouseOptions) -> some View {
        let missing: String? = draft.missing(step: step, o)
        return VStack(spacing: 12) {
            if step == 2, draft.creates, !draft.pieces.isEmpty {
                Text([o.words(draft.pieces), reach.map { ReachCard.fits($0.count) }].compactMap { $0 }.joined(separator: " · "))
                    .font(.footnote).foregroundStyle(theme.fgMuted).multilineTextAlignment(.center).frame(maxWidth: .infinity)
            }
            if let missing { Text(missing).font(.footnote).foregroundStyle(theme.fgMuted).frame(maxWidth: .infinity) }
            Button {
                if step < Self.steps { step += 1 } else { Task { await publish() } }
            } label: {
                if working { ProgressView().tint(theme.actionFg) } else { Text(next) }
            }
            .buttonStyle(.primary)
            .disabled(working || missing != nil || (step == Self.steps && notYet(o) != nil))
        }
    }

    private func load() async {
        guard options == nil else { return }
        do {
            let loaded = try await HouseAPI.options(session)
            if source == nil {
                draft.days = loaded.deliverDays.standard
                draft.giftBy = loaded.giftBy.first?.by ?? "post"
            }
            // What the plan leaves out isn't copied either.
            if loaded.upgrade("advertisements") != nil, draft.type == "advertisement" { draft.choose("review") }
            if loaded.upgrade("by_status") != nil { draft.minStatus = nil }
            options = loaded
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    /// As it is being chosen, a moment after the last tap.
    private func count() async {
        try? await Task.sleep(for: .milliseconds(reach == nil ? 0 : 350))
        guard !Task.isCancelled, let found = try? await HouseAPI.reach(draft.reach, session), !Task.isCancelled else { return }
        reach = found
    }

    private func suggest() async {
        guard step == Self.steps, options?.plan.invites == true else { return }
        var body = draft.reach
        body.locationIds = draft.near
        people = (try? await HouseAPI.creators(body, session)) ?? []
        invited = invited.filter { username in people.contains { $0.username == username } }
    }

    private func publish() async {
        working = true
        failure = nil
        defer { working = false }
        do {
            published(try await HouseAPI.publish(draft.body(inviting: invited), session))
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// An invitation's name, at least five letters.
struct NameField: View {
    @Binding var title: String

    var body: some View {
        VStack(spacing: 6) {
            FilledField(tr("Name")) {
                TextField("", text: $title)
                    .accessibilityLabel(tr("Name"))
                    .onChange(of: title) { if title.count > InvitationDraft.titleMax { title = String(title.prefix(InvitationDraft.titleMax)) } }
            }
            CountLine(text: title, min: InvitationDraft.titleMin, max: InvitationDraft.titleMax)
        }
    }
}

/// A date in a list, and what there is to know about it.
struct SlotLine: View {
    @Environment(\.theme) private var theme
    let title: String
    let note: String

    static func places(_ count: Int) -> String { count == 1 ? tr("1 place") : tr("\(count) places") }

    var body: some View {
        HStack(spacing: 12) {
            VStack(alignment: .leading, spacing: 3) {
                Text(title).displayFont(17, relativeTo: .body).foregroundStyle(theme.fg)
                Text(note).font(.footnote).foregroundStyle(theme.fgMuted)
            }
            .multilineTextAlignment(.leading)
            Spacer(minLength: 8)
            Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle).accessibilityHidden(true)
        }
        .padding(.vertical, 10)
        .frame(minHeight: 52)
        .contentShape(Rectangle())
    }
}

/// One date in its own sheet: a new one, one still being written, or one of a live invitation.
struct DateForm: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let title: String
    let button: String
    @State var draft: SlotDraft
    var places: [HouseHours.Place] = []
    var week: HouseHours.Week?
    var isFixed = false
    var minPlaces = 1
    var asksInstant = true
    var statuses: [HouseOptions.Status] = []
    /// Only where no list of places stands beside it to say so itself.
    var tellsHours = true
    /// Whether it takes new requests; nil: nothing to choose yet.
    var closed: Bool?
    var setClosed: ((Bool) async throws -> Void)?
    var remove: (() async throws -> Void)?
    let save: (SlotDraft) async throws -> Void
    @State private var working = false
    @State private var failure: String?

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 18) {
                    if isFixed { Notice(tr("Someone is booked or waiting, so the day and time stay. Propose another date from the booking instead."), tone: .neutral) }
                    part {
                        SlotFields(draft: $draft, places: places, week: week, dateFixed: isFixed, minPlaces: minPlaces, asksInstant: asksInstant, statuses: statuses)
                    }
                    if !notices.isEmpty { Notice(notices.joined(separator: "\n"), tone: .warning) }
                    if let closed, let setClosed {
                        SwitchCard(tr("Open for requests"), hint: tr("Closed, nobody new can ask for this date. Bookings stay."), isOn: Binding(get: { !closed }, set: { on in
                            Task { await run { try await setClosed(!on) } }
                        }))
                    }
                    if let failure { FormMessage(failure) }
                    Button { Task { await run { try await save(draft) } } } label: {
                        if working { ProgressView().tint(theme.actionFg) } else { Text(button) }
                    }
                    .buttonStyle(.primary)
                    .disabled(!draft.isReady)
                    if let remove {
                        Button { Task { await run(remove) } } label: { QuietLabel(tr("Remove this date")) }.buttonStyle(.plain).frame(maxWidth: .infinity)
                    }
                }
                .disabled(working)
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationTitle(title)
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Cancel")) { dismiss() } } }
        }
        .presentationDetents([.large])
    }

    private var notices: [String] { isFixed || !tellsHours ? [] : HouseHours.notices(places, week, draft.chosen) }

    private func run(_ call: () async throws -> Void) async {
        working = true
        failure = nil
        defer { working = false }
        do {
            try await call()
            dismiss()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
