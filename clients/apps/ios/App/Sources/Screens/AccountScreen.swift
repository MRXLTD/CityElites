import DesignSystem
import SwiftUI

/// Account (the web's /me/account): photo, details, email, social
/// accounts, cities, niches and account deletion, as an inset grouped list.
struct AccountScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var account: AccountData?
    @State private var failure: String?

    var body: some View {
        Group {
            if let account {
                AccountForm(account: account) { self.account = $0 }
            } else if let failure {
                PageScrollView { FormMessage(failure).padding(20) }
            } else {
                ProgressView().frame(maxWidth: .infinity, maxHeight: .infinity)
            }
        }
        .background(theme.bg)
        .navigationTitle("Your profile")
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
        .followsProof($account)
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
    let changed: (AccountData) -> Void

    // Details
    @State private var name = ""
    @State private var knownAs = ""
    @State private var phone = ""
    @State private var businessName = ""
    @State private var contactName = ""
    @State private var contactPhone = ""
    @State private var ownName = ""
    // Email
    @State private var newEmail = ""
    @State private var pendingEmail: String?
    @State private var code = ""
    // Photo: chosen, then framed.
    @State private var picked: PickedPhoto?
    // Socials: one handle per platform; empty = removed.
    @State private var handles: [String: String] = [:]
    // Cities and niches
    @State private var cities: [AccountData.City] = []
    @State private var cityQuery = ""
    @State private var cityResults: [AccountData.City] = []
    /// In the member's order: the first is their main niche.
    @State private var nicheIds: [Int] = []

    @State private var busy: String?
    @State private var errors: [String: String] = [:]
    @State private var photoFailure: String?
    @State private var saved: String?
    @FocusState private var focus: Field?

    /// What saves itself as soon as it is left (user decision 2026-12-25).
    private enum Field: String, CaseIterable {
        case businessName, contactName, contactPhone, name, knownAs, phone, ownName
    }

    private var isBrand: Bool { account.user.isBrand }

    var body: some View {
        List {
            photoSection
            detailsSection
            if account.ownName != nil { youSection }
            emailSection
            if !isBrand {
                socialsSection
                proofSection
                citiesSection
                nichesSection
            }
            leaveSection
        }
        .topGlass()
        .scrollContentBackground(.hidden)
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .tint(theme.accent)
        .onAppear { fill(account) }
        .framesProfilePhoto($picked) { jpeg in Task { await run("photo") { try await AccountAPI.photo(jpeg, session) } } }
        .task(id: cityQuery) { await searchCities() }
        .sensoryFeedback(.success, trigger: saved) { _, now in now != nil }
        .onChange(of: focus) { Task { await saveFields() } }
        // Another country, chosen without touching the number.
        .onChange(of: phone + contactPhone) { if focus == nil { Task { await saveFields() } } }
        .onChange(of: nicheIds) { Task { await saveNiches() } }
        .onDisappear { Task { await saveFields() } }
        .task(id: saved) {
            guard saved != nil, (try? await Task.sleep(for: .seconds(2.5))) != nil else { return }
            saved = nil
        }
    }

    // MARK: Sections

    private var photoSection: some View {
        Section {
            HStack(spacing: 16) {
                Avatar(name: account.user.displayName, imageURL: account.user.imageURL, size: 72, elite: account.user.elite == true)
                PhotoChooser(picked: $picked, failure: $photoFailure) {
                    Label(busy == "photo" ? "Uploading" : "Change photo", systemImage: "plus")
                }
                .buttonStyle(.secondary)
                .disabled(busy != nil)
            }
            .padding(.vertical, 6)
            .listRowBackground(theme.surface)
            if let photoFailure { problem(photoFailure) }
            message("photo")
        } header: {
            header("Profile picture")
        } footer: {
            Text("Shown to brands and creators across the app.")
        }
    }

    private var detailsSection: some View {
        Section {
            if isBrand {
                field("Business name", $businessName, .businessName, content: .organizationName)
                field("Contact person", $contactName, .contactName, content: .name)
                phoneRow("Contact phone", $contactPhone, .contactPhone)
            } else {
                field("Name", $name, .name, content: .name)
                field("Known as", $knownAs, .knownAs, content: .nickname)
                phoneRow("Phone number", $phone, .phone)
            }
        } header: {
            header("Details")
        } footer: {
            if !isBrand { Text("Known as is optional: it is shown first, with your name below it on your profile. Your phone number is for urgent questions about a booking. Only our team sees it.") }
        }
    }

    /// The person, beside the brand they work for (user decision 2026-12-25).
    private var youSection: some View {
        Section {
            field("Your name", $ownName, .ownName, content: .name)
        } header: {
            header("You")
        } footer: {
            Text("Your team sees it, next to what you do.")
        }
    }

    private var emailSection: some View {
        Section {
            LabeledContent("Current", value: account.user.email)
                .listRowBackground(theme.surface)
            if let pendingEmail {
                Text("We sent a code to \(pendingEmail).")
                    .font(.subheadline)
                    .foregroundStyle(theme.fgMuted)
                    .listRowBackground(theme.surface)
                TextField("6-digit code", text: $code)
                    .keyboardType(.numberPad)
                    .textContentType(.oneTimeCode)
                    .onChange(of: code) { if code.count > 6 { code = String(code.prefix(6)) } }
                    .listRowBackground(theme.surface)
                saveButton("email", title: "Confirm", disabled: code.count != 6) { await verifyEmail() }
            } else {
                TextField("New email address", text: $newEmail)
                    .keyboardType(.emailAddress)
                    .textContentType(.emailAddress)
                    .textInputAutocapitalization(.never)
                    .autocorrectionDisabled()
                    .listRowBackground(theme.surface)
                saveButton("email", title: "Send code", disabled: !newEmail.contains("@")) { await requestEmail() }
            }
            message("email")
        } header: {
            header("Email")
        }
    }

    /// One block of fields, no tabs (user decision 2026-12-18).
    private var socialsSection: some View {
        Section {
            ForEach(account.platforms, id: \.self) { key in
                HandleRow(platform: key, handle: handle(key), saved: account.socials.first { $0.platform == key }?.username ?? "", busy: busy != nil) {
                    Task { await saveSocials() }
                }
                .listRowBackground(theme.surface)
            }
            message("socials")
        } header: {
            header("Social accounts")
        } footer: {
            Text("We count your followers on each platform ourselves. Your audience decides which invitations you’re eligible for.")
        }
    }

    private func handle(_ key: String) -> Binding<String> {
        Binding(get: { handles[key] ?? "" }, set: { handles[key] = $0 })
    }

    /// While an account is still without its tick (user decision 2026-12-25).
    @ViewBuilder
    private var proofSection: some View {
        if let code = account.proofCode, account.socials.contains(where: { !$0.isTheirs }) {
            Section {
                ProofHead(code: code, more: true).padding(.vertical, 4).listRowBackground(theme.surface)
                ForEach(account.socials, id: \.platform) { social in
                    ProofRow(social: social, busy: busy != nil) {
                        Task { await run("proof") { try await AccountAPI.prove(social.platform, session) } }
                    }
                    .listRowBackground(theme.surface)
                }
                message("proof")
            }
        }
    }

    private var citiesSection: some View {
        Section {
            if cities.isEmpty {
                Text("No cities yet. Add at least one.")
                    .foregroundStyle(theme.fgMuted)
                    .listRowBackground(theme.surface)
            }
            ForEach(Array(cities.enumerated()), id: \.element.id) { index, city in
                HStack {
                    Text(city.label)
                    Spacer()
                    if index == 0 {
                        Pill("Home", tone: .accent)
                    } else {
                        Button("Make home") { makeHome(index) }
                            .font(.footnote)
                            .accessibilityLabel("Make \(city.name) your home city")
                    }
                }
                .listRowBackground(theme.surface)
                .swipeActions {
                    Button("Remove", role: .destructive) { cities.remove(at: index); Task { await saveCities() } }
                }
            }
            if cities.count < account.maxCities {
                TextField("Add a city", text: $cityQuery)
                    .textInputAutocapitalization(.words)
                    .autocorrectionDisabled()
                    .listRowBackground(theme.surface)
                ForEach(cityResults.filter { r in !cities.contains { $0.id == r.id } }) { result in
                    Button {
                        cities.append(result)
                        cityQuery = ""
                        Task { await saveCities() }
                    } label: {
                        Label(result.label, systemImage: "plus.circle")
                    }
                    .listRowBackground(theme.surface)
                }
                if cityQuery.count >= 2, cityResults.isEmpty, busy != "cities" {
                    Text("No city by that name.").foregroundStyle(theme.fgMuted).listRowBackground(theme.surface)
                }
            } else {
                Text("You have \(account.maxCities) cities. Remove one to add another.")
                    .font(.footnote)
                    .foregroundStyle(theme.fgMuted)
                    .listRowBackground(theme.surface)
            }
            message("cities")
        } header: {
            header("Cities")
        } footer: {
            Text("Up to \(account.maxCities) cities where you create. The first is home: Discover uses it when location is off. Swipe a city to remove it.")
        }
    }

    private var nichesSection: some View {
        Section {
            NichePicker(niches: account.niches.map { .init(id: $0.id, name: $0.name) }, max: account.maxNiches, chosen: $nicheIds)
            .padding(.vertical, 4)
            .listRowBackground(theme.surface)
            .listRowInsets(EdgeInsets(top: 12, leading: 16, bottom: 12, trailing: 16))
            message("niches")
        } header: {
            HStack {
                header("Niches")
                Spacer()
                savedMark("niches")
            }
        } footer: {
            Text("Up to \(account.maxNiches) things you create about. Invitations are matched on them.")
        }
    }

    /// Small and quiet (user decision 2026-12-18): leads to Pause or Cancel my card.
    private var leaveSection: some View {
        Section {
            NavigationLink(value: AppRoute.leave) {
                Text(account.user.isInTeam ? "Leave the team" : "Leave \(AppConfig.displayName)")
                    .font(.footnote)
                    .foregroundStyle(theme.fgMuted)
            }
            .listRowBackground(Color.clear)
        }
    }

    // MARK: Pieces

    private func header(_ text: String) -> some View {
        Text(text).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
    }

    /// A Settings-style row: the label on the left, the value typed on the right.
    /// It saves itself when it is left, and says so for a moment.
    @ViewBuilder
    private func field(_ label: String, _ text: Binding<String>, _ key: Field, content: UITextContentType) -> some View {
        HStack(spacing: 10) {
            Text(label)
            savedMark(key.rawValue)
            TextField(label, text: text)
                .multilineTextAlignment(.trailing)
                .textContentType(content)
                .submitLabel(.done)
                .focused($focus, equals: key)
                .foregroundStyle(theme.fg)
        }
        .listRowBackground(theme.surface)
        message(key.rawValue)
    }

    @ViewBuilder
    private func phoneRow(_ label: String, _ phone: Binding<String>, _ key: Field) -> some View {
        PhoneField(label: label, phone: phone)
            .focused($focus, equals: key)
            .listRowBackground(theme.surface)
        if saved == key.rawValue { savedMark(key.rawValue).listRowBackground(theme.surface) }
        message(key.rawValue)
    }

    @ViewBuilder
    private func savedMark(_ key: String) -> some View {
        if saved == key {
            Text("Saved")
                .font(.footnote)
                .foregroundStyle(theme.accent)
                .transition(.opacity)
                .accessibilityAddTraits(.updatesFrequently)
        }
    }

    private func saveButton(_ key: String, title: String = "Save", disabled: Bool = false, action: @escaping () async -> Void) -> some View {
        Button {
            Task { await action() }
        } label: {
            HStack {
                Text(busy == key ? "Saving" : (saved == key ? "Saved" : title))
                    .foregroundStyle(disabled || busy != nil ? theme.fgSubtle : theme.accent)
                Spacer()
                if busy == key { ProgressView() } else if saved == key { Image(systemName: "checkmark") }
            }
        }
        .disabled(disabled || busy != nil)
        .listRowBackground(theme.surface)
    }

    @ViewBuilder
    private func message(_ key: String) -> some View {
        if let text = errors[key] { problem(text) }
    }

    private func problem(_ text: String) -> some View {
        Text(text)
            .font(.footnote)
            .foregroundStyle(theme.negative)
            .listRowBackground(theme.surface)
    }

    // MARK: Actions

    private func fill(_ a: AccountData) {
        name = a.user.name
        knownAs = a.knownAs ?? ""
        phone = a.phone ?? ""
        businessName = a.businessName ?? ""
        contactName = a.contactName ?? ""
        contactPhone = a.contactPhone ?? ""
        ownName = a.ownName ?? ""
        pendingEmail = a.pendingEmail
        handles = Dictionary(a.socials.map { ($0.platform, $0.username) }, uniquingKeysWith: { first, _ in first })
        cities = a.cities
        nicheIds = a.nicheIds
    }

    private func run(_ key: String, _ work: () async throws -> AccountData?) async {
        busy = key
        errors[key] = nil
        defer { busy = nil }
        do {
            if let result = try await work() {
                changed(result)
            }
            saved = key
        } catch {
            session.handle(error)
            errors[key] = error.localizedDescription
        }
    }

    /// What each field holds in the account.
    private func kept(_ key: Field) -> String {
        switch key {
        case .businessName: return account.businessName ?? ""
        case .contactName: return account.contactName ?? ""
        case .contactPhone: return account.contactPhone ?? ""
        case .name: return account.user.name
        case .knownAs: return account.knownAs ?? ""
        case .phone: return account.phone ?? ""
        case .ownName: return account.ownName ?? ""
        }
    }

    private func typed(_ key: Field) -> Binding<String> {
        switch key {
        case .businessName: return $businessName
        case .contactName: return $contactName
        case .contactPhone: return $contactPhone
        case .name: return $name
        case .knownAs: return $knownAs
        case .phone: return $phone
        case .ownName: return $ownName
        }
    }

    /// Whatever was changed and is no longer being typed in. A needed field left empty gets its text back.
    private func saveFields() async {
        for key in Field.allCases where key != focus {
            let value = typed(key).wrappedValue.trimmingCharacters(in: .whitespacesAndNewlines)
            let isPhone = key == .phone || key == .contactPhone
            let now = isPhone ? value.replacingOccurrences(of: " ", with: "") : value
            let before = kept(key)
            guard now != before else { continue }
            if now.isEmpty, key != .knownAs {
                typed(key).wrappedValue = before
                errors[key.rawValue] = nil
                continue
            }
            await run(key.rawValue) { try await AccountAPI.update(Self.patch(key, now), session) }
        }
    }

    private static func patch(_ key: Field, _ value: String) -> AccountPatch {
        switch key {
        case .businessName: return AccountPatch(businessName: value)
        case .contactName: return AccountPatch(contactName: value)
        case .contactPhone: return AccountPatch(contactPhone: value)
        case .name: return AccountPatch(name: value)
        case .knownAs: return AccountPatch(knownAs: value)
        case .phone: return AccountPatch(phone: value)
        case .ownName: return AccountPatch(ownName: value)
        }
    }

    private func requestEmail() async {
        await run("email") {
            pendingEmail = try await AccountAPI.requestEmail(newEmail.trimmingCharacters(in: .whitespaces), session)
            return nil
        }
    }

    private func verifyEmail() async {
        await run("email") {
            let result = try await AccountAPI.verifyEmail(code, session)
            pendingEmail = nil
            code = ""
            newEmail = ""
            return result
        }
    }

    private func saveSocials() async {
        await run("socials") { try await AccountAPI.socials(account.socialItems(handles), session) }
    }

    private func makeHome(_ index: Int) {
        let city = cities.remove(at: index)
        cities.insert(city, at: 0)
        Task { await saveCities() }
    }

    private func saveCities() async {
        guard !cities.isEmpty else {
            errors["cities"] = "Keep at least one city."
            cities = account.cities
            return
        }
        await run("cities") { try await AccountAPI.cities(cities.map(\.id), session) }
    }

    private func searchCities() async {
        let q = cityQuery.trimmingCharacters(in: .whitespaces)
        guard q.count >= 2 else { cityResults = []; return }
        try? await Task.sleep(for: .milliseconds(300))
        guard !Task.isCancelled else { return }
        cityResults = (try? await AccountAPI.searchCities(q, session)) ?? []
    }

    /// Every tap saves.
    private func saveNiches() async {
        // None is not saved: the last one stands until another is chosen.
        guard nicheIds != account.nicheIds, !nicheIds.isEmpty else { return }
        let chosen = nicheIds
        await run("niches") { try await AccountAPI.niches(chosen, session) }
    }

}
