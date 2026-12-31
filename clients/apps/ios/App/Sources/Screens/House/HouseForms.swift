import DesignSystem
import PhotosUI
import SwiftUI

// The pieces of the brand's forms: pills to choose from, niches, rewards,
// the photos with their 16:9 cropper, and a date.

/// A pill to choose, filled in the accent when chosen.
struct ChoicePill: View {
    @Environment(\.theme) private var theme
    let text: String
    let on: Bool
    let action: () -> Void

    init(_ text: String, on: Bool, action: @escaping () -> Void) {
        self.text = text
        self.on = on
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            Text(text)
                .controlLabel(size: 11)
                .padding(.horizontal, 14)
                .frame(height: 36)
                .choiceGlass(TokenShape(theme.radius.control), on: on)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(on ? .isSelected : [])
    }
}

/// The chosen niches as removable pills in a field, the rest below, dimmed
/// once the limit is reached (user decision 2026-12-19): Account and the builder.
struct NichePicker: View {
    struct Item: Identifiable, Hashable { let id: Int; let name: String }

    @Environment(\.theme) private var theme
    let niches: [Item]
    let max: Int
    @Binding var chosen: [Int]

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            FlowLayout(spacing: 8) {
                if chosen.isEmpty {
                    Text(tr("Choose from the list below."))
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                        .padding(.vertical, 6)
                }
                ForEach(chosen, id: \.self) { id in
                    if let niche = niches.first(where: { $0.id == id }) {
                        HStack(spacing: 4) {
                            Text(niche.name).controlLabel(size: 11)
                            Button {
                                chosen.removeAll { $0 == id }
                            } label: {
                                Image(systemName: "xmark").font(.caption2.weight(.bold))
                                    .frame(width: 22, height: 22)
                                    .contentShape(Rectangle())
                            }
                            .buttonStyle(.plain)
                            .accessibilityLabel(tr("Remove \(niche.name)"))
                        }
                        .padding(.leading, 12)
                        .padding(.trailing, 6)
                        .padding(.vertical, 5)
                        .choiceGlass(TokenShape(theme.radius.pill), on: true)
                    }
                }
            }
            .padding(10)
            .frame(maxWidth: .infinity, minHeight: 52, alignment: .leading)
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.borderStrong, lineWidth: 1) }

            let full = chosen.count >= max
            FlowLayout(spacing: 8) {
                ForEach(niches.filter { !chosen.contains($0.id) }) { niche in
                    ChoicePill(niche.name, on: false) { chosen.append(niche.id) }
                        .disabled(full)
                        .opacity(full ? 0.4 : 1)
                }
            }
        }
    }
}

/// What the creator receives: tick one or more, each with the brand's words.
struct RewardsEditor: View {
    static let types = ["experience", "product", "gift_card", "custom"]

    @Environment(\.theme) private var theme
    /// Type → words; a type that is missing is not offered.
    @Binding var rewards: [String: String]

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            FlowLayout(spacing: 8) {
                ForEach(Self.types, id: \.self) { type in
                    ChoicePill(InvitationText.reward(type), on: rewards[type] != nil) {
                        rewards[type] = rewards[type] == nil ? "" : nil
                    }
                }
            }
            ForEach(Self.types.filter { rewards[$0] != nil }, id: \.self) { type in
                VStack(alignment: .leading, spacing: 6) {
                    LongField(InvitationText.reward(type), hint: Self.hint(type), text: Binding(
                        get: { rewards[type] ?? "" }, set: { rewards[type] = $0 }
                    ), limit: 1000)
                    if let note = Self.note(type) {
                        Text(note).font(.footnote).foregroundStyle(theme.fgMuted)
                    }
                }
            }
        }
    }

    static func bodies(_ rewards: [String: String]) -> [RewardBody] {
        types.compactMap { type in rewards[type].map { RewardBody(type: type, details: $0.trimmingCharacters(in: .whitespacesAndNewlines)) } }
    }

    private static func hint(_ type: String) -> String {
        switch type {
        case "experience": return tr("What they enjoy with you, and for how many.")
        case "product": return tr("Which products, and how they get them.")
        case "gift_card": return tr("The value, where it can be used and until when.")
        default: return tr("What you and the creator agree on.")
        }
    }

    private static func note(_ type: String) -> String? {
        switch type {
        case "custom": return tr("Agreed directly between you and the creator. {app} is not part of any payment.")
        case "gift_card": return tr("Issued and honoured by you.")
        default: return nil
        }
    }
}

/// A text that grows over several lines, held to its longest length. `counts`: how much is
/// typed stands below it, of the least that is needed (`min`) or of the most there may be.
struct LongField: View {
    let label: String
    let hint: String
    @Binding var text: String
    let limit: Int
    var min = 0
    var counts = false

    init(_ label: String, hint: String = "", text: Binding<String>, limit: Int, min: Int = 0, counts: Bool = false) {
        self.label = label
        self.hint = hint
        _text = text
        self.limit = limit
        self.min = min
        self.counts = counts
    }

    var body: some View {
        VStack(spacing: 6) {
            FilledField(label, multiline: true) {
                TextField(hint, text: $text, axis: .vertical)
                    .lineLimit(3 ... 10)
                    .padding(.vertical, 12)
                    .onChange(of: text) { if text.count > limit { text = String(text.prefix(limit)) } }
                    .accessibilityLabel(label)
            }
            if counts { CountLine(text: text, min: min, max: limit) }
        }
    }
}

/// A heading over a group of the form.
struct FormGroup<Content: View>: View {
    @Environment(\.theme) private var theme
    let title: String
    let hint: String?
    private let content: AnyView

    init(_ title: String, hint: String? = nil, @ViewBuilder content: () -> Content) {
        self.title = title
        self.hint = hint
        self.content = content().boxed()
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            VStack(alignment: .leading, spacing: 4) {
                Text(title).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg).accessibilityAddTraits(.isHeader)
                if let hint { Text(hint).font(.footnote).foregroundStyle(theme.fgMuted) }
            }
            content
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }
}

// MARK: - Photos

/// An invitation's one to five photos, the first the cover. Adding one opens
/// the 16:9 cropper; tapping one offers to make it the cover or remove it.
struct GalleryEditor: View {
    static let limit = 5

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let photos: [HouseInvitation.Photo]
    /// The whole new order.
    let change: ([HouseInvitation.Photo]) -> Void

    @State private var item: PhotosPickerItem?
    @State private var picked: PickedPhoto?
    @State private var uploading = false
    @State private var failure: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            LazyVGrid(columns: ProfileScreen.grid, spacing: 12) {
                ForEach(Array(photos.enumerated()), id: \.element.id) { index, photo in
                    Menu {
                        if index > 0 {
                            Button(tr("Make this the cover"), systemImage: "star") {
                                change([photo] + photos.filter { $0.id != photo.id })
                            }
                        }
                        if photos.count > 1 {
                            Button(role: .destructive) {
                                change(photos.filter { $0.id != photo.id })
                            } label: {
                                DestructiveLabel(tr("Remove this photo"), systemImage: "trash")
                            }
                        }
                    } label: {
                        thumb(photo, isCover: index == 0)
                    }
                    .accessibilityLabel(index == 0 ? tr("Photo 1, the cover") : tr("Photo \(index + 1)"))
                }
                if photos.count < Self.limit { add }
            }
            Text(tr("\(photos.count) of \(Self.limit). The first is the cover; members swipe through the rest."))
                .font(.footnote)
                .foregroundStyle(theme.fgMuted)
            if let failure { FormMessage(failure) }
        }
        .onChange(of: item) { Task { await open() } }
        .fullScreenCover(item: $picked) { photo in
            PhotoCropper(image: photo.image) {
                picked = nil
            } use: { framed in
                picked = nil
                Task { await upload(framed.jpeg) }
            }
        }
    }

    private func thumb(_ photo: HouseInvitation.Photo, isCover: Bool) -> some View {
        Group {
            if let url = URL(string: photo.url) { RemotePhoto(url: url) } else { PhotoPlaceholder(seed: 0) }
        }
        .aspectRatio(16 / 9, contentMode: .fit)
        .overlay(alignment: .topLeading) { if isCover { PhotoTag(tr("Cover")).padding(6) } }
        .overlay(alignment: .topTrailing) {
            if photos.count > 1 {
                Image(systemName: "ellipsis")
                    .font(.footnote.weight(.bold))
                    .foregroundStyle(theme.onPhoto)
                    .frame(width: 28, height: 28)
                    .background(.black.opacity(0.45), in: Circle())
                    .padding(6)
            }
        }
        .clipShape(TokenShape(theme.radius.md))
        .contentShape(TokenShape(theme.radius.md))
    }

    @ViewBuilder
    private var add: some View {
        let label = VStack(spacing: 6) {
            if uploading { ProgressView() } else { Image(systemName: "plus").font(.title3) }
            Text(uploading ? tr("Uploading") : photos.isEmpty ? tr("Add a cover") : tr("Add a photo")).controlLabel(size: 10)
        }
        .foregroundStyle(theme.fg)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .aspectRatio(16 / 9, contentMode: .fit)
        .background(theme.surface, in: TokenShape(theme.radius.md))
        .overlay { TokenShape(theme.radius.md).strokeBorder(theme.borderStrong, style: StrokeStyle(lineWidth: 1, dash: [5, 4])) }

        if let sample = LaunchOptions.samplePhoto {
            // The CI journey: the system's photo picker cannot be driven reliably.
            Button { picked = PickedPhoto(image: sample) } label: { label }.buttonStyle(.plain).disabled(uploading)
        } else {
            PhotosPicker(selection: $item, matching: .images) { label }.buttonStyle(.plain).disabled(uploading)
        }
    }

    private func open() async {
        guard let item else { return }
        self.item = nil
        failure = nil
        picked = await PickedPhoto(item)
        if picked == nil { failure = PickedPhoto.unusable }
    }

    private func upload(_ jpeg: Data) async {
        uploading = true
        failure = nil
        defer { uploading = false }
        do {
            let photo = try await HouseAPI.upload(jpeg, session)
            change(photos + [photo])
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

// MARK: - Dates

/// One date in a form.
struct SlotDraft: Identifiable, Equatable {
    var id = UUID()
    /// The day, and the time where one is set.
    var date: Date
    /// Any time that day, between two hours or all day.
    var anyTime = true
    var from: String?
    var until: String?
    var capacity = 2
    var instantBook = false
    /// Booked at once from this status up; nil: everyone.
    var instantStatus: String?

    /// Tomorrow, with the hours one is open then.
    static func fresh(_ places: [HouseHours.Place], _ week: HouseHours.Week?) -> SlotDraft {
        let calendar = Calendar.current
        let day = calendar.date(byAdding: .day, value: 1, to: Date()) ?? Date()
        var draft = SlotDraft(date: calendar.date(bySettingHour: 19, minute: 0, second: 0, of: day) ?? day)
        draft.takeHours(places, week)
        return draft
    }

    init(id: UUID = UUID(), date: Date) {
        self.id = id
        self.date = date
    }

    init(_ slot: HouseInvitation.Slot) {
        date = BookingText.parse(slot.startsAt) ?? Date()
        anyTime = slot.anyTime
        from = slot.anyFrom
        until = slot.anyUntil
        capacity = slot.capacity
        instantBook = slot.instantBook
        instantStatus = slot.instantStatus
        // An any-time day is that calendar day, wherever this phone is.
        if slot.anyTime {
            let parts = slot.startsAt.prefix(10).split(separator: "-").compactMap { Int($0) }
            if parts.count == 3, let day = Calendar.current.date(from: DateComponents(year: parts[0], month: parts[1], day: parts[2], hour: 19)) { date = day }
        }
    }

    /// "Any time" begins with the opening hours of that day.
    mutating func takeHours(_ places: [HouseHours.Place], _ week: HouseHours.Week?) {
        let usual = HouseHours.usual(places, week, date)
        from = usual?.from
        until = usual?.until
    }

    /// Both hours or neither.
    var isReady: Bool { !anyTime || (from == nil) == (until == nil) && (from == nil || from != until) }

    /// To hold against a place's own hours.
    var chosen: HouseHours.Chosen {
        guard anyTime else { return .init(day: date, at: HouseHours.clock.string(from: date)) }
        guard let from, let until else { return .init(day: date) }
        return .init(day: date, range: .init(from: from, until: until))
    }

    var label: String { "\(BookingText.numbers(date)) · \(anyTime ? BookingText.anyTime(from, until) : BookingText.time(date))" }

    func body(party: Int) -> SlotBody {
        SlotBody(startsAt: SlotBody.moment(date, anyTime: anyTime), anyTime: anyTime, anyFrom: anyTime ? from : nil, anyUntil: anyTime ? until : nil,
                 capacity: capacity, partySizeMax: party, instantBook: instantBook, instantStatus: instantBook ? instantStatus : nil)
    }
}

/// A day, always dd.mm.yyyy (user decision 2026-12-26): Apple's own small picker writes
/// it with the month's name. A tap anywhere in the row opens Apple's calendar below it.
struct DayRow: View {
    @Environment(\.isEnabled) private var isEnabled
    private let label: String
    @Binding private var day: Date
    private let from: Date
    @State private var isOpen = false

    init(_ label: String, day: Binding<Date>, from: Date) {
        self.label = label
        _day = day
        self.from = from
    }

    var body: some View {
        VStack(spacing: 8) {
            PickerRow(label, value: BookingText.numbers(day), isOpen: $isOpen)
            if isOpen, isEnabled {
                DatePicker(label, selection: $day, in: from..., displayedComponents: .date)
                    .datePickerStyle(.graphical)
                    .labelsHidden()
            }
        }
        // Chosen: the calendar has done its work.
        .onChange(of: day) { old, new in
            if !Calendar.current.isDate(old, inSameDayAs: new) { withAnimation(.snappy) { isOpen = false } }
        }
    }
}

/// A time: a tap anywhere in the row opens Apple's wheel below it, another one closes it
/// (user decision 2026-12-30).
struct TimeRow: View {
    @Environment(\.isEnabled) private var isEnabled
    private let label: String
    @Binding private var time: Date
    @State private var isOpen = false

    init(_ label: String, time: Binding<Date>) {
        self.label = label
        _time = time
    }

    var body: some View {
        VStack(spacing: 8) {
            PickerRow(label, value: BookingText.time(time), isOpen: $isOpen)
            if isOpen, isEnabled {
                DatePicker(label, selection: $time, displayedComponents: .hourAndMinute)
                    .datePickerStyle(.wheel)
                    .labelsHidden()
                    .environment(\.locale, Locale(identifier: "en_GB"))
                    .frame(maxWidth: .infinity)
            }
        }
    }
}

/// The row of a day or a time, a button as a whole.
private struct PickerRow: View {
    @Environment(\.theme) private var theme
    @Environment(\.isEnabled) private var isEnabled
    private let label: String
    private let value: String
    @Binding private var isOpen: Bool

    init(_ label: String, value: String, isOpen: Binding<Bool>) {
        self.label = label
        self.value = value
        _isOpen = isOpen
    }

    var body: some View {
        Button { withAnimation(.snappy) { isOpen.toggle() } } label: {
            HStack {
                Text(label).foregroundStyle(theme.fg)
                Spacer(minLength: 8)
                Text(value)
                    .monospacedDigit()
                    .foregroundStyle(isOpen ? theme.accent : theme.fg)
                    .padding(.horizontal, 12)
                    .frame(minHeight: 34)
                    .background(theme.surfaceRaised, in: Capsule())
                    .opacity(isEnabled ? 1 : 0.5)
            }
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(label)
        .accessibilityValue(value)
    }
}

/// The date, any time between two hours or at one, and how many can come (user decision
/// 2026-12-30; the web's `SlotSheet`).
struct SlotFields: View {
    @Environment(\.theme) private var theme
    @Binding var draft: SlotDraft
    /// The chosen places, and the brand's usual week: what "Any time" begins with.
    var places: [HouseHours.Place] = []
    var week: HouseHours.Week?
    /// Someone is booked or waiting: the day and time stay.
    var dateFixed = false
    var minPlaces = 1
    /// Each date has its own Instant Book, but one switch for all while the invitation is written.
    var asksInstant = true
    /// Who may be booked at once.
    var statuses: [HouseOptions.Status] = []
    /// Hours somebody has set stay when the day changes.
    @State private var ownHours = false

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            if !dateFixed {
                TabSlider(tr("Time"), selection: $draft.anyTime, options: [(value: true, label: tr("Any time")), (value: false, label: tr("At a set time"))])
            }
            Card(padding: 0) {
                VStack(spacing: 0) {
                    DayRow(tr("Date"), day: $draft.date, from: Calendar.current.startOfDay(for: Date())).disabled(dateFixed).padding(.vertical, 8)
                    line
                    if draft.anyTime { hours } else { TimeRow(tr("Time"), time: $draft.date).disabled(dateFixed).padding(.vertical, 8) }
                    line
                    Stepper(tr("Places: \(draft.capacity)"), value: $draft.capacity, in: max(1, minPlaces) ... 500).padding(.vertical, 8)
                }
                .padding(.horizontal, 16)
                .padding(.vertical, 4)
            }
            if draft.anyTime, !dateFixed {
                Text(tr("They come whenever they like between these two. Filled in from your opening hours.")).font(.footnote).foregroundStyle(theme.fgMuted).padding(.horizontal, 4)
            }
            if asksInstant {
                SwitchCard(tr("Instant Book"), hint: tr("Without asking you first"), isOn: $draft.instantBook) {
                    InstantFor(statuses: statuses, status: $draft.instantStatus)
                }
            }
        }
        .font(.subheadline)
        .foregroundStyle(theme.fg)
        .tint(theme.accent)
        .environment(\.locale, Locale(identifier: "en_GB"))
        .onChange(of: draft.date) { old, new in
            if draft.anyTime, !ownHours, !dateFixed, !Calendar.current.isDate(old, inSameDayAs: new) { draft.takeHours(places, week) }
        }
        .onAppear { ownHours = draft.from != nil && draft.from != HouseHours.usual(places, week, draft.date)?.from }
    }

    @ViewBuilder
    private var hours: some View {
        if draft.from != nil || draft.until != nil {
            TimeRow(tr("From"), time: clock(\.from, "12:00")).disabled(dateFixed).padding(.vertical, 8)
            line
            TimeRow(tr("Until"), time: clock(\.until, "22:00")).disabled(dateFixed).padding(.vertical, 8)
        } else if dateFixed {
            HStack { Text(tr("Time")); Spacer(); Text(tr("Any time")).foregroundStyle(theme.fgMuted) }.frame(minHeight: 34).padding(.vertical, 8)
        } else {
            Button {
                ownHours = true
                draft.from = "12:00"
                draft.until = "22:00"
            } label: {
                Label(tr("Between two hours"), systemImage: "plus").foregroundStyle(theme.accent).frame(maxWidth: .infinity, minHeight: 34, alignment: .leading).contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .padding(.vertical, 8)
        }
    }

    private func clock(_ which: WritableKeyPath<SlotDraft, String?>, _ usual: String) -> Binding<Date> {
        Binding(get: { HouseHours.clock.date(from: draft[keyPath: which] ?? usual) ?? Date() }, set: { new in
            ownHours = true
            draft[keyPath: which] = HouseHours.clock.string(from: new)
        })
    }

    private var line: some View { Divider().overlay(theme.border) }
}
