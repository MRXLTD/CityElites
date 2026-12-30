import DesignSystem
import SwiftUI

/// A new invitation on one page (the web's builder), short at first: photos, a
/// name, what the creator gives and gets, where and when. The rest has its usual
/// choice and waits under More options (user decision 2026-12-25). `repeating`:
/// another invitation, copied but for its dates. It is live at once.
struct BuilderScreen: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    private let source: HouseInvitation?
    private let published: (HouseInvitation) -> Void

    @State private var options: HouseOptions?
    @State private var more = false
    @State private var photos: [HouseInvitation.Photo]
    @State private var title: String
    @State private var description: String
    @State private var brief: String
    @State private var type: String
    @State private var rewards: [String: String]
    @State private var reach: String
    @State private var guests: Int
    @State private var allowsOthers: Bool
    @State private var platforms: Set<String>
    @State private var niches: [Int]
    @State private var places: ChosenPlaces
    @State private var content: ContentRules
    @State private var minStatus: String?
    @State private var extra: ExtraDraft
    @State private var dates = [SlotDraft.fresh]
    @State private var failure: String?
    @State private var working = false
    @State private var asksLeave = false

    init(repeating source: HouseInvitation? = nil, published: @escaping (HouseInvitation) -> Void) {
        self.source = source
        self.published = published
        _photos = State(initialValue: source?.images ?? [])
        _title = State(initialValue: source?.title ?? "")
        _description = State(initialValue: source?.description ?? "")
        _brief = State(initialValue: source?.brief ?? "")
        _type = State(initialValue: source?.collaborationType ?? "review")
        let gives = source.map { Dictionary($0.rewards.map { ($0.type, $0.details) }, uniquingKeysWith: { a, _ in a }) }
        _rewards = State(initialValue: gives ?? ["experience": ""])
        _reach = State(initialValue: source?.minFollowers.map(String.init) ?? "")
        _guests = State(initialValue: source?.guestsAllowed ?? 1)
        _allowsOthers = State(initialValue: source?.allowIneligibleToApply ?? false)
        _platforms = State(initialValue: Set(source?.platforms ?? []))
        _niches = State(initialValue: source?.nicheIds ?? [])
        _places = State(initialValue: source?.locationMode == "specific" ? ChosenPlaces(all: false, ids: Set((source?.locations ?? []).map(\.id))) : ChosenPlaces())
        _content = State(initialValue: ContentRules(source))
        _minStatus = State(initialValue: source?.minStatus)
        _extra = State(initialValue: ExtraDraft(source?.extra))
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
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(source == nil ? "New invitation" : "Repeat invitation")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    Button("Cancel") { if touched { asksLeave = true } else { dismiss() } }
                        .confirmationDialog("Discard this invitation?", isPresented: $asksLeave, titleVisibility: .visible) {
                            Button("Discard", role: .destructive) { dismiss() }
                            Button("Keep editing", role: .cancel) {}
                        }
                }
            }
            .task {
                do {
                    let loaded = try await HouseAPI.options(session)
                    // The usual choices, unless it repeats another: everyone the platform allows, wherever they post.
                    if reach.isEmpty { reach = "\(loaded.limits.minFollowers)" }
                    if platforms.isEmpty { platforms = Set(loaded.platforms) }
                    options = loaded
                } catch {
                    session.handle(error)
                    failure = error.localizedDescription
                }
            }
        }
    }

    /// Why nothing can be published now: our team hasn't approved the brand yet, or
    /// its plan has no room for another live invitation. Said before anything is filled in.
    private func notYet(_ o: HouseOptions) -> String? {
        if session.me?.brandWaiting == true { return "As soon as your brand is approved, you can publish invitations here. We’ll email you." }
        return o.plan?.full
    }

    private var touched: Bool { source != nil || !photos.isEmpty || !title.isEmpty || !brief.isEmpty }

    private func form(_ o: HouseOptions) -> some View {
        VStack(alignment: .leading, spacing: 32) {
            if let stop = notYet(o) {
                Card {
                    Text(stop)
                        .font(.subheadline)
                        .foregroundStyle(theme.fg)
                        .frame(maxWidth: .infinity, alignment: .leading)
                }
            }
            if source != nil {
                Text("Everything is copied. Choose new dates and publish.").font(.subheadline).foregroundStyle(theme.fgMuted)
            }
            FormGroup("Photos") { GalleryEditor(photos: photos) { photos = $0 } }
            WordsFields(title: $title, brief: $brief, limits: o.limits)
            FormGroup("What the creator receives", hint: "Choose one or more.") { RewardsEditor(rewards: $rewards) }
            if o.locations.count > 1 {
                FormGroup("Locations") { PlacePicker(locations: o.locations, chosen: $places) }
            }
            part { datesGroup(o) }
            part { moreOptions(o) }
            if let missing { Text(missing).font(.footnote).foregroundStyle(theme.fgMuted) }
            if let failure { FormMessage(failure) }
            Button {
                Task { await publish() }
            } label: {
                if working { ProgressView().tint(theme.actionFg) } else { Text("Publish invitation") }
            }
            .buttonStyle(.primary)
            .disabled(working || missing != nil || notYet(o) != nil)
        }
        .padding(20)
        .padding(.bottom, 24)
    }

    private func datesGroup(_ o: HouseOptions) -> some View {
        FormGroup("Dates") {
            ForEach(dates) { draft in
                Card {
                    VStack(spacing: 0) {
                        SlotFields(draft: date(draft), hasInstantBook: o.hasInstantBook, statuses: o.statuses ?? [])
                        if dates.count > 1 {
                            Button("Remove") { dates.removeAll { $0.id == draft.id } }
                                .font(.subheadline)
                                .foregroundStyle(theme.fgMuted)
                                .frame(maxWidth: .infinity, minHeight: 44)
                        }
                    }
                }
            }
            Button("Add a date") { dates.append(.fresh) }.buttonStyle(.secondary)
        }
    }

    private func moreOptions(_ o: HouseOptions) -> some View {
        VStack(alignment: .leading, spacing: 28) {
            Button { withAnimation(.snappy(duration: 0.3)) { more.toggle() } } label: {
                HStack(spacing: 14) {
                    VStack(alignment: .leading, spacing: 4) {
                        Text("More options").displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
                        Text("Type, followers, status, guests, deadline and use of the content. We’ve filled in the usual choices.")
                            .font(.footnote)
                            .multilineTextAlignment(.leading)
                            .foregroundStyle(theme.fgMuted)
                    }
                    Spacer(minLength: 8)
                    Image(systemName: "chevron.down")
                        .font(.footnote.weight(.semibold))
                        .foregroundStyle(theme.fgMuted)
                        .rotationEffect(.degrees(more ? 180 : 0))
                }
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityElement(children: .combine)
            .accessibilityValue(more ? "Open" : "Closed")
            if more { part { optionFields(o) } }
        }
        .padding(16)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
    }

    @ViewBuilder
    private func optionFields(_ o: HouseOptions) -> some View {
        LongField("The experience", text: $description, limit: o.limits.descriptionMax)
        FormGroup("Collaboration", hint: typeHint) {
            FlowLayout(spacing: 8) {
                ForEach(["review", "advertisement", "attendance"], id: \.self) { value in
                    ChoicePill(InvitationText.type(value) ?? value, on: type == value) { type = value }
                }
            }
        }
        FormGroup("Who it is for") {
            RulesFields(reach: $reach, guests: $guests, allowsOthers: $allowsOthers, limits: o.limits)
        }
        FormGroup("Platforms") {
            FlowLayout(spacing: 8) {
                ForEach(o.platforms, id: \.self) { p in
                    ChoicePill(Platform.name(p), on: platforms.contains(p)) { platforms.formSymmetricDifference([p]) }
                }
            }
        }
        FormGroup("Niches", hint: "Up to \(o.limits.maxNiches). None: creators of every niche.") {
            NichePicker(niches: o.niches.map { .init(id: $0.id, name: $0.name) }, max: o.limits.maxNiches, chosen: $niches)
        }
        if let statuses = o.statuses { PerksFields(statuses: statuses, minStatus: $minStatus, extra: $extra) }
        ContentFields(rules: $content, delivers: type != "attendance")
    }

    /// By id, never by position: a removed date's controls may still ask once.
    private func date(_ draft: SlotDraft) -> Binding<SlotDraft> {
        Binding(get: { dates.first { $0.id == draft.id } ?? draft }, set: { new in
            if let i = dates.firstIndex(where: { $0.id == draft.id }) { dates[i] = new }
        })
    }

    private var typeHint: String {
        switch type {
        case "advertisement": return "You approve the content before it counts as done."
        case "attendance": return "They come along; checking in completes it."
        default: return "The creator shares their own view."
        }
    }

    /// The first thing still missing, said plainly above the button.
    private var missing: String? {
        guard let limits = options?.limits else { return nil }
        let long = { (text: String) in text.trimmingCharacters(in: .whitespacesAndNewlines).count >= limits.descriptionMin }
        if photos.isEmpty { return "Add a cover photo." }
        if title.trimmingCharacters(in: .whitespaces).count < 5 { return "Give the invitation a name of at least 5 characters." }
        if !long(brief) { return "Say what you need from the creator in at least \(limits.descriptionMin) characters." }
        if rewards.isEmpty { return "Choose what the creator receives." }
        if let short = RewardsEditor.types.first(where: { rewards[$0].map { !long($0) } ?? false }) {
            return "\(InvitationText.reward(short)): write at least \(limits.descriptionMin) characters."
        }
        if (Int(reach) ?? 0) < limits.minFollowers { return "Set the minimum followers, \(limits.minFollowers) or more." }
        if platforms.isEmpty { return "Choose at least one platform." }
        return nil
    }

    private func publish() async {
        working = true
        failure = nil
        defer { working = false }
        let body = PublishBody(
            images: photos.map(\.key), title: title, description: description.trimmingCharacters(in: .whitespacesAndNewlines), brief: brief, collaborationType: type,
            rewards: RewardsEditor.bodies(rewards), minFollowers: Int(reach) ?? 0,
            platforms: (options?.platforms ?? []).filter(platforms.contains), nicheIds: niches,
            allowIneligibleToApply: allowsOthers, guestsAllowed: guests,
            deliverDays: content.deliverDays, contentReuse: content.reuse, repeatAllowed: content.repeats,
            locationMode: places.all ? "all" : "specific", locationIds: places.all ? nil : places.ids.sorted(),
            slots: dates.map { $0.body(party: guests + 1) }, minStatus: minStatus, extra: extra.body
        )
        do {
            published(try await HouseAPI.publish(body, session))
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
