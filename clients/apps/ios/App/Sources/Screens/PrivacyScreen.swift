import DesignSystem
import SwiftUI
import UIKit

/// Privacy & security, for creators and brands (user decision 2026-12-25), as on
/// the web. Pausing and leaving stay in Your profile.
struct PrivacyScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session

    @State private var account: AccountData?
    @State private var signIns: [SignIn]?
    @State private var blocked: [BlockedMember]?
    @State private var setsPassword = LaunchOptions.openMePage == "password"
    @State private var file: DataFile?
    /// The switch as it was just set, until the account says the same.
    @State private var guests: Bool?
    /// What is being done right now, and per section what went wrong or has worked.
    @State private var busy: String?
    @State private var errors: [String: String] = [:]
    @State private var done: [String: String] = [:]

    private var hasPassword: Bool { account?.hasPassword ?? true }

    var body: some View {
        List {
            passwordSection
            signInsSection
            visibilitySection
            blockedSection
            dataSection
            legalSection
        }
        .topGlass()
        .scrollContentBackground(.hidden)
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .tint(theme.accent)
        .navigationTitle("Privacy & security")
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
        .refreshable { await load() }
        .sheet(isPresented: $setsPassword) {
            PasswordSheet(hasPassword: hasPassword) {
                done["password"] = "Password saved. Your other devices are logged out."
                Task { await load() }
            }
        }
        .sheet(item: $file, onDismiss: clearFiles) { file in
            ShareSheet(url: file.url).presentationDetents([.medium, .large]).ignoresSafeArea()
        }
        .sensoryFeedback(.success, trigger: done)
    }

    // MARK: Sections

    private var passwordSection: some View {
        Section {
            Button { setsPassword = true } label: {
                row(hasPassword ? "Change password" : "Set a password", "lock")
            }
            .disabled(account == nil)
            .listRowBackground(theme.surface)
            message("password")
        } header: {
            header("Password")
        } footer: {
            Text(hasPassword ? "You can log in with your password or a code." : "You log in with a code we email you. You can also set a password.")
        }
    }

    private var signInsSection: some View {
        Section {
            if let signIns {
                ForEach(signIns) { signIn in signInRow(signIn) }
                if signIns.contains(where: { !$0.current }) {
                    Button("Log out everywhere else") { Task { await logOut(nil) } }
                        .foregroundStyle(theme.accent)
                        .disabled(busy != nil)
                        .listRowBackground(theme.surface)
                }
            } else if errors["devices"] == nil {
                ProgressView().frame(maxWidth: .infinity).listRowBackground(theme.surface)
            }
            message("devices")
        } header: {
            header("Where you’re logged in")
        }
    }

    private func signInRow(_ signIn: SignIn) -> some View {
        HStack(spacing: 14) {
            Image(systemName: signIn.kind == "app" ? "iphone" : "globe")
                .foregroundStyle(signIn.current ? theme.accent : theme.fgMuted)
                .frame(width: 24)
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 2) {
                Text(signIn.name).foregroundStyle(theme.fg)
                if let used = used(signIn) { Text(used).font(.footnote).foregroundStyle(theme.fgMuted) }
                if let ip = signIn.ip { Text(ip).font(.footnote).foregroundStyle(theme.fgMuted) }
            }
            Spacer(minLength: 8)
            if !signIn.current {
                Button("Log out") { Task { await logOut(signIn.id) } }
                    .font(.subheadline)
                    .foregroundStyle(theme.accent)
                    .buttonStyle(.borderless)
                    .disabled(busy != nil)
                    .accessibilityLabel("Log out \(signIn.name)")
            }
        }
        .listRowBackground(theme.surface)
    }

    private func used(_ signIn: SignIn) -> String? {
        if signIn.current { return "This device" }
        guard let last = signIn.lastActiveAt.flatMap(BookingText.parse) else { return nil }
        let style = Date.RelativeFormatStyle(presentation: .named, locale: Locale(identifier: "en_GB"))
        return "Last used \(last.formatted(style))"
    }

    private var visibilitySection: some View {
        Section {
            Toggle(isOn: Binding(get: { guests ?? account?.guestsSeeProfile ?? true }, set: { on in Task { await show(on) } })) {
                VStack(alignment: .leading, spacing: 2) {
                    Text("Show my profile to everyone")
                    Text("When this is off, only members who are logged in see it.")
                        .font(.footnote)
                        .foregroundStyle(theme.fgMuted)
                }
            }
            .tint(theme.action)
            .disabled(account == nil)
            .listRowBackground(theme.surface)
            message("guests")
        } header: {
            header("Who sees you")
        }
    }

    private var blockedSection: some View {
        Section {
            if let blocked {
                if blocked.isEmpty {
                    Text("You haven’t blocked anyone.").foregroundStyle(theme.fgMuted).listRowBackground(theme.surface)
                }
                ForEach(blocked) { member in blockedRow(member) }
            } else if errors["blocked"] == nil {
                ProgressView().frame(maxWidth: .infinity).listRowBackground(theme.surface)
            }
            message("blocked")
        } header: {
            header("Blocked")
        }
    }

    private func blockedRow(_ member: BlockedMember) -> some View {
        HStack(spacing: 14) {
            Avatar(name: member.name, imageURL: member.imageUrl.url, size: 40)
            VStack(alignment: .leading, spacing: 2) {
                Text(member.name).foregroundStyle(theme.fg)
                Text("@\(member.username)").font(.footnote).foregroundStyle(theme.fgMuted)
            }
            Spacer(minLength: 8)
            Button("Unblock") { Task { await unblock(member) } }
                .font(.subheadline)
                .foregroundStyle(theme.accent)
                .buttonStyle(.borderless)
                .disabled(busy != nil)
                .accessibilityLabel("Unblock \(member.name)")
        }
        .listRowBackground(theme.surface)
    }

    private var dataSection: some View {
        Section {
            Button { Task { await download() } } label: {
                row(busy == "data" ? "Preparing your file" : "Download my data", "arrow.down.circle", waits: busy == "data")
            }
            .disabled(busy != nil)
            .listRowBackground(theme.surface)
            message("data")
        } header: {
            header("Your data")
        } footer: {
            Text("Your profile, bookings, messages and ratings in one file.")
        }
    }

    private var legalSection: some View {
        Section {
            ForEach(LegalPage.allCases) { page in
                NavigationLink(value: AppRoute.legal(page)) {
                    row(page.title, "doc.text")
                }
                .listRowBackground(theme.surface)
            }
        } header: {
            header("Legal")
        }
    }

    // MARK: Pieces

    private func header(_ text: String) -> some View {
        Text(text).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
    }

    private func row(_ title: String, _ symbol: String, waits: Bool = false) -> some View {
        HStack(spacing: 14) {
            Image(systemName: symbol).foregroundStyle(theme.accent).frame(width: 24).accessibilityHidden(true)
            Text(title).foregroundStyle(theme.fg)
            Spacer(minLength: 8)
            if waits { ProgressView() }
        }
        .contentShape(Rectangle())
    }

    @ViewBuilder
    private func message(_ key: String) -> some View {
        if let problem = errors[key] {
            Text(problem).font(.footnote).foregroundStyle(theme.negative).listRowBackground(theme.surface)
        } else if let good = done[key] {
            HStack(spacing: 8) {
                Image(systemName: "checkmark").accessibilityHidden(true)
                Text(good)
            }
            .font(.footnote)
            .foregroundStyle(theme.accent)
            .listRowBackground(theme.surface)
        }
    }

    // MARK: Actions

    private func load() async {
        await run("password") { account = try await AccountAPI.load(session) }
        await run("devices") { signIns = try await TrustAPI.signIns(session) }
        await run("blocked") { blocked = try await TrustAPI.blocked(session) }
    }

    private func logOut(_ id: String?) async {
        busy = "devices"
        defer { busy = nil }
        await run("devices", says: "Logged out") { signIns = try await TrustAPI.logOut(id, session) }
    }

    private func show(_ on: Bool) async {
        guests = on
        await run("guests") { account = try await AccountAPI.update(AccountPatch(guestsSeeProfile: on), session) }
        guests = nil
    }

    private func unblock(_ member: BlockedMember) async {
        busy = "blocked"
        defer { busy = nil }
        await run("blocked", says: "\(member.name) is no longer blocked") { blocked = try await TrustAPI.unblock(member.username, session) }
    }

    private func download() async {
        busy = "data"
        defer { busy = nil }
        await run("data") { file = DataFile(url: try await TrustAPI.export(session)) }
    }

    /// One thing in one section: what it says when it worked, or why it did not.
    private func run(_ key: String, says: String? = nil, _ work: () async throws -> Void) async {
        do {
            try await work()
            errors[key] = nil
            if let says { done[key] = says }
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            done[key] = nil
            errors[key] = error.localizedDescription
        }
    }

    /// Nothing of it stays on the phone but what the member kept.
    private func clearFiles() {
        try? FileManager.default.removeItem(at: TrustAPI.exports)
    }
}

/// The member's data, ready to be saved or sent.
private struct DataFile: Identifiable {
    let url: URL
    var id: URL { url }
}

/// iOS's own sheet to save a file or send it somewhere.
private struct ShareSheet: UIViewControllerRepresentable {
    let url: URL

    func makeUIViewController(context: Context) -> UIActivityViewController {
        UIActivityViewController(activityItems: [url], applicationActivities: nil)
    }

    func updateUIViewController(_ controller: UIActivityViewController, context: Context) {}
}

/// A new password, confirmed with the current one, or with a code from the member's
/// email for who has none or doesn't know it.
private struct PasswordSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let hasPassword: Bool
    let saved: @MainActor () -> Void

    @State private var byCode: Bool
    @State private var codeSent = false
    @State private var current = ""
    @State private var code = ""
    @State private var password = ""
    @State private var confirm = ""
    @State private var busy = false
    @State private var failure: String?

    init(hasPassword: Bool, saved: @escaping @MainActor () -> Void) {
        self.hasPassword = hasPassword
        self.saved = saved
        _byCode = State(initialValue: !hasPassword)
    }

    private var email: String { session.shown?.email ?? "" }
    private var mismatch: Bool { !confirm.isEmpty && password != confirm }
    private var proven: Bool { byCode ? code.count == 6 : !current.isEmpty }
    private var ready: Bool { proven && !password.isEmpty && password == confirm }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 22) {
                    if byCode, !codeSent { ask } else { form }
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(hasPassword ? "Change password" : "Set a password")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel") { dismiss() } } }
        }
        .presentationDetents([.large])
    }

    /// Without a password the code goes out first.
    @ViewBuilder
    private var ask: some View {
        Text("You log in with a code we email you. You can also set a password.").foregroundStyle(theme.fgMuted)
        if let failure { FormMessage(failure) }
        Button { Task { await sendCode() } } label: {
            if busy { ProgressView().tint(theme.actionFg) } else { Text("Send code") }
        }
        .buttonStyle(.primary)
        .disabled(busy)
    }

    @ViewBuilder
    private var form: some View {
        if byCode {
            Text("We sent a 6-digit code to \(email).").foregroundStyle(theme.fgMuted)
            FilledField("Login code") {
                TextField("", text: $code)
                    .keyboardType(.numberPad)
                    .textContentType(.oneTimeCode)
                    .onChange(of: code) {
                        let digits = String(code.filter(\.isNumber).prefix(6))
                        if digits != code { code = digits }
                    }
            }
        } else {
            VStack(alignment: .leading, spacing: 4) {
                FilledField("Current password") {
                    SecureField("", text: $current).textContentType(.password).submitLabel(.next)
                }
                Button("I don’t know it") { Task { await sendCode() } }
                    .font(.subheadline)
                    .foregroundStyle(theme.accent)
                    .buttonStyle(.plain)
                    .frame(minHeight: 44)
                    .padding(.horizontal, 16)
                    .disabled(busy)
            }
        }
        FilledField("New password") {
            SecureField("", text: $password).textContentType(.newPassword).submitLabel(.next)
        }
        FilledField("Repeat password") {
            SecureField("", text: $confirm).textContentType(.newPassword).submitLabel(.done)
        }
        if mismatch { FormMessage("The passwords do not match.") }
        if let failure { FormMessage(failure) }
        Button { Task { await save() } } label: {
            if busy { ProgressView().tint(theme.actionFg) } else { Text("Save password") }
        }
        .buttonStyle(.primary)
        .disabled(!ready || busy)
    }

    private func sendCode() async {
        await run {
            try await AccountAPI.sendCode(session)
            codeSent = true
            byCode = true
        }
    }

    private func save() async {
        await run {
            let body = PasswordBody(currentPassword: byCode ? nil : current, code: byCode ? code : nil, password: password, passwordConfirmation: confirm)
            try await TrustAPI.save(body, session)
            dismiss()
            saved()
        }
    }

    private func run(_ work: () async throws -> Void) async {
        guard !busy else { return }
        busy = true
        failure = nil
        defer { busy = false }
        do {
            try await work()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
