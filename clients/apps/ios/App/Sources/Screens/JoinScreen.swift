import DesignSystem
import SwiftUI

/// From the login: a card to activate, or the way to become a member (user decision 2026-12-30).
struct AccessScreen: View {
    @Environment(\.theme) private var theme
    let open: (AuthRoute) -> Void
    let toLogin: () -> Void

    var body: some View {
        AuthPage(title: tr("Request access"), subtitle: "") {
            VStack(alignment: .leading, spacing: 28) {
                words(tr("Received a welcome email?"), tr("Your card number is in it."))
                Button(tr("Activate your card")) { open(.activate) }.buttonStyle(.primary)
                Divider().overlay(theme.border)
                words(tr("Request membership"), tr("Tell us about yourself. We look at every request."))
                VStack(spacing: 12) {
                    Button(tr("I’m a creator")) { open(.creator) }.buttonStyle(.secondary)
                    Button(tr("I represent a brand")) { open(.brand) }.buttonStyle(.secondary)
                }
                AlreadyMember(toLogin: toLogin)
            }
        }
    }

    private func words(_ title: String, _ line: String) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(title).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
            Text(line).foregroundStyle(theme.fgMuted)
        }
    }
}

private struct AlreadyMember: View {
    @Environment(\.theme) private var theme
    let toLogin: () -> Void

    var body: some View {
        HStack(spacing: 6) {
            Text(tr("Already a member?")).foregroundStyle(theme.fgMuted)
            Button(tr("Log in"), action: toLogin).foregroundStyle(theme.accent)
        }
        .font(.subheadline)
        .frame(minHeight: 44)
    }
}

/// Asking to join, then the emailed code, which opens the account (the web's `JoinScreen`).
struct JoinScreen: View {
    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme
    let isBrand: Bool
    let toLogin: () -> Void

    @State private var options: JoinOptions?
    @State private var failure: String?
    @State private var working = false
    /// Where the code went; the form stays as it was behind it.
    @State private var sentTo: String?
    @State private var creator = CreatorDraft()
    @State private var brand = BrandDraft()
    @State private var code = ""
    @State private var shakes = 0

    var body: some View {
        AuthPage(title: isBrand ? tr("Request brand access") : tr("Request membership"), subtitle: subtitle) {
            VStack(alignment: .leading, spacing: 28) {
                if let sentTo {
                    part { codeStep(sentTo) }
                } else if let options {
                    if isBrand { part { brandForm(options) } } else { part { creatorForm(options) } }
                    AlreadyMember(toLogin: toLogin)
                } else if let failure {
                    FormMessage(failure)
                } else {
                    LoadingForm([1, 1, 2])
                }
            }
        }
        .task {
            guard options == nil else { return }
            do { options = try await JoinAPI.options(session) } catch { failure = error.localizedDescription }
        }
        .onAppear { session.loginError = nil }
    }

    private var subtitle: String {
        if sentTo != nil { return "" }
        return isBrand
            ? tr("{app} is a private club. Tell us where to find your brand and we will review your request by hand.")
            : tr("{app} is a private club. Tell us where you create and we will review your request by hand.")
    }

    @ViewBuilder
    private func creatorForm(_ options: JoinOptions) -> some View {
        CreatorFields(options: options, draft: $creator, asksEmail: true)
        foot(ready: creator.isReady(options)) {
            try await JoinAPI.ask(creator.request(email: creator.email), session)
            sentTo = trim(creator.email)
        }
    }

    @ViewBuilder
    private func brandForm(_ options: JoinOptions) -> some View {
        BrandFields(options: options, draft: $brand, asksEmail: true)
        foot(ready: brand.isReady(options)) {
            try await JoinAPI.ask(brand.request(email: brand.email), session)
            sentTo = trim(brand.email)
        }
    }

    @ViewBuilder
    private func foot(ready: Bool, _ send: @escaping @MainActor () async throws -> Void) -> some View {
        VStack(alignment: .leading, spacing: 16) {
            if let failure { FormMessage(failure) }
            PrivacyNote()
            Button { Task { await run(send) } } label: {
                if working { ProgressView().tint(theme.actionFg) } else { Text(tr("Submit request")) }
            }
            .buttonStyle(.primary)
            .disabled(working || !ready)
        }
    }

    @ViewBuilder
    private func codeStep(_ email: String) -> some View {
        Text(tr("We sent a 6-digit code to \(email). Enter it to go on.")).foregroundStyle(theme.fgMuted)
        CodeField(code: $code, shakes: shakes, disabled: session.isWorking) { typed in
            Task {
                if await !session.confirmJoin(email: email, code: typed) {
                    code = ""
                    shakes += 1
                }
            }
        }
        if let error = session.loginError ?? failure { FormMessage(error) }
        if session.isWorking {
            Text(tr("Opening your account")).font(.subheadline).foregroundStyle(theme.accent).frame(maxWidth: .infinity)
        } else {
            Button(tr("Send a new code")) { Task { await run(again) } }
                .font(.subheadline).foregroundStyle(theme.accent).frame(maxWidth: .infinity, minHeight: 44).disabled(working)
        }
        Button(tr("Change details")) {
            session.loginError = nil
            sentTo = nil
        }
        .buttonStyle(.secondary)
    }

    private func again() async throws {
        code = ""
        session.loginError = nil
        if isBrand {
            try await JoinAPI.ask(brand.request(email: brand.email), session)
        } else {
            try await JoinAPI.ask(creator.request(email: creator.email), session)
        }
    }

    private func run(_ work: @MainActor () async throws -> Void) async {
        working = true
        failure = nil
        defer { working = false }
        do { try await work() } catch { failure = error.localizedDescription }
    }
}

/// Somebody we could not take asks again, with what they said the last time filled in.
struct AskAgainSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let isBrand: Bool
    @State private var options: JoinOptions?
    @State private var draft = CreatorDraft()
    @State private var brand = BrandDraft()
    @State private var working = false
    @State private var failure: String?

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 24) {
                    Text(tr("This is what you told us the last time. Change whatever is different now.")).foregroundStyle(theme.fgMuted)
                    if let options {
                        if isBrand {
                            part { BrandFields(options: options, draft: $brand, asksEmail: false) }
                        } else {
                            part { CreatorFields(options: options, draft: $draft, asksEmail: false) }
                        }
                        if let failure { FormMessage(failure) }
                        Button { Task { await send() } } label: {
                            if working { ProgressView().tint(theme.actionFg) } else { Text(tr("Submit request")) }
                        }
                        .buttonStyle(.primary)
                        .disabled(working || !(isBrand ? brand.isReady(options, email: false) : draft.isReady(options, email: false)))
                    } else if let failure {
                        FormMessage(failure)
                    } else {
                        LoadingForm([1, 1, 2])
                    }
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(tr("Ask again"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Not now")) { dismiss() } } }
        }
        .task { await load() }
    }

    private func load() async {
        guard options == nil else { return }
        do {
            let known = try await JoinAPI.options(session)
            let last = try await JoinAPI.last(session)
            if isBrand { brand = BrandDraft(last, known) } else { draft = CreatorDraft(last, known) }
            options = known
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func send() async {
        working = true
        failure = nil
        defer { working = false }
        do {
            let me: Me
            if isBrand {
                me = try await JoinAPI.askAgain(brand.request(email: nil), session)
            } else {
                me = try await JoinAPI.askAgain(draft.request(email: nil), session)
            }
            dismiss()
            session.update(me)
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

private func trim(_ text: String) -> String { text.trimmingCharacters(in: .whitespacesAndNewlines) }

/// A handle for each platform that has one.
private func socials(_ handles: [String: String]) -> [JoinSocial] {
    Platform.all.compactMap { key in
        let handle = trim(handles[key] ?? "")
        return handle.isEmpty ? nil : JoinSocial(platform: key, username: handle)
    }
}

extension LastRequest {
    /// Their city, if it is still in one of the countries of the form.
    fileprivate func place(_ options: JoinOptions) -> (country: String, city: AccountData.City)? {
        guard let city, let code = city.countryCode, options.countries.contains(where: { $0.code == code }) else { return nil }
        return (code, AccountData.City(id: city.id, name: city.name, country: nil))
    }

    fileprivate var handles: [String: String] {
        Dictionary(socials.map { ($0.platform, $0.username) }, uniquingKeysWith: { first, _ in first })
    }
}

struct BrandDraft {
    var name = ""
    var business = ""
    var email = ""
    var country = ""
    var city: AccountData.City?
    var handles: [String: String] = [:]

    init() {}

    init(_ last: LastRequest, _ options: JoinOptions) {
        name = last.name
        business = last.businessName ?? ""
        if let place = last.place(options) {
            country = place.country
            city = place.city
        }
        handles = last.handles
    }

    func isReady(_ options: JoinOptions, email asksEmail: Bool = true) -> Bool {
        guard trim(name).count > 1, trim(business).count > 1, city != nil else { return false }
        return socials(handles).count >= options.minPlatformsBrand && (!asksEmail || email.contains("@"))
    }

    func request(email: String?) -> BrandRequest {
        BrandRequest(businessName: trim(business), name: trim(name), email: email.map(trim), cityId: city?.id ?? 0, socials: socials(handles))
    }
}

struct CreatorDraft {
    var name = ""
    var email = ""
    var country = ""
    var city: AccountData.City?
    var born: Date?
    /// One handle per platform; empty = none.
    var handles: [String: String] = [:]
    var languages: [String] = []
    var niches: [Int] = []

    init() {}

    init(_ last: LastRequest, _ options: JoinOptions) {
        name = last.name
        born = last.bornOn.flatMap { BirthdayField.format.date(from: $0) }
        if let place = last.place(options) {
            country = place.country
            city = place.city
        }
        handles = last.handles
        languages = last.languages
        niches = last.nicheIds
    }

    func isReady(_ options: JoinOptions, email asksEmail: Bool = true) -> Bool {
        guard trim(name).count > 1, city != nil, born != nil, !languages.isEmpty, !niches.isEmpty else { return false }
        return socials(handles).count >= options.minPlatforms && (!asksEmail || email.contains("@"))
    }

    func request(email: String?) -> CreatorRequest {
        CreatorRequest(name: trim(name), email: email.map(trim), cityId: city?.id ?? 0, bornOn: born.map { BirthdayField.format.string(from: $0) } ?? "",
                       socials: socials(handles), nicheIds: niches, languages: languages)
    }
}

private struct CreatorFields: View {
    @Environment(\.theme) private var theme
    let options: JoinOptions
    @Binding var draft: CreatorDraft
    let asksEmail: Bool

    var body: some View {
        VStack(alignment: .leading, spacing: 24) {
            part { about }
            part { accounts }
            part { matters }
        }
    }

    private var about: some View {
        VStack(alignment: .leading, spacing: 20) {
            JoinText(tr("Your name"), $draft.name, content: .name)
            if asksEmail { JoinText(tr("Email"), $draft.email, content: .emailAddress) }
            CountryAndCity(countries: options.countries, country: $draft.country, city: $draft.city)
            VStack(alignment: .leading, spacing: 8) {
                BirthdayField(day: $draft.born)
                Text(tr("Members are 18 or older. Only our team sees it.")).font(.footnote).foregroundStyle(theme.fgMuted)
            }
        }
    }

    private var accounts: some View {
        ProfilesField(options.platforms, hint: tr("At least \(options.minPlatforms). We count your followers ourselves."), handles: $draft.handles)
    }

    private var matters: some View {
        VStack(alignment: .leading, spacing: 24) {
            FormGroup(tr("Languages you create in")) {
                LanguagePicker(languages: options.languages, max: options.maxLanguages, chosen: $draft.languages)
            }
            FormGroup(tr("Niches"), hint: tr("Up to \(options.maxNiches). The first you pick is your main one. Invitations are matched on them.")) {
                NichePicker(niches: options.niches.map { .init(id: $0.id, name: $0.name) }, max: options.maxNiches, chosen: $draft.niches)
            }
        }
    }
}

/// What we ask a brand: who asks, for which business, and where we can see it. Everything else
/// belongs to the first setup.
private struct BrandFields: View {
    let options: JoinOptions
    @Binding var draft: BrandDraft
    let asksEmail: Bool

    var body: some View {
        VStack(alignment: .leading, spacing: 24) {
            part { about }
            part { accounts }
        }
    }

    private var about: some View {
        VStack(alignment: .leading, spacing: 20) {
            JoinText(tr("Your name"), $draft.name, content: .name)
            JoinText(tr("Business name"), $draft.business, content: .organizationName)
            if asksEmail { JoinText(tr("Email"), $draft.email, content: .emailAddress) }
            CountryAndCity(countries: options.countries, country: $draft.country, city: $draft.city)
        }
    }

    private var accounts: some View {
        ProfilesField(options.platforms, hint: tr("At least \(options.minPlatformsBrand). Where we can see your brand. They appear on your profile, too."), handles: $draft.handles)
    }
}

/// Where somebody can be seen, a field for every platform.
private struct ProfilesField: View {
    @Environment(\.theme) private var theme
    let platforms: [String]
    let hint: String
    @Binding var handles: [String: String]

    init(_ platforms: [String], hint: String, handles: Binding<[String: String]>) {
        self.platforms = platforms
        self.hint = hint
        _handles = handles
    }

    var body: some View {
        FormGroup(tr("Social media profiles"), hint: hint) {
            VStack(spacing: 0) {
                ForEach(platforms, id: \.self) { key in
                    if key != platforms.first { Divider().overlay(theme.border) }
                    SocialField(platform: key, handle: Binding(get: { handles[key] ?? "" }, set: { handles[key] = $0 }))
                        .frame(minHeight: 52)
                        .padding(.horizontal, 16)
                }
            }
            .background(theme.surface, in: TokenShape(theme.radius.lg))
        }
    }
}

/// The country, then a city of that country from the list (user decision 2026-12-30).
private struct CountryAndCity: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let countries: [JoinOptions.Country]
    @Binding var country: String
    @Binding var city: AccountData.City?

    var body: some View {
        VStack(alignment: .leading, spacing: 20) {
            VStack(alignment: .leading, spacing: 12) {
                Text(tr("Country")).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                FlowLayout(spacing: 8) {
                    ForEach(countries) { one in
                        ChoicePill(one.name, on: country == one.code) {
                            guard country != one.code else { return }
                            country = one.code
                            city = nil
                        }
                    }
                }
            }
            CityField(city: $city, boxed: true, find: { [country] q in await JoinAPI.cities(country, q, session) })
                .id(country)
        }
        .onAppear { if country.isEmpty { country = countries.first?.code ?? "" } }
    }
}

private struct JoinText: View {
    let label: String
    @Binding var text: String
    let content: UITextContentType

    init(_ label: String, _ text: Binding<String>, content: UITextContentType) {
        self.label = label
        _text = text
        self.content = content
    }

    var body: some View {
        FilledField(label) {
            TextField("", text: $text)
                .textContentType(content)
                .keyboardType(content == .emailAddress ? .emailAddress : .default)
                .textInputAutocapitalization(content == .emailAddress ? .never : .words)
                .autocorrectionDisabled()
                .submitLabel(.done)
                .accessibilityLabel(label)
        }
    }
}

/// The day somebody was born, on the phone's own wheel; nothing until they have chosen.
struct BirthdayField: View {
    @Environment(\.theme) private var theme
    @Binding var day: Date?

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            HStack {
                Text(tr("Date of birth")).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                Spacer(minLength: 8)
                if let day { Text(BookingText.numbers(day)).font(.subheadline).monospacedDigit().foregroundStyle(theme.fg) }
            }
            Card(padding: 8) {
                DatePicker(tr("Date of birth"), selection: Binding(get: { day ?? Self.start }, set: { day = $0 }), in: Self.first ... Date(), displayedComponents: .date)
                    .datePickerStyle(.wheel)
                    .labelsHidden()
                    .environment(\.locale, Locale(identifier: "en_GB"))
                    .frame(maxWidth: .infinity)
            }
        }
    }

    /// The server's "1996-04-12", whatever calendar the phone shows.
    static let format: DateFormatter = {
        let format = DateFormatter()
        format.calendar = Calendar(identifier: .gregorian)
        format.locale = Locale(identifier: "en_US_POSIX")
        format.dateFormat = "yyyy-MM-dd"
        return format
    }()

    private static let start = format.date(from: "2000-01-01") ?? Date()
    private static let first = format.date(from: "1900-01-02") ?? .distantPast
}

/// Below a form that takes somebody's details.
private struct PrivacyNote: View {
    @Environment(\.theme) private var theme

    var body: some View {
        if let url = AppConfig.page("privacy") {
            Text((try? AttributedString(markdown: tr("Our [Privacy policy](\(url.absoluteString)) explains what we do with your details."))) ?? AttributedString(tr("Privacy policy")))
                .font(.footnote)
                .foregroundStyle(theme.fgMuted)
                .tint(theme.accent)
        }
    }
}
