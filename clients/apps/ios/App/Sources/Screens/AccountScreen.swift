import DesignSystem
import SwiftUI

/// Your profile (the web's /me/account): photos, an intro line, details, email,
/// city, languages, niches, social media profiles, and a quiet way to leave.
/// Every block has a Save of its own, which appears once something in it has
/// changed (user decision 2026-12-30).
struct AccountScreen: View {
    /// The block a notice on Home leads to.
    var show: String?
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var account: AccountData?
    @State private var failure: String?

    var body: some View {
        Group {
            if let account {
                AccountForm(account: account, show: show) { self.account = $0 }
            } else if let failure {
                PageScrollView { FormMessage(failure).padding(20) }
            } else {
                PageScrollView { LoadingForm([1, 1, 3, 2]).padding(20) }
            }
        }
        .background(theme.bg)
        .navigationTitle(tr("Your profile"))
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
    }

    private func load() async {
        do {
            account = try await AccountAPI.load(session)
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

private struct AccountForm: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let account: AccountData
    let show: String?
    let changed: (AccountData) -> Void
    /// The block that lights up twice right now.
    @State private var lit: String?

    /// The line under the name; the page itself is edited on its own.
    @State private var about: AboutData?
    @State private var intro = ""
    /// What the fields of Details and You hold, by their names in the account.
    @State private var texts: [Field: String] = [:]
    @State private var newEmail = ""
    @State private var pendingEmail: String?
    @State private var code = ""
    @State private var city: AccountData.City?
    @State private var languages: [String] = []
    /// In the member's order: the first is their main niche.
    @State private var nicheIds: [Int] = []
    /// One handle per platform; empty = none.
    @State private var handles: [String: String] = [:]
    @State private var taken = TakenHandles()
    @State private var takenPhone = TakenContact(.phone)
    @State private var takenEmail = TakenContact(.email)
    @State private var saves = BlockSaves()
    /// The switch as it was just set, until the account says the same.
    @State private var isPublic: Bool?

    private enum Field: String {
        case businessName, contactName, contactPhone, name, knownAs, phone, ownName
    }

    private var isBrand: Bool { account.user.isBrand }

    var body: some View {
        ScrollViewReader { reader in
            list.task { await light(reader) }
        }
    }

    private var list: some View {
        List {
            if account.user.access == "staff" {
                // The brand's profile is its managers' (user decision 2026-12-30).
                part { youSection }
                part { emailSection }
                Text(tr("The profile of \(account.user.displayName) is looked after by its managers.")).font(.subheadline).foregroundStyle(theme.fgMuted).listRowBackground(Color.clear)
                part { leaveSection }
            } else {
            part { photoSection }
            part { introSection }
            part { detailsSection }
            if account.ownName != nil { part { youSection } }
            part { emailSection }
            if account.guestsSeeProfile != nil { part { publicSection } }
            if !isBrand {
                part { citySection }
                part { languagesSection }
            }
            part { nichesSection }
            part { socialsSection }
            part { leaveSection }
            }
        }
        .topGlass()
        .scrollContentBackground(.hidden)
        .scrollDismissesKeyboard(.interactively)
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .tint(theme.accent)
        .onAppear { if texts.isEmpty { fill() } }
        .task(id: handles) { await taken.look(handles, account, session) }
        .task(id: typed(phoneKey)) { await takenPhone.look(typed(phoneKey), saved: Self.kept(phoneKey, account), session) }
        .task(id: newEmail) { await takenEmail.look(newEmail, session) }
        .task {
            guard about == nil, let loaded = try? await AboutAPI.load(session) else { return }
            about = loaded
            intro = loaded.intro ?? ""
        }
        .sensoryFeedback(.success, trigger: saves.times)
    }

    // MARK: Sections

    private var photoSection: some View {
        Section {
            PhotosCard(account: account, changed: changed)
                .listRowInsets(EdgeInsets())
                .listRowBackground(Color.clear)
        } header: {
            header(tr("Photos"))
        } footer: {
            let max: Int = account.maxPhotos ?? 5
            Text((account.photos?.count ?? 0) > 1
                ? tr("Up to \(max). Hold a small one and drag it to change the order. The first is your main photo, shown across the app.")
                : tr("Up to \(max). Your main photo comes first on your profile and is the one shown across the app."))
        }
    }

    /// The line under the name, and the way to the About page (user decision 2026-12-26).
    private var introSection: some View {
        Section {
            if let about {
                CountedField(label: tr("One sentence under your name."), text: $intro, max: about.maxIntro)
                    .listRowBackground(theme.surface)
            }
            NavigationLink(value: AppRoute.about) { Text(tr("Edit your About page")).foregroundStyle(theme.fg) }
                .listRowBackground(theme.surface)
            SaveRow(block: "intro", saves: saves, changed: about != nil && trimmed(intro) != about?.intro ?? "") {
                let new = try await AboutAPI.save(AboutPatch(intro: trimmed(intro)), session)
                about = new
                intro = new.intro ?? ""
            }
        } header: {
            header(tr("Intro line"))
        }
    }

    private var phoneKey: Field { isBrand ? .contactPhone : .phone }
    private var isPhoneReady: Bool { takenPhone.isReady(typed(phoneKey), saved: Self.kept(phoneKey, account)) }

    private var details: [Field] { isBrand ? [.businessName, .contactName, .contactPhone] : [.name, .knownAs, .phone] }

    private var detailsSection: some View {
        Section {
            if isBrand {
                field(tr("Business name"), .businessName, content: .organizationName)
                field(account.ownName == nil ? tr("Your name") : tr("Who we reach"), .contactName, hint: tr("Name Surname"), content: .name)
                phone(.contactPhone)
            } else {
                field(tr("Name"), .name, hint: tr("Name Surname"), content: .name)
                field(tr("Known as"), .knownAs, hint: tr("Nickname"), content: .nickname)
                phone(.phone)
            }
            SaveRow(block: "details", saves: saves, changed: details.contains(where: isChanged),
                    ready: isPhoneReady && details.allSatisfy { $0 == .knownAs || !typed($0).isEmpty }) { try await saveTexts(details) }
        } header: {
            header(tr("Details"))
        } footer: {
            if !isBrand { Text(tr("Known as is optional: it is shown first, with your name below it on your profile. Your phone number is for urgent questions about a booking. Only our team sees it.")) }
        }
    }

    /// The person, beside the brand they work for (user decision 2026-12-25).
    private var youSection: some View {
        Section {
            field(tr("Your name"), .ownName, hint: tr("Name Surname"), content: .name)
            SaveRow(block: "you", saves: saves, changed: isChanged(.ownName), ready: !typed(.ownName).isEmpty) { try await saveTexts([.ownName]) }
        } header: {
            header(tr("You"))
        } footer: {
            Text(tr("Your team sees it, next to what you do."))
        }
    }

    private var emailSection: some View {
        Section {
            LabeledContent(tr("Current"), value: account.user.email)
                .listRowBackground(theme.surface)
            if let pendingEmail {
                Text(tr("We sent a code to \(pendingEmail)."))
                    .font(.subheadline)
                    .foregroundStyle(theme.fgMuted)
                    .listRowBackground(theme.surface)
                TextField(tr("6-digit code"), text: $code)
                    .keyboardType(.numberPad)
                    .textContentType(.oneTimeCode)
                    .onChange(of: code) { if code.count > 6 { code = String(code.prefix(6)) } }
                    .listRowBackground(theme.surface)
                emailButton(tr("Confirm"), ready: code.count == 6) { try await verifyEmail() }
            } else {
                TextField(tr("New email address"), text: $newEmail)
                    .keyboardType(.emailAddress)
                    .textContentType(.emailAddress)
                    .textInputAutocapitalization(.never)
                    .autocorrectionDisabled()
                    .listRowBackground(theme.surface)
                if let message = takenEmail.message(newEmail) { TakenNote(message: message).listRowBackground(theme.surface) }
                if !newEmail.isEmpty {
                    emailButton(tr("Send code"), ready: newEmail.contains("@") && takenEmail.isReady(newEmail)) {
                        pendingEmail = try await AccountAPI.requestEmail(trimmed(newEmail), session)
                    }
                }
            }
            if let failure = saves.failures["email"] {
                Text(failure).font(.footnote).foregroundStyle(theme.negative).listRowBackground(theme.surface)
            }
        } header: {
            header(tr("Email"))
        }
    }

    /// A switch saves at once (user decision 2026-12-31).
    private var publicSection: some View {
        Section {
            Toggle(isOn: Binding(get: { isPublic ?? account.guestsSeeProfile ?? true }, set: { on in Task { await makePublic(on) } })) {
                VStack(alignment: .leading, spacing: 2) {
                    Text(tr("Public profile"))
                    Text(tr("Visitors who aren’t logged in see it, too. Members and brands always do."))
                        .font(.footnote)
                        .foregroundStyle(theme.fgMuted)
                }
            }
            .tint(theme.switchOn)
            .listRowBackground(theme.surface)
            if let failure = saves.failures["public"] {
                Text(failure).font(.footnote).foregroundStyle(theme.negative).listRowBackground(theme.surface)
            }
        }
    }

    private func makePublic(_ on: Bool) async {
        isPublic = on
        await saves.run("public", session) {
            changed(try await AccountAPI.update(AccountPatch(guestsSeeProfile: on), session))
        }
        isPublic = nil
    }

    private func emailButton(_ title: String, ready: Bool, _ work: @escaping @MainActor () async throws -> Void) -> some View {
        Button(title) { Task { await saves.run("email", session, work) } }
            .buttonStyle(.primaryCompact)
            .disabled(!ready || saves.busy != nil)
            .padding(.vertical, 4)
            .listRowBackground(theme.surface)
    }

    private var citySection: some View {
        Section {
            CityField(city: $city).id("city").listRowBackground(surface("city"))
            SaveRow(block: "city", saves: saves, changed: city?.id != account.cities.first?.id, ready: city != nil) {
                guard let city else { return }
                apply(try await AccountAPI.cities([city.id], session))
            }
        } header: {
            header(tr("City"))
        } footer: {
            Text(tr("Where you live. Discover uses it when location is off."))
        }
    }

    private var languagesSection: some View {
        let max: Int = account.maxLanguages ?? 8
        return Section {
            LanguagePicker(languages: account.languages ?? [], max: max, chosen: $languages)
                .id("languages")
                .padding(.vertical, 4)
                .listRowBackground(surface("languages"))
            SaveRow(block: "languages", saves: saves, changed: languages != account.languageCodes ?? [], ready: !languages.isEmpty) {
                apply(try await AccountAPI.languages(languages, session))
            }
        } header: {
            header(tr("Languages"))
        } footer: {
            Text(tr("Up to \(max) languages you create in. Brands look for them."))
        }
    }

    private var nichesSection: some View {
        Section {
            NichePicker(niches: account.niches.map { .init(id: $0.id, name: $0.name) }, max: account.maxNiches, chosen: $nicheIds)
                .id("niches")
                .padding(.vertical, 4)
                .listRowBackground(surface("niches"))
                .listRowInsets(EdgeInsets(top: 12, leading: 16, bottom: 12, trailing: 16))
            SaveRow(block: "niches", saves: saves, changed: nicheIds != account.nicheIds, ready: isBrand || !nicheIds.isEmpty) {
                apply(try await AccountAPI.niches(nicheIds, session))
            }
        } header: {
            header(tr("Niches"))
        } footer: {
            Text(isBrand ? tr("Up to \(account.maxNiches) that fit your brand. They stand on your profile.") : tr("Up to \(account.maxNiches) things you create about. Invitations are matched on them."))
        }
    }

    private var socialsSection: some View {
        Section {
            // Their ids are the platforms' names.
            ForEach(account.platforms, id: \.self) { key in
                SocialField(platform: key, handle: Binding(get: { handles[key] ?? "" }, set: { handles[key] = $0 }))
                    .listRowBackground(surface("socials"))
                if let message = taken.message(key, handles[key] ?? "") { TakenNote(message: message).listRowBackground(surface("socials")) }
            }
            SaveRow(block: "socials", saves: saves, changed: account.platforms.contains { (handles[$0] ?? "") != savedHandle($0) }, ready: taken.isReady(handles)) {
                apply(try await AccountAPI.socials(account.socialItems(handles), session))
            }
        } header: {
            header(tr("Social media profiles"))
        } footer: {
            Text(isBrand ? tr("Optional. They stand on your profile as links.") : tr("We count your followers on each platform ourselves. Your audience decides which invitations you’re eligible for."))
        }
    }

    /// Small and quiet (user decision 2026-12-18): leads to Pause or Cancel my card.
    private var leaveSection: some View {
        Section {
            LeaveLink(title: account.user.isInTeam ? tr("Leave the team") : tr("Leave {app}"))
                .listRowBackground(Color.clear)
        }
    }

    // MARK: Pieces

    private func surface(_ block: String) -> Color { lit == block ? theme.noticeSoft : theme.surface }

    /// Scrolls to the block somebody was sent to, which then lights up twice (user decision 2026-12-30).
    private func light(_ reader: ScrollViewProxy) async {
        guard let show else { return }
        try? await Task.sleep(for: .milliseconds(450))
        guard !Task.isCancelled else { return }
        withAnimation { reader.scrollTo(show == "socials" ? account.platforms.first ?? show : show, anchor: .center) }
        for on in [true, false, true, false] {
            try? await Task.sleep(for: .milliseconds(450))
            withAnimation(.easeInOut(duration: 0.35)) { lit = on ? show : nil }
        }
    }

    private func header(_ text: String) -> some View {
        Text(text).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
    }

    private func text(_ key: Field) -> Binding<String> {
        Binding(get: { texts[key] ?? "" }, set: { texts[key] = $0 })
    }

    /// A Settings-style row: the label on the left, the value typed on the right.
    private func field(_ label: String, _ key: Field, hint: String? = nil, content: UITextContentType) -> some View {
        HStack(spacing: 10) {
            Text(label)
            TextField(hint ?? label, text: text(key))
                .multilineTextAlignment(.trailing)
                .textContentType(content)
                .submitLabel(.done)
                .foregroundStyle(theme.fg)
                .accessibilityLabel(label)
        }
        .listRowBackground(theme.surface)
    }

    @ViewBuilder
    private func phone(_ key: Field) -> some View {
        PhoneField(label: tr("Phone number"), phone: text(key)).listRowBackground(theme.surface)
        if let message = takenPhone.message(typed(key)) { TakenNote(message: message).listRowBackground(theme.surface) }
    }

    // MARK: What is there, and what is saved

    private func trimmed(_ text: String) -> String { text.trimmingCharacters(in: .whitespacesAndNewlines) }

    private func typed(_ key: Field) -> String {
        let value = trimmed(texts[key] ?? "")
        return key == .phone || key == .contactPhone ? value.replacingOccurrences(of: " ", with: "") : value
    }

    private func isChanged(_ key: Field) -> Bool { typed(key) != Self.kept(key, account) }

    private func savedHandle(_ platform: String) -> String { account.socials.first { $0.platform == platform }?.username ?? "" }

    /// What each field holds in the account.
    private static func kept(_ key: Field, _ a: AccountData) -> String {
        switch key {
        case .businessName: return a.businessName ?? ""
        case .contactName: return a.contactName ?? ""
        case .contactPhone: return a.contactPhone ?? ""
        case .name: return a.user.name
        case .knownAs: return a.knownAs ?? ""
        case .phone: return a.phone ?? ""
        case .ownName: return a.ownName ?? ""
        }
    }

    private func fill() {
        for key in [Field.businessName, .contactName, .contactPhone, .name, .knownAs, .phone, .ownName] { texts[key] = Self.kept(key, account) }
        pendingEmail = account.pendingEmail
        city = account.cities.first
        languages = account.languageCodes ?? []
        nicheIds = account.nicheIds
        handles = Dictionary(account.socials.map { ($0.platform, $0.username) }, uniquingKeysWith: { first, _ in first })
    }

    private func saveTexts(_ keys: [Field]) async throws {
        var patch = AccountPatch()
        for key in keys where isChanged(key) {
            let value = typed(key)
            switch key {
            case .businessName: patch.businessName = value
            case .contactName: patch.contactName = value
            case .contactPhone: patch.contactPhone = value
            case .name: patch.name = value
            case .knownAs: patch.knownAs = value
            case .phone: patch.phone = value
            case .ownName: patch.ownName = value
            }
        }
        let new = try await AccountAPI.update(patch, session)
        changed(new)
        for key in keys { texts[key] = Self.kept(key, new) }
    }

    /// A block's answer: what it holds now is as the server has written it.
    private func apply(_ new: AccountData) {
        if city?.id == new.cities.first?.id { city = new.cities.first }
        for item in new.socials where trimmed(handles[item.platform] ?? "").lowercased() == item.username.lowercased() { handles[item.platform] = item.username }
        changed(new)
    }

    private func verifyEmail() async throws {
        let new = try await AccountAPI.verifyEmail(code, session)
        pendingEmail = nil
        code = ""
        newEmail = ""
        changed(new)
    }
}

/// To Pause or Cancel my card: in the middle, with its arrow. A plain button, or
/// the list would put a second arrow at its end.
private struct LeaveLink: View {
    @Environment(\.openRoute) private var openRoute
    let title: String

    var body: some View {
        Button { openRoute(.leave) } label: { QuietLabel(title) }.buttonStyle(.plain)
    }
}
