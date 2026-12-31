import DesignSystem
import SwiftUI

// The pieces of the invitation editor (user decision 2026-12-30, pictures 3 to 3C; the
// web's `house/editor`): a new invitation and the page that changes one share them.

/// How far one has come: a bar for each step.
struct StepBars: View {
    @Environment(\.theme) private var theme
    let step: Int
    let of: Int

    var body: some View {
        HStack(spacing: 6) {
            ForEach(1 ... of, id: \.self) { i in
                Capsule().fill(i <= step ? theme.action : theme.fg.opacity(0.14)).frame(height: 4)
            }
        }
        .animation(.snappy, value: step)
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(tr("Step \(step) of \(of)"))
    }
}

/// A yes or no with what it means below it; `content` shows once it is on.
struct SwitchCard<Content: View>: View {
    @Environment(\.theme) private var theme
    let title: String
    let hint: String?
    @Binding var isOn: Bool
    private let content: AnyView

    init(_ title: String, hint: String? = nil, isOn: Binding<Bool>, @ViewBuilder content: () -> Content) {
        self.title = title
        self.hint = hint
        _isOn = isOn
        self.content = content().boxed()
    }

    var body: some View {
        Card {
            VStack(alignment: .leading, spacing: 14) {
                Toggle(isOn: $isOn) {
                    VStack(alignment: .leading, spacing: 3) {
                        Text(title).font(.body).foregroundStyle(theme.fg)
                        if let hint { Text(hint).font(.footnote).foregroundStyle(theme.fgMuted) }
                    }
                }
                .tint(theme.switchOn)
                if isOn { content }
            }
        }
        .animation(.snappy(duration: 0.25), value: isOn)
    }
}

extension SwitchCard where Content == EmptyView {
    init(_ title: String, hint: String? = nil, isOn: Binding<Bool>) { self.init(title, hint: hint, isOn: isOn) { EmptyView() } }
}

/// Everyone, or from a status up.
struct StatusPills: View {
    let statuses: [HouseOptions.Status]
    let everyone: String
    @Binding var status: String?

    init(_ everyone: String, statuses: [HouseOptions.Status], status: Binding<String?>) {
        self.everyone = everyone
        self.statuses = statuses
        _status = status
    }

    var body: some View {
        FlowLayout(spacing: 8) {
            ChoicePill(everyone, on: status == nil) { status = nil }
            ForEach(statuses) { one in
                ChoicePill(one.label, on: status == one.status) { status = one.status }
            }
        }
    }
}

/// Whom Instant Book is for.
struct InstantFor: View {
    @Environment(\.theme) private var theme
    let statuses: [HouseOptions.Status]
    @Binding var status: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            Text(tr("Booked at once")).font(.footnote).foregroundStyle(theme.fgMuted)
            StatusPills(tr("Everyone"), statuses: statuses, status: $status)
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }
}

/// How many guests each may bring.
struct GuestsRow: View {
    @Environment(\.theme) private var theme
    @Binding var guests: Int

    var body: some View {
        Card {
            Stepper(value: $guests, in: 0 ... 5) {
                VStack(alignment: .leading, spacing: 3) {
                    Text(tr("Guests: \(guests)")).font(.body).foregroundStyle(theme.fg)
                    Text(tr("How many each may bring")).font(.footnote).foregroundStyle(theme.fgMuted)
                }
            }
        }
    }
}

// MARK: - What they create

/// What the creators make: a kind opens where it is tapped, then whose choice the platform
/// is, then exactly what and how many (picture 3C).
struct ContentEditor: View {
    let kinds: [HouseOptions.Kind]
    @Binding var pieces: [Piece]

    var body: some View {
        VStack(spacing: 12) {
            ForEach(kinds) { KindCard(kind: $0, pieces: $pieces) }
        }
    }
}

private struct KindCard: View {
    @Environment(\.theme) private var theme
    let kind: HouseOptions.Kind
    @Binding var pieces: [Piece]
    @State private var isOpen: Bool
    /// They say which platforms; else the creator chooses.
    @State private var names: Bool

    init(kind: HouseOptions.Kind, pieces: Binding<[Piece]>) {
        self.kind = kind
        _pieces = pieces
        let mine = pieces.wrappedValue.filter(kind.has)
        _isOpen = State(initialValue: !mine.isEmpty)
        _names = State(initialValue: mine.contains { $0.platform != nil })
    }

    private var icon: String {
        switch kind.kind {
        case "videos": return "film"
        case "posts": return "photo"
        case "live": return "dot.radiowaves.left.and.right"
        default: return "camera"
        }
    }

    private var others: [Piece] { pieces.filter { !kind.has($0) } }
    private var free: HouseOptions.Kind.Choice? { kind.choices.first { $0.platform == nil } }
    private func first(_ choice: HouseOptions.Kind.Choice?) -> [Piece] {
        guard let choice, let format = choice.formats.first else { return [] }
        return [Piece(platform: choice.platform, format: format.format, count: 1)]
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            Button(action: flip) {
                HStack(spacing: 14) {
                    Image(systemName: icon).font(.system(size: 19)).foregroundStyle(theme.accent).frame(width: 28).accessibilityHidden(true)
                    VStack(alignment: .leading, spacing: 3) {
                        Text(kind.label).displayFont(18, relativeTo: .headline).foregroundStyle(theme.fg)
                        if !isOpen { Text(kind.hint).font(.footnote).foregroundStyle(theme.fgMuted) }
                    }
                    Spacer(minLength: 8)
                    Image(systemName: isOpen ? "minus" : "plus").font(.system(size: 15, weight: .semibold)).foregroundStyle(isOpen ? theme.fg : theme.accent)
                }
                .multilineTextAlignment(.leading)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityElement(children: .combine)
            .accessibilityValue(isOpen ? tr("Chosen") : "")
            if isOpen { part { inside } }
        }
        .padding(16)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(isOpen ? theme.action : theme.border, lineWidth: isOpen ? 2 : 1) }
        .animation(.snappy(duration: 0.28), value: isOpen)
    }

    private func flip() {
        pieces = isOpen ? others : others + first(free)
        if !isOpen { names = false }
        isOpen.toggle()
    }

    private var inside: some View {
        VStack(alignment: .leading, spacing: 10) {
            TabSlider(tr("\(kind.label): who chooses the platform"), selection: Binding(get: { names }, set: { new in
                names = new
                pieces = others + (new ? [] : first(free))
            }), options: [(value: false, label: tr("Creator’s choice")), (value: true, label: tr("Choose platforms"))])
            if names {
                let named = kind.choices.filter { $0.platform != nil }
                ForEach(named, id: \.platform) { choice in
                    if choice.platform != named.first?.platform { Divider().overlay(theme.border) }
                    platform(choice)
                }
            } else if let free {
                counts(free)
            }
        }
    }

    @ViewBuilder
    private func platform(_ choice: HouseOptions.Kind.Choice) -> some View {
        let on: Bool = pieces.contains { $0.platform == choice.platform && kind.has($0) }
        HStack(spacing: 12) {
            if let p = choice.platform, Platform.all.contains(p) {
                Image("Platform-\(p)").resizable().scaledToFit().frame(width: 19, height: 19).foregroundStyle(theme.fg).accessibilityHidden(true)
            }
            Text(choice.label).displayFont(17, relativeTo: .body).foregroundStyle(theme.fg)
            Spacer(minLength: 8)
            Checkbox(choice.label, isOn: Binding(get: { on }, set: { want in
                let rest = pieces.filter { !($0.platform == choice.platform && kind.has($0)) }
                pieces = rest + (want ? first(choice) : [])
            }), showsLabel: false)
        }
        .frame(minHeight: 44)
        if on { counts(choice).padding(.leading, 31) }
    }

    private func counts(_ choice: HouseOptions.Kind.Choice) -> some View {
        VStack(spacing: 6) {
            ForEach(choice.formats, id: \.format) { f in
                let count: Int = pieces.first { $0.platform == choice.platform && $0.format == f.format }?.count ?? 0
                Stepper(value: Binding(get: { count }, set: { set(choice.platform, f.format, $0) }), in: 0 ... 9) {
                    HStack {
                        Text(f.label)
                        Spacer(minLength: 8)
                        Text("\(count)").monospacedDigit().foregroundStyle(count > 0 ? theme.fg : theme.fgSubtle)
                    }
                }
                .font(.subheadline)
                .foregroundStyle(theme.fg)
                .frame(minHeight: 40)
                .accessibilityLabel(f.label)
                .accessibilityValue("\(count)")
            }
        }
    }

    private func set(_ platform: String?, _ format: String, _ count: Int) {
        let rest = pieces.filter { !($0.platform == platform && $0.format == format) }
        pieces = count > 0 ? rest + [Piece(platform: platform, format: format, count: count)] : rest
    }
}

/// Any, or the languages the content may be in.
struct ContentLanguages: View {
    let languages: [AccountData.Language]
    @Binding var chosen: [String]

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            ChoicePill(tr("Any"), on: chosen.isEmpty) { chosen = [] }
            LanguagePicker(languages: languages, max: 10, chosen: $chosen)
        }
    }
}

/// How long there is for the content: 7 days unless the brand says otherwise, or no deadline at all.
struct DeadlinePicker: View {
    @Environment(\.theme) private var theme
    let limits: HouseOptions.Days
    @Binding var days: Int
    @State private var isCustom: Bool

    init(limits: HouseOptions.Days, days: Binding<Int>) {
        self.limits = limits
        _days = days
        _isCustom = State(initialValue: days.wrappedValue != 0 && ![limits.standard, 14].contains(days.wrappedValue))
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            FlowLayout(spacing: 8) {
                ForEach([limits.standard, 14], id: \.self) { n in
                    ChoicePill(tr("\(n) days"), on: !isCustom && days == n) { choose(n) }
                }
                ChoicePill(tr("Custom"), on: isCustom) {
                    if !isCustom { days = 21 }
                    isCustom = true
                }
                ChoicePill(tr("Flexible"), on: !isCustom && days == 0) { choose(0) }
            }
            if isCustom {
                Card { Stepper(tr("Days after the visit: \(days)"), value: $days, in: limits.min ... limits.max).foregroundStyle(theme.fg) }
            }
            Text(days == 0 && !isCustom ? tr("No fixed date. If nothing has come after 30 days, we ask you what to do.") : tr("Counted from the day they come. We remind them."))
                .font(.footnote)
                .foregroundStyle(theme.fgMuted)
        }
    }

    private func choose(_ n: Int) {
        isCustom = false
        days = n
    }
}

/// A gift: how it reaches them, and what only its owner will see.
struct GiftHow: View {
    @Environment(\.theme) private var theme
    let ways: [HouseOptions.GiftWay]
    @Binding var by: String
    @Binding var details: String

    var body: some View {
        FormGroup(tr("How it reaches them")) {
            FlowLayout(spacing: 8) {
                ForEach(ways) { way in ChoicePill(way.label, on: by == way.by) { by = way.by } }
            }
            if by == "post" {
                note(tr("Once it’s theirs, they tell you where to send it."))
            } else {
                LongField(by == "code" ? tr("The code or link") : tr("When and how to collect it"), text: $details, limit: 1000)
                note(tr("Only those who have the gift see this."))
            }
        }
    }

    private func note(_ text: String) -> some View { Text(text).font(.footnote).foregroundStyle(theme.fgMuted) }
}

// MARK: - Where

/// An address for one invitation alone; without an id it is the one it has already.
struct OwnPlace: Equatable { let placeId: String?; let label: String }

/// Where it takes place: the brand's locations, ticked, or an address for this invitation
/// alone (user decision 2026-12-30). A remote brand has cities, and nothing to choose.
struct WherePicker: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let options: HouseOptions
    /// A gift to collect: somebody comes for it, also to a remote brand.
    var pickup = false
    /// What is set for each date: a place with other hours, or closed, is said right below.
    var dates: [HouseHours.Chosen] = []
    @Binding var chosen: ChosenPlaces
    @Binding var own: OwnPlace?
    @State private var search = AddressSearch()
    @State private var searching = false

    private var isCities: Bool { options.remote && !pickup }
    private var ids: [Int] { options.locations.map(\.id) }
    private var notices: [String] {
        guard own == nil, !options.remote else { return [] }
        let places = options.locations.filter { chosen.has($0.id) }.map { HouseHours.Place(label: $0.name, hours: $0.hours) }
        return HouseHours.notices(places, options.hours, dates)
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            VStack(spacing: 0) {
                if !(options.remote && pickup) {
                    ForEach(options.locations) { place in
                        row(place.name, on: own == nil && chosen.has(place.id)) { tick(place.id) }
                        Divider().overlay(theme.border)
                    }
                }
                if let own {
                    row(own.label, note: tr("For this invitation only"), on: true) { self.own = nil }
                    Divider().overlay(theme.border)
                }
                if !isCities {
                    Button { withAnimation(.snappy) { searching.toggle() } } label: {
                        HStack(spacing: 12) {
                            Image(systemName: "magnifyingglass").font(.footnote.weight(.semibold))
                            Text(options.remote ? tr("Where it can be picked up") : tr("Another address"))
                            Spacer(minLength: 0)
                        }
                        .foregroundStyle(theme.accent)
                        .frame(minHeight: 50)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                }
            }
            .padding(.horizontal, 16)
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            if isCities {
                Text(tr("Remote: creators in and around these cities see it first.")).font(.footnote).foregroundStyle(theme.fgMuted)
            }
            if !notices.isEmpty { Notice(notices.joined(separator: "\n"), tone: .warning) }
            if searching {
                AddressFinder(search: search) { found in
                    own = OwnPlace(placeId: found.placeId, label: found.label)
                    chosen = ChosenPlaces(all: false)
                    searching = false
                }
            }
        }
    }

    private func row(_ label: String, note: String? = nil, on: Bool, tap: @escaping () -> Void) -> some View {
        HStack(spacing: 12) {
            Image(systemName: "mappin.and.ellipse").font(.footnote).foregroundStyle(theme.accent).accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 2) {
                Text(label).font(.subheadline).foregroundStyle(theme.fg)
                if let note { Text(note).font(.footnote).foregroundStyle(theme.fgMuted) }
            }
            Spacer(minLength: 8)
            Checkbox(label, isOn: Binding(get: { on }, set: { _ in tap() }), showsLabel: false)
        }
        .frame(minHeight: 50)
    }

    private func tick(_ id: Int) {
        if own != nil {
            own = nil
            chosen = ChosenPlaces(all: false)
        }
        chosen.toggle(id, own: ids)
    }
}

/// An address, typed and picked from the list below.
struct AddressFinder: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Bindable var search: AddressSearch
    let pick: (AddressResult) -> Void

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            FilledField(tr("Search an address")) {
                HStack {
                    TextField("", text: $search.text).autocorrectionDisabled().textContentType(.fullStreetAddress).accessibilityLabel(tr("Search an address"))
                    if search.isLooking { ProgressView() }
                }
            }
            if let failure = search.failure { FormMessage(failure) }
            if let results = search.results {
                if results.isEmpty {
                    Text(tr("No matching address. Try the street and city.")).font(.subheadline).foregroundStyle(theme.fgMuted)
                } else {
                    VStack(spacing: 0) {
                        ForEach(results) { r in
                            if r.id != results.first?.id { Divider().overlay(theme.border) }
                            Button {
                                pick(r)
                                search.clear()
                            } label: {
                                HStack(spacing: 12) {
                                    Image(systemName: "plus").font(.footnote.weight(.semibold)).foregroundStyle(theme.accent)
                                    Text(r.label).font(.subheadline).foregroundStyle(theme.fg).multilineTextAlignment(.leading)
                                    Spacer(minLength: 0)
                                }
                                .frame(minHeight: 48)
                                .contentShape(Rectangle())
                            }
                            .buttonStyle(.plain)
                        }
                    }
                    .padding(.horizontal, 16)
                    .background(theme.surface, in: TokenShape(theme.radius.lg))
                }
            }
        }
        .task(id: search.text) { await search.look(session) }
    }
}

// MARK: - For whom

/// How many members fit what is chosen, and the one change that would bring the most.
struct ReachCard: View {
    @Environment(\.theme) private var theme
    let reach: ReachAnswer?

    /// Fewer than this stands out.
    private static let few = 10

    static func fits(_ count: Int) -> String { count == 1 ? tr("1 member fits") : tr("\(HouseText.figure(count)) members fit") }

    var body: some View {
        if let reach {
            let isFew: Bool = reach.count < Self.few
            VStack(alignment: .leading, spacing: 8) {
                HStack(spacing: 12) {
                    if !reach.faces.isEmpty {
                        HStack(spacing: -10) {
                            ForEach(Array(reach.faces.prefix(4).enumerated()), id: \.offset) { _, face in
                                Avatar(name: face.name, imageURL: face.imageUrl.url, size: 32)
                                    .overlay { Circle().strokeBorder(theme.surface, lineWidth: 2) }
                            }
                        }
                        .accessibilityHidden(true)
                    }
                    Text(Self.fits(reach.count)).displayFont(18, relativeTo: .headline).foregroundStyle(theme.fg)
                }
                if let best = reach.best {
                    Text(isFew ? tr("Few. \(best.words)") : best.words).font(.footnote).foregroundStyle(theme.fgMuted)
                }
            }
            .padding(16)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(isFew ? theme.warning : theme.border, lineWidth: 1) }
            .accessibilityElement(children: .combine)
        } else {
            Loading { BoneCard(height: 84) { Bone(150, height: 16) } }
        }
    }
}

/// Creators who fit, to tick; ten at most at once.
struct PeopleToInvite: View {
    static let most = 10

    @Environment(\.theme) private var theme
    let people: [SuggestedCreator]
    @Binding var chosen: [String]

    var body: some View {
        VStack(spacing: 0) {
            ForEach(people) { person in
                if person.id != people.first?.id { Divider().overlay(theme.border) }
                row(person)
            }
        }
        .padding(.horizontal, 16)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
    }

    private func row(_ p: SuggestedCreator) -> some View {
        let on: Bool = chosen.contains(p.username)
        let line: String = [p.badge?.label, StandingText.short(p.audience)].compactMap { $0 }.joined(separator: " · ")
        return HStack(spacing: 12) {
            HStack(spacing: 12) {
                Avatar(name: p.name, imageURL: p.imageUrl.url, size: 44, elite: p.badge?.isTop == true)
                VStack(alignment: .leading, spacing: 2) {
                    Text(p.name).displayFont(17, relativeTo: .headline).foregroundStyle(theme.fg).lineLimit(1)
                    Text(line).font(.footnote).foregroundStyle(theme.fgMuted)
                }
                Spacer(minLength: 8)
            }
            .contentShape(Rectangle())
            .onTapGesture { flip(p.username) }
            .accessibilityHidden(true)
            Checkbox(p.name, isOn: Binding(get: { on }, set: { _ in flip(p.username) }), showsLabel: false)
        }
        .frame(minHeight: 64)
        .opacity(!on && chosen.count >= Self.most ? 0.5 : 1)
    }

    private func flip(_ username: String) {
        if chosen.contains(username) {
            chosen.removeAll { $0 == username }
        } else if chosen.count < Self.most {
            chosen.append(username)
        }
    }
}

// MARK: - What the plan leaves out

/// It stays where it would be, dimmed and out of focus, and says which plan opens it
/// (user decision 2026-12-30; the web's `UpgradeCard`). The app names no price and
/// offers nothing to buy: "Included in …", never "Upgrade".
struct UpgradeCard: View {
    enum Shape { case card, row, page }

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let feature: String
    let plan: String
    var shape = Shape.card
    @State private var opens = false

    private static let photos = [
        "live_invitations": "hero-dining", "invites": "hero-phone", "suggestions": "hero-phone", "club": "hero-phone",
        "locations": "band-terrace", "team": "hero-chef", "instant_book": "band-bar",
    ]

    private var words: String {
        switch feature {
        case "live_invitations": return tr("For more invitations at the same time")
        case "invites": return tr("To invite more creators yourself")
        case "suggestions": return tr("To see the creators who fit your invitation")
        case "club": return tr("To browse every creator in The Club")
        case "locations": return tr("To add another location")
        case "team": return tr("To bring your team along")
        default: return tr("To let creators book at once")
        }
    }

    private var height: CGFloat? {
        switch shape {
        case .card: return nil
        case .row: return 104
        case .page: return 380
        }
    }

    var body: some View {
        // Staff can’t change the plan: for them it only says so.
        if session.me?.access == "staff" {
            card
        } else {
            Button { opens = true } label: { card }
                .buttonStyle(.plain)
                .sheet(isPresented: $opens) { part { planPage } }
        }
    }

    private var planPage: some View {
        NavigationStack {
            PlanScreen().toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Close")) { opens = false } } }
        }
    }

    private var card: some View {
        Color.clear
            .aspectRatio(shape == .card ? 2 : nil, contentMode: .fit)
            .frame(height: height)
            .frame(maxWidth: .infinity)
            .overlay {
                if let photo = Self.photos[feature], let url = AppConfig.apiBaseURL?.appending(path: "gfx/images/site/\(photo).webp") {
                    RemotePhoto(url: url).saturation(0).blur(radius: 9).scaleEffect(1.1)
                }
            }
            .overlay { Color.black.opacity(0.62) }
            .overlay {
                VStack(spacing: 6) {
                    HStack(spacing: 8) {
                        Image(systemName: "lock.fill").font(.footnote)
                        Text(tr("Included in \(plan)")).displayFont(20, relativeTo: .title3)
                    }
                    Text(words).font(.footnote).opacity(0.85)
                }
                .foregroundStyle(theme.onPhoto)
                .multilineTextAlignment(.center)
                .padding(16)
            }
            .background(theme.surfaceRaised)
            .clipShape(TokenShape(theme.radius.lg))
            .contentShape(TokenShape(theme.radius.lg))
            .accessibilityElement(children: .combine)
    }
}
