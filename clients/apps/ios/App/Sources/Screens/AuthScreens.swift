import DesignSystem
import PhotosUI
import SwiftUI

/// The signed-out screens' background, as on the web (`bg-auth`): in dark
/// schemes the distressed photo under the backdrop tint, in light the tint
/// alone on the page colour.
struct AuthBackdrop: View {
    @Environment(\.theme) private var theme

    var body: some View {
        ZStack {
            if theme.isDark {
                Color.black
                Image("AuthBackdrop")
                    .resizable()
                    .scaledToFill()
                    .frame(minWidth: 0, maxWidth: .infinity, minHeight: 0, maxHeight: .infinity)
                    .clipped()
                    .accessibilityHidden(true)
                RadialGradient(colors: [Color.white.opacity(0.10), .clear], center: UnitPoint(x: 0.8, y: 0), startRadius: 0, endRadius: 420)
                RadialGradient(colors: [theme.action.opacity(0.07), .clear], center: UnitPoint(x: 0, y: 1), startRadius: 0, endRadius: 360)
            } else {
                theme.bg
                RadialGradient(colors: [theme.action.opacity(0.10), .clear], center: UnitPoint(x: 0.8, y: 0), startRadius: 0, endRadius: 420)
            }
        }
        .ignoresSafeArea()
    }
}

/// A signed-out page: one column over the backdrop, the system Back button.
struct AuthPage<Content: View>: View {
    let title: String
    let subtitle: String
    @ViewBuilder let content: Content
    @Environment(\.theme) private var theme

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 28) {
                VStack(alignment: .leading, spacing: 10) {
                    Text(title)
                        .displayFont(40)
                        .foregroundStyle(theme.fg)
                    Text(subtitle)
                        .foregroundStyle(theme.fgMuted)
                }
                content
            }
            .padding(24)
            .frame(maxWidth: 520)
            .frame(maxWidth: .infinity)
        }
        .scrollDismissesKeyboard(.interactively)
        .background(AuthBackdrop())
        .navigationBarTitleDisplayMode(.inline)
        .toolbarBackground(.hidden, for: .navigationBar)
    }
}

/// Where a signed-out page leads (`-screenshot.auth join|forgot` opens one).
enum AuthRoute: String, Hashable {
    case forgot, join, received
}

// MARK: - Forgot password

/// `POST /auth/forgot-password`: always the same answer, so nobody can probe
/// who is a member. The emailed link opens the website to choose the password.
struct ForgotPasswordScreen: View {
    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @State private var email = ""
    @State private var sentTo: String?
    @State private var working = false
    @State private var failure: String?

    var body: some View {
        AuthPage(title: "Reset password", subtitle: "Enter your email and we will send you a link to choose a new password.") {
            VStack(spacing: 20) {
                if let sentTo {
                    Label("If \(sentTo) has a membership, a reset link is on its way. It works for 60 minutes.", systemImage: "envelope")
                        .font(.subheadline)
                        .foregroundStyle(theme.positive)
                        .frame(maxWidth: .infinity, alignment: .leading)
                }
                FilledField("Email") {
                    TextField("", text: $email)
                        .textContentType(.username)
                        .keyboardType(.emailAddress)
                        .textInputAutocapitalization(.never)
                        .autocorrectionDisabled()
                        .submitLabel(.send)
                        .onSubmit { Task { await send() } }
                }
                if let failure {
                    FormMessage(failure)
                }
                Button {
                    Task { await send() }
                } label: {
                    if working { ProgressView().tint(theme.actionFg) } else { Text("Send link") }
                }
                .buttonStyle(.primary)
                .disabled(working || !email.contains("@"))

                Button("Back to log in") { dismiss() }
                    .font(.subheadline)
                    .foregroundStyle(theme.accent)
            }
        }
    }

    private func send() async {
        let address = email.trimmingCharacters(in: .whitespacesAndNewlines)
        guard address.contains("@"), !working else { return }
        guard let api = session.api else {
            failure = "This preview build has no server, so no email can be sent."
            return
        }
        working = true
        failure = nil
        defer { working = false }
        do {
            struct Body: Encodable, Sendable { let email: String }
            let _: Empty = try await api.post("auth/forgot-password", Body(email: address))
            sentTo = address
        } catch {
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}

// MARK: - Request membership

/// `GET /join/options`: the niches and platforms a creator picks from.
struct JoinOptions: Decodable, Sendable {
    struct Niche: Decodable, Sendable, Identifiable, Hashable {
        let id: Int
        let name: String
    }

    let niches: [Niche]
    let platforms: [String]
    let whyMin: Int
    let whyMax: Int

    static let sample = JoinOptions(
        niches: ["Food & Drink", "Travel", "Lifestyle", "Fashion", "Beauty", "Wellness", "Nightlife", "Family"]
            .enumerated().map { Niche(id: $0.offset + 1, name: $0.element) },
        platforms: Platform.all, whyMin: 20, whyMax: 500
    )
}

/// The platforms' names, as on the web (`platformName`).
enum Platform {
    static let all = ["instagram", "tiktok", "youtube", "facebook", "x"]

    static func name(_ key: String) -> String {
        switch key {
        case "instagram": return "Instagram"
        case "tiktok": return "TikTok"
        case "youtube": return "YouTube"
        case "facebook": return "Facebook"
        case "x": return "X"
        default: return key.capitalized
        }
    }
}

/// `POST /join` (multipart, for the optional screenshot): a creator's or a
/// brand's request, reviewed by hand. Always answers 202.
struct JoinScreen: View {
    enum Kind: String, CaseIterable, Identifiable {
        case creator, brand
        var id: String { rawValue }
        var label: String { self == .creator ? "Creator" : "Brand" }
    }

    struct Social: Identifiable {
        let id = UUID()
        var platform: String
        var username: String
    }

    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Binding var path: [AuthRoute]

    @State private var kind: Kind = .creator
    @State private var options: JoinOptions?
    @State private var name = ""
    @State private var email = ""
    @State private var handle = ""
    @State private var city = ""
    @State private var socials = [Social(platform: "instagram", username: "")]
    @State private var niches: Set<Int> = []
    @State private var proofItem: PhotosPickerItem?
    @State private var proof: Data?
    @State private var businessName = ""
    @State private var phone = ""
    @State private var website = ""
    @State private var registration = ""
    @State private var why = ""
    @State private var working = false
    @State private var failure: String?

    var body: some View {
        AuthPage(title: "Request membership", subtitle: "\(AppConfig.displayName) is a private club. Tell us about yourself and we will review your request by hand.") {
            VStack(alignment: .leading, spacing: 20) {
                VStack(alignment: .leading, spacing: 8) {
                    label("I am a")
                    Picker("I am a", selection: $kind) {
                        ForEach(Kind.allCases) { Text($0.label).tag($0) }
                    }
                    .pickerStyle(.segmented)
                }

                if kind == .brand {
                    field("Business name", $businessName, content: .organizationName)
                }
                field(kind == .creator ? "Your name" : "Contact person", $name, content: .name, capitals: .words)
                field("Email", $email, content: .emailAddress, keyboard: .emailAddress)

                if kind == .creator {
                    VStack(alignment: .leading, spacing: 6) {
                        field("Username", $handle, content: .username)
                        hint("Lowercase letters, numbers and dashes. This becomes your public page.")
                    }
                    field("City", $city, content: .addressCity, capitals: .words)
                    platformsSection
                    nichesSection
                    proofSection
                } else {
                    field("Phone, starting with +", $phone, content: .telephoneNumber, keyboard: .phonePad)
                    field("City", $city, content: .addressCity, capitals: .words)
                    field("Website", $website, content: .URL, keyboard: .URL)
                    field("Registration number", $registration)
                }

                VStack(alignment: .leading, spacing: 6) {
                    FilledField("Why do you want to join?", multiline: true) {
                        TextField("", text: $why, axis: .vertical)
                            .lineLimit(4...10)
                            .padding(.vertical, 12)
                    }
                    hint("At least \(options?.whyMin ?? 20) characters.")
                }

                if let failure {
                    FormMessage(failure)
                }
                Button {
                    Task { await send() }
                } label: {
                    if working { ProgressView().tint(theme.actionFg) } else { Text("Send request") }
                }
                .buttonStyle(.primary)
                .disabled(working)

                HStack(spacing: 6) {
                    Text("Already a member?").foregroundStyle(theme.fgMuted)
                    Button("Log in") { dismiss() }.foregroundStyle(theme.accent)
                }
                .font(.subheadline)
                .frame(maxWidth: .infinity)
            }
        }
        .task { await loadOptions() }
        .onChange(of: proofItem) {
            Task { proof = try? await proofItem?.loadTransferable(type: Data.self) }
        }
    }

    // MARK: Creator sections

    private var platformsSection: some View {
        VStack(alignment: .leading, spacing: 10) {
            label("Your platforms")
            hint("We count your followers on each platform ourselves. There’s nothing to type in.")
            ForEach($socials) { $social in
                HStack(spacing: 10) {
                    Menu {
                        ForEach(platforms.filter { $0 == social.platform || !taken($0) }, id: \.self) { key in
                            Button(Platform.name(key)) { social.platform = key }
                        }
                    } label: {
                        HStack(spacing: 4) {
                            Text(Platform.name(social.platform))
                            Image(systemName: "chevron.up.chevron.down").font(.caption)
                        }
                        .font(.subheadline)
                        .foregroundStyle(theme.fg)
                        .padding(.horizontal, 12)
                        .frame(height: 52)
                        .background(theme.surface, in: TokenShape(theme.radius.control))
                    }
                    FilledField("Account name") {
                        TextField("", text: $social.username)
                            .textInputAutocapitalization(.never)
                            .autocorrectionDisabled()
                    }
                    if socials.count > 1 {
                        Button {
                            socials.removeAll { $0.id == social.id }
                        } label: {
                            Image(systemName: "minus.circle").foregroundStyle(theme.fgMuted)
                        }
                        .accessibilityLabel("Remove \(Platform.name(social.platform))")
                    }
                }
            }
            if let next = platforms.first(where: { !taken($0) }) {
                Button {
                    socials.append(Social(platform: next, username: ""))
                } label: {
                    Label("Add another platform", systemImage: "plus")
                }
                .buttonStyle(.secondary)
            }
        }
    }

    private var nichesSection: some View {
        VStack(alignment: .leading, spacing: 10) {
            label("Niches")
            FlowLayout(spacing: 8) {
                ForEach((options ?? .sample).niches) { niche in
                    let on = niches.contains(niche.id)
                    Button {
                        if on { niches.remove(niche.id) } else { niches.insert(niche.id) }
                    } label: {
                        Text(niche.name)
                            .controlLabel(size: 11)
                            .padding(.horizontal, 14)
                            .frame(height: 40)
                            .foregroundStyle(on ? theme.actionFg : theme.fg)
                            .background(on ? theme.action : Color.clear, in: TokenShape(theme.radius.control))
                            .overlay { if !on { TokenShape(theme.radius.control).strokeBorder(theme.borderStrong, lineWidth: 1) } }
                    }
                    .buttonStyle(.plain)
                    .accessibilityAddTraits(on ? .isSelected : [])
                }
            }
        }
    }

    private var proofSection: some View {
        VStack(alignment: .leading, spacing: 8) {
            label("Audience statistics screenshot")
            hint("Optional. A screenshot of your followers or audience insights helps us review faster.")
            PhotosPicker(selection: $proofItem, matching: .images) {
                Label(proof == nil ? "Choose a screenshot" : "Screenshot attached", systemImage: proof == nil ? "photo" : "checkmark.circle")
            }
            .buttonStyle(.secondary)
        }
    }

    // MARK: Pieces

    private var platforms: [String] { options?.platforms ?? Platform.all }
    private func taken(_ key: String) -> Bool { socials.contains { $0.platform == key } }

    private func label(_ text: String) -> some View {
        Text(text).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
    }

    private func hint(_ text: String) -> some View {
        Text(text).font(.footnote).foregroundStyle(theme.fgMuted)
    }

    private func field(_ title: String, _ text: Binding<String>, content: UITextContentType? = nil,
                       keyboard: UIKeyboardType = .default, capitals: TextInputAutocapitalization = .never) -> some View {
        FilledField(title) {
            TextField("", text: text)
                .textContentType(content)
                .keyboardType(keyboard)
                .textInputAutocapitalization(capitals)
                .autocorrectionDisabled()
        }
    }

    // MARK: Sending

    private func loadOptions() async {
        guard options == nil else { return }
        guard let api = session.api else {
            options = .sample
            return
        }
        options = try? await api.get("join/options")
    }

    private func send() async {
        guard let api = session.api else {
            failure = "This preview build has no server, so no request can be sent."
            return
        }
        var fields: [String: String] = [
            "type": kind.rawValue,
            "name": name.trimmingCharacters(in: .whitespacesAndNewlines),
            "email": email.trimmingCharacters(in: .whitespacesAndNewlines),
            "city": city.trimmingCharacters(in: .whitespacesAndNewlines),
            "why": why.trimmingCharacters(in: .whitespacesAndNewlines),
        ]
        var file: APIClient.FilePart?
        if kind == .creator {
            fields["handle"] = handle.trimmingCharacters(in: .whitespacesAndNewlines)
            let filled = socials.filter { !$0.username.trimmingCharacters(in: .whitespaces).isEmpty }
            for (i, social) in filled.enumerated() {
                fields["socials[\(i)][platform]"] = social.platform
                fields["socials[\(i)][username]"] = social.username.trimmingCharacters(in: .whitespaces)
            }
            for (i, id) in niches.sorted().enumerated() {
                fields["niche_ids[\(i)]"] = String(id)
            }
            if let proof, let jpeg = UIImage(data: proof)?.jpegData(compressionQuality: 0.85) {
                file = .init(field: "proof", name: "audience.jpg", mime: "image/jpeg", data: jpeg)
            }
        } else {
            fields["business_name"] = businessName.trimmingCharacters(in: .whitespacesAndNewlines)
            fields["phone"] = phone.filter { !$0.isWhitespace }
            if !website.isEmpty { fields["website"] = website.trimmingCharacters(in: .whitespaces) }
            if !registration.isEmpty { fields["registration_number"] = registration.trimmingCharacters(in: .whitespaces) }
        }

        working = true
        failure = nil
        defer { working = false }
        do {
            let _: Empty = try await api.upload("join", fields: fields, file: file)
            path.append(.received)
        } catch {
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}

/// "Request received": back to log in.
struct JoinReceivedScreen: View {
    @Environment(\.theme) private var theme
    @Binding var path: [AuthRoute]

    var body: some View {
        AuthPage(title: "Request received", subtitle: "Thank you. We review every request by hand and will email you at the address you gave. This can take a few days.") {
            Button("Back to log in") { path.removeAll() }
                .buttonStyle(.primary)
        }
        .navigationBarBackButtonHidden()
    }
}

/// Wraps its children onto new lines (the niche pills).
struct FlowLayout: Layout {
    var spacing: CGFloat = 8

    func sizeThatFits(proposal: ProposedViewSize, subviews: Subviews, cache: inout ()) -> CGSize {
        let rows = arrange(width: proposal.width ?? .infinity, subviews: subviews)
        let height = rows.last.map { $0.y + $0.height } ?? 0
        return CGSize(width: proposal.width ?? rows.map(\.width).max() ?? 0, height: height)
    }

    func placeSubviews(in bounds: CGRect, proposal: ProposedViewSize, subviews: Subviews, cache: inout ()) {
        for row in arrange(width: bounds.width, subviews: subviews) {
            var x = bounds.minX
            for index in row.items {
                let size = subviews[index].sizeThatFits(.unspecified)
                subviews[index].place(at: CGPoint(x: x, y: bounds.minY + row.y), proposal: ProposedViewSize(size))
                x += size.width + spacing
            }
        }
    }

    private struct Row {
        var items: [Int] = []
        var y: CGFloat = 0
        var width: CGFloat = 0
        var height: CGFloat = 0
    }

    private func arrange(width: CGFloat, subviews: Subviews) -> [Row] {
        var rows: [Row] = []
        var row = Row()
        for (index, subview) in subviews.enumerated() {
            let size = subview.sizeThatFits(.unspecified)
            if !row.items.isEmpty, row.width + spacing + size.width > width {
                rows.append(row)
                row = Row(y: row.y + row.height + spacing)
            }
            row.width += (row.items.isEmpty ? 0 : spacing) + size.width
            row.height = max(row.height, size.height)
            row.items.append(index)
        }
        if !row.items.isEmpty { rows.append(row) }
        return rows
    }
}
