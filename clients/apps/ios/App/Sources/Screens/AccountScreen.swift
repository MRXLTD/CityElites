import DesignSystem
import PhotosUI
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
    }

    private func load() async {
        do {
            account = try await AccountAPI.load(session)
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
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
    @State private var businessName = ""
    @State private var contactName = ""
    @State private var contactPhone = ""
    // Email
    @State private var newEmail = ""
    @State private var pendingEmail: String?
    @State private var code = ""
    // Photo
    @State private var photoItem: PhotosPickerItem?
    // Socials: one handle per platform; empty = removed.
    @State private var handles: [String: String] = [:]
    @FocusState private var focusedPlatform: String?
    // Cities and niches
    @State private var cities: [AccountData.City] = []
    @State private var cityQuery = ""
    @State private var cityResults: [AccountData.City] = []
    /// In the member's order: the first is their main niche.
    @State private var nicheIds: [Int] = []

    @State private var busy: String?
    @State private var errors: [String: String] = [:]
    @State private var saved: String?

    private var isBrand: Bool { account.user.isBrand }

    var body: some View {
        List {
            photoSection
            detailsSection
            emailSection
            if !isBrand {
                socialsSection
                citiesSection
                nichesSection
            }
            leaveSection
        }
        .scrollContentBackground(.hidden)
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .tint(theme.accent)
        .onAppear { fill(account) }
        .onChange(of: photoItem) { Task { await uploadPhoto() } }
        .task(id: cityQuery) { await searchCities() }
        .sensoryFeedback(.success, trigger: saved)
    }

    // MARK: Sections

    private var photoSection: some View {
        Section {
            HStack(spacing: 16) {
                Avatar(name: account.user.displayName, imageURL: account.user.imageURL, size: 72)
                PhotosPicker(selection: $photoItem, matching: .images) {
                    Label(busy == "photo" ? "Uploading" : "Change photo", systemImage: "plus")
                }
                .buttonStyle(.secondary)
                .disabled(busy != nil)
            }
            .padding(.vertical, 6)
            .listRowBackground(theme.surface)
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
                field("Business name", $businessName, content: .organizationName)
                field("Contact person", $contactName, content: .name)
                field("Contact phone", $contactPhone, content: .telephoneNumber, keyboard: .phonePad)
            } else {
                field("Name", $name, content: .name)
                field("Known as", $knownAs, content: .nickname)
            }
            saveButton("details") { await saveDetails() }
            message("details")
        } header: {
            header("Details")
        } footer: {
            Text(isBrand ? "The phone starts with + and the country code." : "Known as is optional, and shown instead of your name.")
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
                TextField("4-digit code", text: $code)
                    .keyboardType(.numberPad)
                    .textContentType(.oneTimeCode)
                    .onChange(of: code) { if code.count > 4 { code = String(code.prefix(4)) } }
                    .listRowBackground(theme.surface)
                saveButton("email", title: "Confirm", disabled: code.count != 4) { await verifyEmail() }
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

    /// One block of fields, no tabs (user decision 2026-12-18): the
    /// platform's logo, "@", the handle and a round button. Not added yet:
    /// greyed, an accent "+" (focus the field, or save what was typed). Added:
    /// a muted "−" that removes it.
    private var socialsSection: some View {
        Section {
            ForEach(account.platforms, id: \.self) { key in
                socialRow(key)
            }
            message("socials")
        } header: {
            header("Social accounts")
        } footer: {
            Text("We count your followers on each platform ourselves. Your audience decides which invitations you’re eligible for.")
        }
    }

    private func socialRow(_ key: String) -> some View {
        let value = handles[key] ?? ""
        let savedHandle = account.socials.first { $0.platform == key }?.username ?? ""
        let unchanged = !savedHandle.isEmpty && value == savedHandle
        let lit = !savedHandle.isEmpty || !value.isEmpty
        return HStack(spacing: 8) {
            Image("Platform-\(key)")
                .renderingMode(.template)
                .resizable()
                .scaledToFit()
                .frame(width: 20, height: 20)
                .foregroundStyle(lit ? theme.fg : theme.fgSubtle)
            Text("@").foregroundStyle(theme.fgMuted)
            TextField(Platform.name(key), text: Binding(
                get: { handles[key] ?? "" },
                set: { handles[key] = $0.replacingOccurrences(of: "@", with: "").trimmingCharacters(in: .whitespaces) }
            ))
            .textInputAutocapitalization(.never)
            .autocorrectionDisabled()
            .focused($focusedPlatform, equals: key)
            .submitLabel(.done)
            .onSubmit { if !value.isEmpty, !unchanged { Task { await saveSocials() } } }
            .accessibilityLabel("\(Platform.name(key)) handle")
            Button {
                if unchanged {
                    handles[key] = ""
                    Task { await saveSocials() }
                } else if value.isEmpty {
                    focusedPlatform = key
                } else {
                    Task { await saveSocials() }
                }
            } label: {
                Image(systemName: unchanged ? "minus" : "plus")
                    .font(.system(size: 15, weight: .semibold))
                    .foregroundStyle(unchanged ? theme.fgMuted : theme.actionFg)
                    .frame(width: 34, height: 34)
                    .background(unchanged ? theme.surfaceRaised : theme.action, in: Circle())
            }
            .buttonStyle(.plain)
            .disabled(busy != nil)
            .accessibilityLabel(unchanged ? "Remove \(Platform.name(key))" : "Add \(Platform.name(key))")
        }
        .listRowBackground(theme.surface)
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
            // The chosen niches as removable pills in a field, the rest below,
            // dimmed once the limit is reached (user decision 2026-12-19).
            VStack(alignment: .leading, spacing: 14) {
                FlowLayout(spacing: 8) {
                    if nicheIds.isEmpty {
                        Text("Choose from the list below.")
                            .font(.subheadline)
                            .foregroundStyle(theme.fgMuted)
                            .padding(.vertical, 6)
                    }
                    ForEach(nicheIds, id: \.self) { id in
                        if let niche = account.niches.first(where: { $0.id == id }) {
                            HStack(spacing: 4) {
                                Text(niche.name).controlLabel(size: 11)
                                Button {
                                    nicheIds.removeAll { $0 == id }
                                } label: {
                                    Image(systemName: "xmark").font(.caption2.weight(.bold))
                                        .frame(width: 22, height: 22)
                                        .contentShape(Rectangle())
                                }
                                .buttonStyle(.plain)
                                .accessibilityLabel("Remove \(niche.name)")
                            }
                            .padding(.leading, 12)
                            .padding(.trailing, 6)
                            .padding(.vertical, 5)
                            .foregroundStyle(theme.actionFg)
                            .background(theme.action, in: TokenShape(theme.radius.pill))
                        }
                    }
                }
                .padding(10)
                .frame(maxWidth: .infinity, minHeight: 52, alignment: .leading)
                .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.borderStrong, lineWidth: 1) }

                let full = nicheIds.count >= account.maxNiches
                FlowLayout(spacing: 8) {
                    ForEach(account.niches.filter { !nicheIds.contains($0.id) }) { niche in
                        Button {
                            nicheIds.append(niche.id)
                        } label: {
                            Text(niche.name)
                                .controlLabel(size: 11)
                                .padding(.horizontal, 14)
                                .padding(.vertical, 9)
                                .foregroundStyle(theme.fg)
                                .overlay { TokenShape(theme.radius.control).strokeBorder(theme.borderStrong, lineWidth: 1) }
                        }
                        .buttonStyle(.plain)
                        .disabled(full)
                        .opacity(full ? 0.4 : 1)
                    }
                }
            }
            .padding(.vertical, 4)
            // Inside the section's card, like the Save row under it.
            .listRowBackground(theme.surface)
            .listRowInsets(EdgeInsets(top: 12, leading: 16, bottom: 12, trailing: 16))
            saveButton("niches", disabled: nicheIds.isEmpty || nicheIds == account.nicheIds) { await saveNiches() }
            message("niches")
        } header: {
            header("Niches")
        } footer: {
            Text("Up to \(account.maxNiches) things you create about. Invitations are matched on them.")
        }
    }

    /// Small and quiet (user decision 2026-12-18): leads to Pause or Cancel my card.
    private var leaveSection: some View {
        Section {
            NavigationLink(value: AppRoute.leave) {
                Text("Leave \(AppConfig.displayName)")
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
    private func field(_ label: String, _ text: Binding<String>, content: UITextContentType, keyboard: UIKeyboardType = .default) -> some View {
        LabeledContent(label) {
            TextField(label, text: text)
                .multilineTextAlignment(.trailing)
                .textContentType(content)
                .keyboardType(keyboard)
                .foregroundStyle(theme.fg)
        }
        .listRowBackground(theme.surface)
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
        if let text = errors[key] {
            Text(text)
                .font(.footnote)
                .foregroundStyle(theme.negative)
                .listRowBackground(theme.surface)
        }
    }

    // MARK: Actions

    private func fill(_ a: AccountData) {
        name = a.user.name
        knownAs = a.knownAs ?? ""
        businessName = a.businessName ?? ""
        contactName = a.contactName ?? ""
        contactPhone = a.contactPhone ?? ""
        pendingEmail = a.pendingEmail
        handles = Dictionary(uniqueKeysWithValues: a.socials.map { ($0.platform, $0.username) })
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
            errors[key] = (error as? APIError)?.message ?? error.localizedDescription
        }
    }

    private func saveDetails() async {
        await run("details") {
            let trim = { (s: String) in s.trimmingCharacters(in: .whitespacesAndNewlines) }
            let patch = isBrand
                ? AccountPatch(businessName: trim(businessName), contactName: trim(contactName), contactPhone: trim(contactPhone).replacingOccurrences(of: " ", with: ""))
                : AccountPatch(name: trim(name), knownAs: trim(knownAs))
            return try await AccountAPI.update(patch, session)
        }
    }

    private func uploadPhoto() async {
        guard let photoItem else { return }
        await run("photo") {
            guard let data = try await photoItem.loadTransferable(type: Data.self),
                  let jpeg = UIImage(data: data)?.jpegData(compressionQuality: 0.85) else { return nil }
            return try await AccountAPI.photo(jpeg, session)
        }
        self.photoItem = nil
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
        await run("socials") {
            let items = account.platforms.compactMap { key -> SocialsBody.Item? in
                guard let handle = handles[key], !handle.isEmpty else { return nil }
                return SocialsBody.Item(platform: key, username: handle)
            }
            return try await AccountAPI.socials(items, session)
        }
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

    private func saveNiches() async {
        await run("niches") { try await AccountAPI.niches(nicheIds, session) }
    }

}
