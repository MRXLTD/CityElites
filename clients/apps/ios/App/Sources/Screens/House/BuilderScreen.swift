import DesignSystem
import SwiftUI

/// A new invitation on one page (the web's builder): photos, words, type,
/// what the creator receives, who it is for, where and when. It is live at once.
struct BuilderScreen: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let published: (HouseInvitation) -> Void

    @State private var options: HouseOptions?
    @State private var photos: [HouseInvitation.Photo] = []
    @State private var title = ""
    @State private var description = ""
    @State private var brief = ""
    @State private var type = "review"
    @State private var rewards = ["experience": ""]
    @State private var reach = ""
    @State private var guests = 1
    @State private var allowsOthers = false
    @State private var platforms: Set<String> = ["instagram"]
    @State private var niches: [Int] = []
    /// Empty: every location.
    @State private var places: Set<Int> = []
    @State private var dates = [SlotDraft.fresh]
    @State private var failure: String?
    @State private var working = false
    @State private var asksLeave = false

    var body: some View {
        NavigationStack {
            PageScrollView {
                if let options {
                    form(options)
                } else if let failure {
                    FormMessage(failure).padding(20)
                } else {
                    ProgressView().padding(.top, 60)
                }
            }
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle("New invitation")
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
                do { options = try await HouseAPI.options(session) } catch {
                    session.handle(error)
                    failure = (error as? APIError)?.message ?? error.localizedDescription
                }
            }
        }
    }

    private var touched: Bool { !photos.isEmpty || !title.isEmpty || !description.isEmpty || !brief.isEmpty }

    private func form(_ o: HouseOptions) -> some View {
        VStack(alignment: .leading, spacing: 32) {
            FormGroup("Photos") { GalleryEditor(photos: photos) { photos = $0 } }
            WordsFields(title: $title, description: $description, brief: $brief, limits: o.limits)
            FormGroup("Collaboration", hint: typeHint) {
                FlowLayout(spacing: 8) {
                    ForEach(["review", "advertisement", "attendance"], id: \.self) { value in
                        ChoicePill(InvitationText.type(value) ?? value, on: type == value) { type = value }
                    }
                }
            }
            FormGroup("What the creator receives", hint: "Choose one or more.") { RewardsEditor(rewards: $rewards) }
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
            FormGroup("Niches", hint: "Up to \(o.limits.maxNiches). Creators in other niches see the invitation as ineligible.") {
                NichePicker(niches: o.niches.map { .init(id: $0.id, name: $0.name) }, max: o.limits.maxNiches, chosen: $niches)
            }
            if o.locations.count > 1 {
                FormGroup("Locations") {
                    FlowLayout(spacing: 8) {
                        ChoicePill("All locations", on: places.isEmpty) { places = [] }
                        ForEach(o.locations) { l in
                            ChoicePill(l.label, on: places.contains(l.id)) { places.formSymmetricDifference([l.id]) }
                        }
                    }
                }
            }
            FormGroup("Dates") {
                ForEach(dates) { draft in
                    Card {
                        VStack(spacing: 0) {
                            SlotFields(draft: date(draft))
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
            if let missing { Text(missing).font(.footnote).foregroundStyle(theme.fgMuted) }
            if let failure { FormMessage(failure) }
            Button {
                Task { await publish() }
            } label: {
                if working { ProgressView().tint(theme.actionFg) } else { Text("Publish invitation") }
            }
            .buttonStyle(.primary)
            .disabled(working || missing != nil)
        }
        .padding(20)
        .padding(.bottom, 24)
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
        if !long(description) { return "Describe the experience in at least \(limits.descriptionMin) characters." }
        if !long(brief) { return "Say what you need from the creator in at least \(limits.descriptionMin) characters." }
        if rewards.isEmpty { return "Choose what the creator receives." }
        if let short = RewardsEditor.types.first(where: { rewards[$0].map { !long($0) } ?? false }) {
            return "\(InvitationText.reward(short)): write at least \(limits.descriptionMin) characters."
        }
        if (Int(reach) ?? 0) < limits.minFollowers { return "Set the minimum followers, \(limits.minFollowers) or more." }
        if platforms.isEmpty { return "Choose at least one platform." }
        if niches.isEmpty { return "Choose at least one niche." }
        return nil
    }

    private func publish() async {
        working = true
        failure = nil
        defer { working = false }
        let body = PublishBody(
            images: photos.map(\.key), title: title, description: description, brief: brief, collaborationType: type,
            rewards: RewardsEditor.bodies(rewards), minFollowers: Int(reach) ?? 0,
            platforms: (options?.platforms ?? []).filter(platforms.contains), nicheIds: niches,
            allowIneligibleToApply: allowsOthers, guestsAllowed: guests,
            locationMode: places.isEmpty ? "all" : "specific", locationIds: places.isEmpty ? nil : places.sorted(),
            slots: dates.map { $0.body(party: guests + 1) }
        )
        do {
            published(try await HouseAPI.publish(body, session))
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}
