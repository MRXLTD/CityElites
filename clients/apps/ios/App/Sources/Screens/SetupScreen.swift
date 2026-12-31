import DesignSystem
import PhotosUI
import SwiftUI

/// What a membership needs before the app opens, in order (the server's `Setup`).
enum SetupStep: String {
    case password, photo, name, socials, birthday, phone, location, contact

    static func all(brand: Bool) -> [SetupStep] {
        brand ? [.password, .photo, .location, .contact] : [.password, .photo, .name, .socials, .birthday, .phone]
    }

    func title(brand: Bool) -> String {
        switch self {
        case .password: return tr("Create a password")
        case .photo: return brand ? tr("Your pictures") : tr("Your photos")
        case .name: return tr("Your name")
        case .socials: return tr("Your social media profiles")
        case .birthday: return tr("Your birthday")
        case .phone: return tr("Your number")
        case .location: return tr("First location")
        case .contact: return tr("How we reach you")
        }
    }

    func lead(brand: Bool) -> String {
        switch self {
        case .password: return tr("You can log in with it, or have a code sent to your email instead.")
        case .photo:
            return brand
                ? tr("Add at least 1, up to 5: your logo or photos of your place. Creators see the main one on every invitation.")
                : tr("Add at least 1, up to 5. Brands see the main one next to your name, so choose one that shows your face.")
        case .name: return tr("What you’re called, and where you create.")
        case .socials: return tr("Add the ones you create on, at least one. We count your followers ourselves.")
        case .birthday: return tr("Members are 18 or older. Only our team sees the date.")
        case .phone: return tr("For urgent questions about a booking. Only our team sees it.")
        case .location: return tr("Where creators visit you. You can add more later.")
        case .contact: return tr("Who we reach if something is urgent. Only our team sees this.")
        }
    }
}

/// Between the login and the app: one step at a time and none to skip (user
/// decision 2026-12-25). What the member told us when they applied is filled in.
/// Finishing the last step accepts the terms and opens the app. A round button leads back a
/// step, as far as the first (user decision 2026-12-31); Continue goes on from there.
struct SetupScreen: View {
    let me: Me

    @Environment(Session.self) private var session
    @Environment(\.theme) private var appTheme
    @State private var account: AccountData?
    @State private var failure: String?
    @State private var help: HelpStep = .page

    private var theme: Theme { appTheme.dark }
    private var open: [String] { me.setup ?? [] }
    /// A step done already that they went back to.
    @State private var looking: SetupStep?
    @State private var goesBack = false
    private var next: SetupStep? { open.first.flatMap(SetupStep.init(rawValue:)) }
    private var step: SetupStep? { looking ?? next }
    private var all: [SetupStep] { me.setupSteps?.compactMap(SetupStep.init(rawValue:)) ?? SetupStep.all(brand: me.isBrand) }
    private var last: Bool { looking == nil && open.count == 1 }
    private var told: [String] { me.setupTold ?? [] }

    private var before: SetupStep? {
        guard let step, let at = all.firstIndex(of: step), at > 0 else { return nil }
        return all[at - 1]
    }

    private func confirmed(_ done: SetupStep) {
        goesBack = false
        guard looking == done, let at = all.firstIndex(of: done) else { return }
        let following: SetupStep? = at + 1 < all.count ? all[at + 1] : nil
        looking = following == next ? nil : following
    }

    private func back() {
        guard let before else { return }
        UIApplication.shared.sendAction(#selector(UIResponder.resignFirstResponder), to: nil, from: nil, for: nil)
        goesBack = true
        looking = before
    }

    var body: some View {
        Group {
            if help == .page {
                page
            } else {
                LoginPage(step: help, plain: true) { WriteToUs(email: me.email, step: $help) }
            }
        }
        .environment(\.theme, theme)
        .environment(\.colorScheme, .dark)
        .task { await load() }
    }

    private var page: some View {
        ScrollViewReader { reader in
            PageScrollView {
                VStack(alignment: .leading, spacing: 28) {
                    VStack(alignment: .leading, spacing: 28) {
                        heading
                        if let failure { FormMessage(failure) }
                        content
                    }
                    .id(step)
                    .transition(goesBack ? .loginStepBack : .loginStep)
                    links
                }
                .padding(.horizontal, 24)
                // The button's own line, also on the first step: nothing moves with it.
                .padding(.top, 72)
                .padding(.bottom, 24)
                .frame(maxWidth: 520)
                .frame(maxWidth: .infinity)
                .animation(.smooth(duration: 0.3), value: step)
                .id("top")
            }
            .scrollDismissesKeyboard(.interactively)
            .onChange(of: step) { reader.scrollTo("top", anchor: .top) }
        }
        .topGlass()
        .overlay(alignment: .topLeading) {
            if before != nil {
                GlassIconButton(tr("Back to the step before"), systemImage: "chevron.left", action: back)
                    .padding(.leading, 16)
                    .padding(.top, 8)
                    .transition(.opacity)
            }
        }
        .environment(\.stepConfirmed, StepConfirmed(call: confirmed))
        .background(AuthBackdrop())
    }

    @ViewBuilder
    private var heading: some View {
        if let step {
            let number = (all.firstIndex(of: step) ?? 0) + 1
            VStack(alignment: .leading, spacing: 14) {
                Text(last ? tr("Last step") : tr("Step \(number) of \(all.count)"))
                    .controlLabel(size: 11)
                    .foregroundStyle(theme.accent)
                if step == .photo, me.isBrand, account?.usernameOpen == true {
                    LoginHeading(title: tr("Your brand"), lead: tr("Add at least 1 picture, up to 5: your logo or photos of your place. Creators see the main one on every invitation. Then choose your username."))
                } else if step == .name, told.contains("name"), told.contains("city") {
                    LoginHeading(title: tr("Your username"), lead: tr("It makes your own link. If you’re known by another name, add it too."))
                } else if step == .contact, told.contains("contact_name") {
                    LoginHeading(title: step.title(brand: true), lead: tr("A phone number in case something is urgent. Only our team sees it."))
                } else {
                    LoginHeading(title: step.title(brand: me.isBrand), lead: step.lead(brand: me.isBrand))
                }
            }
        } else {
            // A step this version doesn't know yet.
            LoginHeading(title: tr("Update needed"), lead: tr("Update the app to finish setting up, or carry on in your browser."))
        }
    }

    @ViewBuilder
    private var content: some View {
        if let account, let step {
            let changed: (AccountData) -> Void = { self.account = $0 }
            switch step {
            case .password: PasswordStep(email: me.email, last: last, isChosen: looking == .password)
            case .photo: PhotoStep(account: account, last: last, changed: changed)
            case .name: NameStep(account: account, told: told, last: last, changed: changed)
            case .socials: SocialsStep(account: account, last: last, changed: changed)
            case .birthday: BirthdayStep(account: account, last: last, changed: changed)
            case .phone: PhoneStep(account: account, last: last, changed: changed)
            case .location: LocationStep(last: last)
            case .contact: ContactStep(account: account, told: told, last: last, changed: changed)
            }
        } else if step != nil, failure == nil {
            LoadingForm([2])
        }
    }

    /// Small and quiet, in the middle at the foot of every step.
    private var links: some View {
        HStack(spacing: 24) {
            Button { Task { await session.logOut() } } label: { QuietLabel(tr("Log out")).fixedSize() }.disabled(session.isWorking)
            Button { help = .write } label: { QuietLabel(tr("Get support")).fixedSize() }
            ChangeBrand()
        }
        .font(.footnote)
        .foregroundStyle(theme.fgMuted)
        .buttonStyle(.plain)
        .frame(maxWidth: .infinity, minHeight: 44)
    }

    private func load() async {
        do {
            account = try await AccountAPI.load(session)
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// Told that a step is right: one they went back to leads on to the next.
private struct StepConfirmed: Sendable {
    var call: @MainActor @Sendable (SetupStep) -> Void = { _ in }
}

private struct StepConfirmedKey: EnvironmentKey {
    static let defaultValue = StepConfirmed()
}

private extension EnvironmentValues {
    var stepConfirmed: StepConfirmed {
        get { self[StepConfirmedKey.self] }
        set { self[StepConfirmedKey.self] = newValue }
    }
}

/// The foot of every step: what went wrong, what finishing accepts, and the
/// button. It saves what the step asked for, then says that the step is right.
private struct SetupFoot: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Environment(\.stepConfirmed) private var confirmed
    let step: SetupStep
    let last: Bool
    let ready: Bool
    var save: (@MainActor () async throws -> Void)?
    /// Says itself that the step is right (a password goes along with it).
    var confirms = false

    @State private var working = false
    @State private var failure: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 22) {
            if let failure { FormMessage(failure) }
            if last { LegalNote() }
            Button { Task { await go() } } label: {
                if working { ProgressView().tint(theme.actionFg) } else { Text(last ? tr("Finish") : tr("Continue")) }
            }
            .buttonStyle(.primary)
            .disabled(!ready || working)
        }
    }

    private func go() async {
        guard !working else { return }
        working = true
        failure = nil
        defer { working = false }
        do {
            try await save?()
            if !confirms { try await AccountAPI.confirm(step.rawValue, session) }
            confirmed.call(step)
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

// MARK: - Everybody's first

/// Nobody was asked for one when they joined (user decision 2026-12-26).
private struct PasswordStep: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let email: String
    let last: Bool
    /// They came back to it: both fields empty keep the one they chose.
    let isChosen: Bool
    @State private var password = ""
    @State private var again = ""

    private var mismatch: Bool { !again.isEmpty && password != again }
    private var keeps: Bool { isChosen && password.isEmpty && again.isEmpty }
    private var kind: UITextContentType? { LaunchOptions.isJourney ? nil : .newPassword }

    var body: some View {
        VStack(alignment: .leading, spacing: 22) {
            VStack(alignment: .leading, spacing: 8) {
                FilledField(tr("Password")) {
                    SecureField("", text: $password).textContentType(kind).submitLabel(.next)
                }
                Text(isChosen ? tr("Leave both empty to keep the password you chose.") : tr("At least 8 characters.")).font(.footnote).foregroundStyle(theme.fgMuted).padding(.horizontal, 16)
            }
            FilledField(tr("Repeat password")) {
                SecureField("", text: $again).textContentType(kind).submitLabel(.done)
            }
            if mismatch { FormMessage(tr("The passwords do not match.")) }
            SetupFoot(step: .password, last: last, ready: keeps || (password.count >= 8 && password == again), save: {
                if keeps { return try await AccountAPI.confirm(SetupStep.password.rawValue, session) }
                try await AccountAPI.confirmPassword(password, session)
            }, confirms: true)
        }
        // Saved in the phone's passwords together with whose it is.
        .background {
            TextField("", text: .constant(email)).textContentType(.username).frame(width: 1, height: 1).opacity(0.01)
                .allowsHitTesting(false).accessibilityHidden(true)
        }
    }
}

// MARK: - The username

/// Chosen once, in the first setup (user decision 2026-12-26); the one we made
/// for them is there already.
@MainActor @Observable
private final class UsernameChoice {
    let isOpen: Bool
    private let own: String
    private(set) var text: String
    /// The last one the server was asked about, and what it said (nothing without internet).
    private var asked: String?
    private var problem: String?
    private var answered = false

    init(_ account: AccountData) {
        isOpen = account.usernameOpen == true
        own = account.user.username
        text = account.user.username
    }

    private var isOwn: Bool { text == own }
    var isFree: Bool { !isOwn && asked == text && answered && problem == nil }
    var message: String? { !isOwn && asked == text ? problem : nil }
    /// Without an answer, saving says what is wrong.
    var isReady: Bool { !isOpen || isOwn || (!text.isEmpty && asked == text && problem == nil) }
    /// What to save; nil when nothing changes.
    var change: String? { isOpen && !isOwn ? text : nil }

    /// As the server writes it: "@Mia.Travels" is mia-travels.
    func type(_ typed: String) {
        var written: String = typed.lowercased()
        if written.hasPrefix("@") { written.removeFirst() }
        written = written.replacingOccurrences(of: "[\\s._]+", with: "-", options: .regularExpression)
        text = written
    }

    func look(_ session: Session) async {
        let wanted: String = text
        guard isOpen, !isOwn, !wanted.isEmpty else { return }
        try? await Task.sleep(for: .milliseconds(300))
        guard !Task.isCancelled else { return }
        do {
            let said: String? = try await AccountAPI.usernameProblem(wanted, session)
            guard !Task.isCancelled else { return }
            problem = said
            answered = true
        } catch {
            guard !Task.isCancelled else { return }
            problem = nil
            answered = false
        }
        asked = wanted
    }
}

private struct UsernameField: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let choice: UsernameChoice

    /// "cityelites.com/mia-travels"
    private var link: String {
        let host: String = AppConfig.apiBaseURL?.host() ?? "example.com"
        return (host.hasPrefix("www.") ? String(host.dropFirst(4)) : host) + "/" + choice.text
    }

    private var hint: String {
        choice.isFree ? tr("\(link) is free. You can’t change it later.") : tr("Your link: \(link). You can’t change it later.")
    }

    var body: some View {
        if choice.isOpen {
            VStack(alignment: .leading, spacing: 8) {
                FilledField(tr("Username")) {
                    TextField("", text: Binding(get: { choice.text }, set: { choice.type($0) }))
                        .textInputAutocapitalization(.never)
                        .autocorrectionDisabled()
                        .keyboardType(.asciiCapable)
                        .submitLabel(.done)
                }
                if let message = choice.message {
                    FormMessage(message)
                } else {
                    Text(hint).font(.footnote).foregroundStyle(theme.fgMuted).padding(.horizontal, 16)
                }
            }
            .task(id: choice.text) { await choice.look(session) }
        }
    }
}

// MARK: - A creator's steps

/// At least one photo, up to five (user decision 2026-12-26): an empty place
/// for the first one, as rounded as the photos, then the card of Your profile.
private struct PhotoStep: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let account: AccountData
    let last: Bool
    let changed: (AccountData) -> Void

    @State private var picked: PickedPhoto?
    @State private var uploading = false
    @State private var failure: String?
    /// A brand chooses its username here, a creator next to their name.
    @State private var username: UsernameChoice

    init(account: AccountData, last: Bool, changed: @escaping (AccountData) -> Void) {
        self.account = account
        self.last = last
        self.changed = changed
        _username = State(initialValue: UsernameChoice(account))
    }

    private var isEmpty: Bool { (account.photos ?? []).isEmpty }
    private var isReady: Bool { !isEmpty && !uploading && (!account.user.isBrand || username.isReady) }

    var body: some View {
        VStack(spacing: 28) {
            if isEmpty {
                first
            } else {
                PhotosCard(account: account, changed: changed)
            }
            if let failure { FormMessage(failure) }
            if account.user.isBrand { UsernameField(choice: username) }
            SetupFoot(step: .photo, last: last, ready: isReady) {
                guard account.user.isBrand, let new = username.change else { return }
                changed(try await AccountAPI.update(AccountPatch(username: new), session))
            }
        }
    }

    private var first: some View {
        VStack(spacing: 18) {
            PhotoChooser(picked: $picked, failure: $failure) { place }
                .buttonStyle(.plain)
                .accessibilityHidden(true)
            PhotoChooser(picked: $picked, failure: $failure) {
                Text(uploading ? tr("Uploading") : tr("Choose a photo"))
            }
            .buttonStyle(.secondaryCompact)
        }
        .disabled(uploading)
        .framesProfilePhoto($picked) { framed in Task { await upload(framed) } }
    }

    private var place: some View {
        ZStack {
            theme.surface
            Image(systemName: "plus").font(.system(size: 26, weight: .medium)).foregroundStyle(theme.accent)
            if uploading {
                Color.black.opacity(0.5)
                ProgressView().tint(theme.fg)
            }
        }
        .frame(width: 160, height: 160)
        .clipShape(TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.borderStrong, lineWidth: 1) }
        .contentShape(Rectangle())
    }

    private func upload(_ photo: FramedPhoto) async {
        uploading = true
        failure = nil
        defer { uploading = false }
        do {
            changed(try await AccountAPI.addPhoto(photo, session))
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

private struct NameStep: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let account: AccountData
    let told: [String]
    let last: Bool
    let changed: (AccountData) -> Void

    @State private var name: String
    @State private var knownAs: String
    @State private var city: AccountData.City?
    @State private var username: UsernameChoice

    init(account: AccountData, told: [String], last: Bool, changed: @escaping (AccountData) -> Void) {
        self.account = account
        self.told = told
        self.last = last
        self.changed = changed
        _name = State(initialValue: account.user.name)
        _knownAs = State(initialValue: account.knownAs ?? "")
        _city = State(initialValue: account.cities.first)
        _username = State(initialValue: UsernameChoice(account))
    }

    private var called: String { name.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        VStack(alignment: .leading, spacing: 22) {
            // Said when they asked to join: not asked again (user decision 2026-12-31).
            if !told.contains("name") {
                FilledField(tr("Name")) {
                    TextField(tr("Name Surname"), text: $name).textContentType(.name).submitLabel(.done).accessibilityLabel(tr("Name"))
                }
            }
            VStack(alignment: .leading, spacing: 8) {
                FilledField(tr("Known as")) {
                    TextField(tr("Nickname"), text: $knownAs).accessibilityLabel(tr("Known as")).textContentType(.nickname).submitLabel(.done)
                }
                Text(tr("Optional. Shown first, with your name below it on your profile.")).font(.footnote).foregroundStyle(theme.fgMuted).padding(.horizontal, 16)
            }
            UsernameField(choice: username)
            if !told.contains("city") { CityField(city: $city, boxed: true) }
            SetupFoot(step: .name, last: last, ready: !called.isEmpty && city != nil && username.isReady) {
                let nick = knownAs.trimmingCharacters(in: .whitespacesAndNewlines)
                _ = try await AccountAPI.update(AccountPatch(name: called, knownAs: nick, username: username.change), session)
                if let city { changed(try await AccountAPI.cities([city.id], session)) }
            }
        }
    }
}

private struct SocialsStep: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let account: AccountData
    let last: Bool
    let changed: (AccountData) -> Void

    @State private var handles: [String: String]
    @State private var taken = TakenHandles()

    init(account: AccountData, last: Bool, changed: @escaping (AccountData) -> Void) {
        self.account = account
        self.last = last
        self.changed = changed
        _handles = State(initialValue: Dictionary(account.socials.map { ($0.platform, $0.username) }, uniquingKeysWith: { a, _ in a }))
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 22) {
            VStack(spacing: 10) {
                ForEach(account.platforms, id: \.self) { platform in
                    row(platform)
                    if let message = taken.message(platform, handles[platform] ?? "") { TakenNote(message: message).padding(.horizontal, 4) }
                }
            }
            SetupFoot(step: .socials, last: last, ready: !account.socialItems(handles).isEmpty && taken.isReady(handles)) {
                changed(try await AccountAPI.socials(account.socialItems(handles), session))
            }
        }
        .task(id: handles) { await taken.look(handles, account, session) }
    }

    private func row(_ platform: String) -> some View {
        SocialField(platform: platform, handle: Binding(get: { handles[platform] ?? "" }, set: { handles[platform] = $0 }))
            .foregroundStyle(theme.fg)
            .tint(theme.accent)
            .padding(.horizontal, 16)
            .frame(minHeight: 50)
            .background(theme.surface, in: TokenShape(theme.radius.control))
            .overlay { TokenShape(theme.radius.control).strokeBorder(theme.border, lineWidth: 1) }
    }
}

private struct BirthdayStep: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let account: AccountData
    let last: Bool
    let changed: (AccountData) -> Void

    /// Nothing until they have chosen: the wheel has to stand somewhere.
    @State private var day: Date?

    init(account: AccountData, last: Bool, changed: @escaping (AccountData) -> Void) {
        self.account = account
        self.last = last
        self.changed = changed
        _day = State(initialValue: account.bornOn.flatMap { BirthdayField.format.date(from: $0) })
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 22) {
            BirthdayField(day: $day)
            SetupFoot(step: .birthday, last: last, ready: day != nil) {
                guard let day else { return }
                changed(try await AccountAPI.update(AccountPatch(bornOn: BirthdayField.format.string(from: day)), session))
            }
        }
    }
}

private struct PhoneStep: View {
    @Environment(Session.self) private var session
    let last: Bool
    let changed: (AccountData) -> Void
    @State private var phone: String
    @State private var taken = TakenContact(.phone)

    init(account: AccountData, last: Bool, changed: @escaping (AccountData) -> Void) {
        self.last = last
        self.changed = changed
        _phone = State(initialValue: account.phone ?? "")
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 22) {
            VStack(alignment: .leading, spacing: 8) {
                PhoneField(label: tr("Phone number"), phone: $phone, boxed: true)
                if let message = taken.message(phone) { TakenNote(message: message).padding(.horizontal, 4) }
            }
            .task(id: phone) { await taken.look(phone, session) }
            SetupFoot(step: .phone, last: last, ready: !phone.isEmpty && taken.isReady(phone)) {
                changed(try await AccountAPI.update(AccountPatch(phone: phone), session))
            }
        }
    }
}

// MARK: - A brand's steps

private struct LocationStep: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let last: Bool

    @State private var places: [HouseLocations.Place] = []
    @State private var search = AddressSearch()
    @State private var working = false
    @State private var failure: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 22) {
            if !places.isEmpty {
                Rows(items: places) { place in row(place) }
            }
            VStack(alignment: .leading, spacing: 8) {
                FilledField(tr("Search an address")) {
                    TextField("", text: $search.text)
                        .textContentType(.fullStreetAddress)
                        .autocorrectionDisabled()
                        .submitLabel(.done)
                }
                Text(tr("Street and number, then pick it from the list.")).font(.footnote).foregroundStyle(theme.fgMuted).padding(.horizontal, 16)
            }
            results
            if let message = failure ?? search.failure { FormMessage(message) }
            SetupFoot(step: .location, last: last, ready: !places.isEmpty && !working)
        }
        .task { await run { try await HouseAPI.locations(session) } }
        .task(id: search.text) { await search.look(session) }
    }

    private func row(_ place: HouseLocations.Place) -> some View {
        HStack(spacing: 12) {
            Image(systemName: "mappin").foregroundStyle(theme.accent).accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 2) {
                Text(place.name).foregroundStyle(theme.fg)
                if place.address != place.name { Text(place.address).font(.footnote).foregroundStyle(theme.fgMuted).lineLimit(1) }
            }
            Spacer(minLength: 8)
            Image(systemName: "checkmark").foregroundStyle(theme.accent).accessibilityHidden(true)
        }
        .padding(16)
        .accessibilityElement(children: .combine)
    }

    @ViewBuilder
    private var results: some View {
        if search.isLooking {
            LoadingRows(3)
        } else if let found = search.results {
            if found.isEmpty {
                Text(tr("No matching address. Try the street and city.")).font(.subheadline).foregroundStyle(theme.fgMuted)
            } else {
                Rows(items: found) { address in
                    AddRow(title: address.label, detail: address.city) {
                        Task {
                            await run { try await HouseAPI.addLocation(PlacePick(placeId: address.placeId), session) }
                            if failure == nil { search.clear() }
                        }
                    }
                    .disabled(working)
                }
            }
        }
    }

    private func run(_ call: () async throws -> HouseLocations) async {
        // A preview has no server to ask.
        guard session.api != nil else { return }
        working = true
        failure = nil
        defer { working = false }
        do {
            places = try await call().data
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

private struct ContactStep: View {
    @Environment(Session.self) private var session
    let told: [String]
    let last: Bool
    let changed: (AccountData) -> Void
    @State private var name: String
    @State private var phone: String
    @State private var taken = TakenContact(.phone)

    init(account: AccountData, told: [String], last: Bool, changed: @escaping (AccountData) -> Void) {
        self.told = told
        self.last = last
        self.changed = changed
        _name = State(initialValue: account.contactName ?? "")
        _phone = State(initialValue: account.contactPhone ?? "")
    }

    private var called: String { name.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        VStack(alignment: .leading, spacing: 22) {
            if !told.contains("contact_name") {
                FilledField(tr("Your name")) {
                    TextField("", text: $name).textContentType(.name).submitLabel(.done)
                }
            }
            VStack(alignment: .leading, spacing: 8) {
                PhoneField(label: tr("Phone number"), phone: $phone, boxed: true)
                if let message = taken.message(phone) { TakenNote(message: message).padding(.horizontal, 4) }
            }
            .task(id: phone) { await taken.look(phone, session) }
            SetupFoot(step: .contact, last: last, ready: !called.isEmpty && !phone.isEmpty && taken.isReady(phone)) {
                changed(try await AccountAPI.update(AccountPatch(contactName: called, contactPhone: phone), session))
            }
        }
    }
}

// MARK: - Shared

/// Rows in one card with a line between them.
private struct Rows<Item: Identifiable, Row: View>: View {
    @Environment(\.theme) private var theme
    let items: [Item]
    @ViewBuilder let row: (Item) -> Row

    var body: some View {
        Card(padding: 0) {
            VStack(spacing: 0) {
                ForEach(items) { item in
                    if item.id != items.first?.id { Divider().overlay(theme.border).padding(.leading, 16) }
                    row(item)
                }
            }
        }
    }
}

/// Something found, added with a tap.
private struct AddRow: View {
    @Environment(\.theme) private var theme
    let title: String
    let detail: String?
    let add: () -> Void

    var body: some View {
        Button(action: add) {
            HStack(spacing: 12) {
                Image(systemName: "plus").foregroundStyle(theme.accent)
                VStack(alignment: .leading, spacing: 2) {
                    Text(title).foregroundStyle(theme.fg).multilineTextAlignment(.leading)
                    if let detail { Text(detail).font(.footnote).foregroundStyle(theme.fgMuted) }
                }
                Spacer(minLength: 0)
            }
            .padding(.horizontal, 16)
            .padding(.vertical, 12)
            .frame(minHeight: 48)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(title)
    }
}
