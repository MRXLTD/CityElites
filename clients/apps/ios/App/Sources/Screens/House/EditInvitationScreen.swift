import DesignSystem
import SwiftUI

/// Changing an invitation (user decision 2026-12-30, picture 3B; the web's
/// `EditInvitationScreen`): grouped by what happens after a change: at once, those booked
/// are asked, fixed. Each line opens on its own.
struct EditInvitationScreen: View {
    enum What: String, Identifiable {
        case name, description, eligible, dates, places, gift, receive, create, guests, due
        var id: String { rawValue }

        var title: String {
            switch self {
            case .name: return tr("Name")
            case .description: return tr("Description")
            case .eligible: return tr("Eligible members")
            case .dates: return tr("Dates and places")
            case .places: return tr("Locations")
            case .gift: return tr("How it reaches them")
            case .receive: return tr("They receive")
            case .create: return tr("They create")
            case .guests: return tr("Guests")
            case .due: return tr("Commitments due")
            }
        }
    }

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let code: String
    @State private var invitation: HouseInvitation?
    @State private var options: HouseOptions?
    @State private var open: What?
    @State private var failure: String?
    @State private var working = false

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 28) {
                if let failure { FormMessage(failure) }
                if let invitation, options != nil {
                    GalleryEditor(photos: invitation.images) { photos in Task { await arrange(photos) } }.disabled(working)
                    part { atOnce(invitation) }
                    part { asked(invitation) }
                    part { fixed(invitation) }
                } else if failure == nil {
                    LoadingPlace()
                    LoadingForm([4, 3])
                }
            }
            .padding(20)
            .padding(.bottom, 24)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle(tr("Edit invitation"))
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
        .afterPayment { if let fresh = try? await HouseAPI.options(session) { options = fresh } }
        .sheet(item: $open) { what in part { sheet(what) } }
    }

    @ViewBuilder
    private func sheet(_ what: What) -> some View {
        if let invitation, let options {
            if what == .dates {
                EditDates(invitation: invitation, options: options) { self.invitation = $0 }
            } else {
                EditOne(what: what, invitation: invitation, options: options) { self.invitation = $0 }
            }
        }
    }

    // MARK: - The three groups

    private func atOnce(_ i: HouseInvitation) -> some View {
        let who: String = [i.minStatusLabel ?? tr("Everyone"), i.reach.map { ReachCard.fits($0.eligible) }].compactMap { $0 }.joined(separator: " · ")
        let ahead: [HouseInvitation.Slot] = i.ahead
        let dates: String
        if ahead.count == 1 {
            dates = "\(ahead[0].label) · \(SlotLine.places(ahead[0].capacity))"
        } else {
            dates = tr("\(ahead.count) dates, \(SlotLine.places(ahead.reduce(0) { $0 + $1.capacity }))")
        }
        return group(tr("Changes at once"), theme.positive, tr("Nobody has to agree")) {
            row(.name, i.title)
            row(.description, i.description)
            row(.eligible, who)
            row(.dates, dates, title: i.isGift ? tr("Until when") : nil)
            if i.isGift { row(.gift, i.gift?.label) }
            if !i.isGift || i.gift?.by == "pickup" { row(.places, i.locationMode == "all" ? tr("All locations") : i.locations.map(\.name).joined(separator: ", ")) }
        }
    }

    private func asked(_ i: HouseInvitation) -> some View {
        let count: Int = i.counts.asked ?? 0
        return group(tr("Those booked are asked"), theme.warning, count == 1 ? tr("1 creator is booked") : tr("\(count) creators are booked")) {
            row(.receive, i.rewards.map { InvitationText.reward($0.type) }.joined(separator: " + "))
            if i.creates { row(.create, i.contentSummary ?? i.brief) }
            if !i.isGift { row(.guests, i.guestsAllowed == 0 ? tr("No guests") : tr("\(i.guestsAllowed) each")) }
            if i.creates { row(.due, InvitationText.deadline(i.deliverDays)) }
        }
    }

    private func fixed(_ i: HouseInvitation) -> some View {
        group(tr("Fixed"), theme.fgMuted, tr("Since it went live")) {
            locked(tr("Type"), KindText.label(i.collaborationType ?? ""))
            ForEach(i.ahead.filter(\.isTaken)) { s in
                locked(s.label, s.held == 0 ? tr("Somebody waits for your answer") : s.held == 1 ? tr("1 creator is booked on this date") : tr("\(s.held) creators are booked on this date"))
            }
        }
    }

    private func group(_ title: String, _ color: Color, _ note: String, @ViewBuilder rows: () -> some View) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            HStack(spacing: 10) {
                Text(title).font(.footnote.weight(.medium)).foregroundStyle(color)
                    .padding(.horizontal, 12).padding(.vertical, 6)
                    .background(color.opacity(0.15), in: Capsule())
                Text(note).font(.footnote).foregroundStyle(theme.fgMuted)
            }
            VStack(spacing: 0) { rows() }
                .background(theme.surface, in: TokenShape(theme.radius.lg))
        }
    }

    private func row(_ what: What, _ value: String?, title: String? = nil) -> some View {
        Button { open = what } label: { line(title ?? what.title, value?.isEmpty == false ? value ?? "" : tr("Not filled in"), icon: "chevron.right") }.buttonStyle(.plain)
    }

    private func locked(_ title: String, _ value: String) -> some View { line(title, value, icon: "lock").opacity(0.7) }

    private func line(_ title: String, _ value: String, icon: String) -> some View {
        HStack(spacing: 12) {
            VStack(alignment: .leading, spacing: 3) {
                Text(title).font(.body).foregroundStyle(theme.fg)
                Text(value).font(.footnote).foregroundStyle(theme.fgMuted).lineLimit(2)
            }
            .multilineTextAlignment(.leading)
            Spacer(minLength: 8)
            Image(systemName: icon).font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle).accessibilityHidden(true)
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .overlay(alignment: .bottom) { Rectangle().fill(theme.border).frame(height: 1).padding(.leading, 16) } // a Divider stands upright here
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }

    // MARK: - Doing it

    private func load() async {
        do {
            invitation = try await HouseAPI.invitation(code, session)
            options = try await HouseAPI.options(session)
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func arrange(_ photos: [HouseInvitation.Photo]) async {
        working = true
        defer { working = false }
        do {
            invitation = try await HouseAPI.arrange(code, photos.map(\.key), session)
            failure = nil
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// One thing to change: Save once something is different, then a grey Saved; who is asked
/// is said before.
private struct EditOne: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let what: EditInvitationScreen.What
    let invitation: HouseInvitation
    let options: HouseOptions
    let changed: (HouseInvitation) -> Void
    @State private var draft: InvitationDraft
    @State private var saved: InvitationDraft
    @State private var reach: ReachAnswer?
    @State private var wasSaved = false
    @State private var working = false
    @State private var failure: String?

    init(what: EditInvitationScreen.What, invitation i: HouseInvitation, options: HouseOptions, changed: @escaping (HouseInvitation) -> Void) {
        self.what = what
        invitation = i
        self.options = options
        self.changed = changed
        let draft = Self.draft(i)
        _draft = State(initialValue: draft)
        _saved = State(initialValue: draft)
    }

    private static func draft(_ i: HouseInvitation) -> InvitationDraft {
        var draft = InvitationDraft(i)
        // An address of its own that it has already.
        draft.own = i.locations.first { $0.own == true }.map { OwnPlace(placeId: nil, label: $0.name) }
        return draft
    }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 20) {
                    part { fields }
                    if asks, let count = invitation.counts.asked, count > 0 { part { warned(count) } }
                    if let failure { FormMessage(failure) }
                    Button { Task { await save() } } label: {
                        if working { ProgressView().tint(theme.actionFg) } else { Text(draft == saved && wasSaved ? tr("Saved") : tr("Save")) }
                    }
                    .buttonStyle(.primary)
                    .disabled(working || draft == saved || !ready)
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(what.title)
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Close")) { dismiss() } } }
        }
        .presentationDetents([.large])
    }

    /// Coming back is no part of what was agreed.
    private var asks: Bool {
        [.receive, .create, .due].contains(what) || (what == .guests && draft.guests != invitation.guestsAllowed)
    }

    private var ready: Bool {
        switch what {
        case .name: return InvitationDraft.trimmed(draft.title).count >= InvitationDraft.titleMin
        case .receive: return draft.promisesSomething
        case .create: return draft.saysWhatToCreate(options.limits.descriptionMin)
        case .places: return draft.places.all || !draft.places.ids.isEmpty || draft.own != nil
        case .gift: return draft.giftBy != "code" || !InvitationDraft.trimmed(draft.giftDetails).isEmpty
        default: return true
        }
    }

    @ViewBuilder
    private var fields: some View {
        let limits: HouseOptions.Limits = options.limits
        switch what {
        case .name: NameField(title: $draft.title)
        case .description: LongField(tr("Description"), text: $draft.description, limit: limits.descriptionMax, counts: true)
        case .receive: RewardsEditor(rewards: $draft.rewards)
        case .create: part { creating(limits) }
        case .guests:
            GuestsRow(guests: $draft.guests)
            SwitchCard(tr("They may come again"), hint: tr("On another date, once they have been"), isOn: $draft.repeats)
        case .due: DeadlinePicker(limits: options.deliverDays, days: $draft.days)
        case .eligible: part { eligible(limits) }
        case .places:
            WherePicker(options: options, pickup: draft.isGift, dates: draft.isGift ? [] : invitation.ahead.map { SlotDraft($0).chosen }, chosen: $draft.places, own: $draft.own)
        case .gift:
            GiftHow(ways: options.giftBy.filter { $0.by == draft.giftBy }, by: $draft.giftBy, details: $draft.giftDetails)
            SwitchCard(tr("First come, first served"), hint: tr("Without asking you first"), isOn: $draft.atOnce)
        case .dates: EmptyView()
        }
    }

    private func creating(_ limits: HouseOptions.Limits) -> some View {
        VStack(alignment: .leading, spacing: 20) {
            ContentEditor(kinds: options.content, pieces: $draft.pieces)
            if !draft.pieces.isEmpty {
                Text(options.words(draft.pieces)).font(.footnote).foregroundStyle(theme.fgMuted).frame(maxWidth: .infinity)
            }
            LongField(tr("What to show"), text: $draft.brief, limit: limits.descriptionMax, min: limits.descriptionMin, counts: true)
            FormGroup(tr("Language of the content")) { ContentLanguages(languages: options.languages, chosen: $draft.languages) }
        }
    }

    private func eligible(_ limits: HouseOptions.Limits) -> some View {
        VStack(alignment: .leading, spacing: 20) {
            StatusChoice(options: options, was: invitation.minStatus, status: $draft.minStatus)
            ReachCard(reach: reach)
            FormGroup(tr("Niches"), hint: tr("Up to \(limits.maxNiches), or none for every niche.")) {
                NichePicker(niches: options.niches.map { .init(id: $0.id, name: $0.name) }, max: limits.maxNiches, chosen: $draft.niches)
            }
            SwitchCard(tr("Others may ask too"), hint: tr("Members who don’t fit can send you a request"), isOn: $draft.others)
        }
        .task(id: draft.reach) {
            try? await Task.sleep(for: .milliseconds(reach == nil ? 0 : 350))
            guard !Task.isCancelled, let found = try? await HouseAPI.reach(draft.reach, session), !Task.isCancelled else { return }
            reach = found
        }
    }

    private func warned(_ count: Int) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(count == 1 ? tr("1 creator will be asked") : tr("\(count) creators will be asked")).displayFont(18, relativeTo: .headline).foregroundStyle(theme.fg)
            Text(tr("Those booked keep what you agreed on until they accept. New requests get this at once.")).font(.footnote).foregroundStyle(theme.fgMuted)
        }
        .padding(16)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.warning, lineWidth: 1) }
    }

    private var patch: InvitationPatch {
        let d = draft
        var p = InvitationPatch()
        switch what {
        case .name: p.title = InvitationDraft.trimmed(d.title)
        case .description: p.description = InvitationDraft.trimmed(d.description)
        case .receive: p.rewards = RewardsEditor.bodies(d.rewards)
        case .create:
            p.content = d.pieces
            p.brief = Clearable(InvitationDraft.orNil(d.brief))
            p.languages = d.languages
        case .guests:
            p.guestsAllowed = d.guests
            p.repeatAllowed = d.repeats
        case .due: p.deliverDays = d.days
        case .eligible:
            p.minStatus = Clearable(d.minStatus)
            p.nicheIds = d.niches
            p.allowIneligibleToApply = d.others
        case .gift:
            p.giftDetails = Clearable(InvitationDraft.orNil(d.giftDetails))
            p.giftFirstCome = d.atOnce
        case .places:
            if let place = d.own?.placeId {
                p.placeId = place
            } else {
                p.locationMode = d.places.all ? "all" : "specific"
                p.locationIds = d.places.all ? nil : d.places.ids.sorted()
            }
        case .dates: break
        }
        return p
    }

    private func save() async {
        working = true
        failure = nil
        defer { working = false }
        do {
            let new = try await HouseAPI.update(invitation.code, patch, session)
            changed(new)
            draft = Self.draft(new)
            saved = draft
            wasSaved = true
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// The dates: each opens on its own, a new one below; one with nobody on it can go.
private struct EditDates: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    @State var invitation: HouseInvitation
    let options: HouseOptions
    let changed: (HouseInvitation) -> Void
    @State private var slot: HouseInvitation.Slot?
    @State private var adds = false

    private var places: [HouseHours.Place] {
        guard !hasOwn else { return [] }
        return invitation.locations.map { place in .init(label: place.name, hours: options.locations.first { $0.id == place.id }?.hours) }
    }

    private var hasOwn: Bool { invitation.locations.contains { $0.own == true } }
    private var week: HouseHours.Week? { hasOwn ? nil : options.hours }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 16) {
                    RaisedRows(items: invitation.ahead, inset: 16) { s in
                        Button { slot = s } label: { SlotLine(title: s.label, note: note(s)).padding(.horizontal, 16) }.buttonStyle(.plain)
                    }
                    if !invitation.isGift { Button { adds = true } label: { Label(tr("Add a date"), systemImage: "plus") }.buttonStyle(.secondary) }
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationTitle(invitation.isGift ? tr("Until when") : tr("Dates and places"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Close")) { dismiss() } } }
            .sheet(item: $slot) { s in part { edit(s) } }
            .sheet(isPresented: $adds) { part { add } }
        }
        .presentationDetents([.large])
    }

    private func note(_ s: HouseInvitation.Slot) -> String {
        var parts = [tr("\(s.held) of \(s.capacity) taken")]
        if s.pending > 0 { parts.append(tr("\(s.pending) waiting")) }
        if s.instantBook, !invitation.isGift { parts.append(tr("Instant Book")) }
        if s.isClosed { parts.append(tr("Closed")) }
        return parts.joined(separator: " · ")
    }

    private var add: some View {
        DateForm(title: tr("Add a date"), button: tr("Add a date"), draft: .fresh(places, week), places: places, week: week, statuses: options.statuses) { new in
            took(try await HouseAPI.addSlot(invitation.code, new.body(party: invitation.guestsAllowed + 1), session))
        }
    }

    private func edit(_ s: HouseInvitation.Slot) -> some View {
        let isLast: Bool = invitation.slots.count < 2
        return DateForm(
            title: tr("Edit date"), button: tr("Save"), draft: SlotDraft(s), places: places, week: week, isFixed: s.isTaken, minPlaces: s.held,
            asksInstant: !invitation.isGift, statuses: options.statuses,
            closed: s.isClosed, setClosed: { closed in
                try await HouseAPI.close(s.id, closed, session)
                await reload()
            },
            remove: s.isTaken || isLast ? nil : {
                try await HouseAPI.removeSlot(s.id, session)
                await reload()
            }
        ) { new in
            var body = new.body(party: s.partySizeMax)
            // An untouched moment goes back exactly as it was.
            if s.isTaken {
                body = SlotBody(startsAt: s.anyTime ? String(s.startsAt.prefix(10)) : s.startsAt, anyTime: s.anyTime, anyFrom: s.anyFrom, anyUntil: s.anyUntil,
                                capacity: body.capacity, partySizeMax: body.partySizeMax, instantBook: body.instantBook, instantStatus: body.instantStatus)
            }
            try await HouseAPI.updateSlot(s.id, body, session)
            await reload()
        }
    }

    private func reload() async {
        if let new = try? await HouseAPI.invitation(invitation.code, session) { took(new) }
    }

    private func took(_ new: HouseInvitation) {
        invitation = new
        changed(new)
    }
}
