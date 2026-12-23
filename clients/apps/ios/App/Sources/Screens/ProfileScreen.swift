import DesignSystem
import PhotosUI
import SwiftUI

/// `GET /profiles/{username}`: a member's public page.
struct Profile: Decodable, Sendable {
    struct Social: Decodable, Sendable, Hashable {
        let platform: String
        let username: String
        let followers: Int
    }

    struct Standing: Decodable, Sendable {
        /// The status's key; its name comes with it (`label`), because a brand's
        /// levels are the admin's to rename.
        let status: String?
        let rated: Int
        let completed: Int
        let label: String?
        let badge: MemberCardData.Badge?
    }

    struct Places: Decodable, Sendable {
        let count: Int
        let cities: [String]
    }

    struct Item: Decodable, Sendable, Identifiable {
        let id: Int
        let code: String
        let title: String
        let subtitle: String
        let coverUrl: String?
    }

    let type: String
    let username: String
    let name: String
    let imageUrl: String?
    let bio: String?
    let place: String?
    let niches: [String]
    let socials: [Social]
    let audience: Int?
    let locations: Places?
    let openInvitations: Int?
    let standing: Standing
    let replyMinutes: Int?
    let items: [Item]
    let isMe: Bool
    let canInvite: Bool?

    var isBrand: Bool { type == "brand" }
}

/// The web's words for status (format.ts): never a score, rate or "%".
enum StandingText {
    static let statuses = ["member": "Member", "insider": "Insider", "club": "Club", "city_elite": "City Elite"]

    /// The server names it (brands' levels can be renamed in admin); older
    /// servers send no name.
    static func standing(_ s: Profile.Standing) -> String {
        if let label = s.label { return label }
        if let tier = s.badge?.tier, let word = statuses[tier] { return word }
        switch s.badge?.tier {
        case "gold": return "City Elite"
        case "silver": return "Well regarded"
        default:
            if s.status == "member" { return "Member" }
            return s.rated < 3 ? "New to the club" : "Building their status"
        }
    }

    /// The profile row's short bound (`replyShort()`): <1 hour … 3 weeks+.
    static func replyShort(_ minutes: Int?) -> String {
        guard let minutes else { return "Not yet" }
        let h = Double(minutes) / 60
        if h < 1 { return "<1 hour" }
        if h < 2 { return "<2 hours" }
        if h < 24 { return "<1 day" }
        if h < 72 { return "<3 days" }
        if h < 168 { return "<1 week" }
        if h < 504 { return "<3 weeks" }
        return "3 weeks+"
    }

    static func collaborations(_ n: Int) -> String {
        let words = ["one", "two", "three", "four", "five", "six", "seven", "eight", "nine"]
        if n <= 0 { return "Collaborations to come" }
        if n == 1 { return "One collaboration" }
        let count = n <= 9 ? words[n - 1].capitalized : n.formatted(.number.locale(Locale(identifier: "en_GB")))
        return "\(count) collaborations"
    }

    static func replies(_ minutes: Int?) -> String {
        guard let minutes else { return "Still getting acquainted" }
        if minutes < 60 { return "Usually replies within the hour" }
        if minutes < 24 * 60 { return "Usually replies the same day" }
        if minutes < 72 * 60 { return "Usually replies within a few days" }
        return "Replies in their own time"
    }

    /// `shortCount()`: one decimal, half up, with K/M/B; "<1K" below 950.
    static func short(_ n: Int) -> String {
        let value = max(0, n)
        func tenths(_ unit: Int) -> Int { (value + unit / 20) / (unit / 10) }
        func show(_ x: Int, _ suffix: String) -> String { x % 10 == 0 ? "\(x / 10)\(suffix)" : "\(x / 10).\(x % 10)\(suffix)" }
        let k = tenths(1_000)
        if k < 10 { return "<1K" }
        if k < 10_000 { return show(k, "K") }
        let m = tenths(1_000_000)
        if m < 10_000 { return show(m, "M") }
        return show(tenths(1_000_000_000), "B")
    }

    static func audience(_ n: Int?) -> String {
        guard let n, n > 0 else { return "First guests to come" }
        return "An audience of \(short(n))"
    }
}

/// A member's profile (the web's /{username}): photo, name, place, audience
/// or open invitations, status in words, and their recent work.
struct ProfileScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let username: String

    @State private var profile: Profile?
    @State private var failure: String?
    /// The bottom of the profile block on screen (global), as it scrolls.
    @State private var heroBottom: CGFloat = 0
    /// Tapping the photo (user decision 2026-12-19): your own offers to change
    /// it, anyone else's opens it large.
    @State private var asksPhoto = false
    @State private var picksPhoto = false
    @State private var photoItem: PhotosPickerItem?
    @State private var enlarged = false
    /// Brands: the invite sheet, then the booking it made.
    @State private var inviting = false
    @State private var invited: String?

    var body: some View {
        PageScrollView {
            if let profile {
                content(profile)
            } else if let failure {
                FormMessage(failure).padding(20)
            } else {
                ProgressView().padding(.top, 60)
            }
        }
        .background {
            // The member's photo as a boundless wash behind the whole screen
            // (user decision 2026-12-18): from the very top (under the bar),
            // the full width, blurred past recognition, fading into the page
            // just below the profile block, and scrolling with it. Drawn
            // behind the page, never inside the block, so nothing cuts its edges.
            ZStack(alignment: .top) {
                theme.bg
                if let url = profile?.imageUrl.flatMap(URL.init(string:)), heroBottom > 0 {
                    ZStack {
                        RemotePhoto(url: url).blur(radius: 70).opacity(0.75)
                        theme.bg.opacity(0.4)
                    }
                    .frame(maxWidth: .infinity)
                    .frame(height: heroBottom + 40)
                    .padding(.horizontal, -120)
                    .mask {
                        LinearGradient(
                            stops: [.init(color: .black, location: 0), .init(color: .black, location: 0.6), .init(color: .clear, location: 1)],
                            startPoint: .top, endPoint: .bottom
                        )
                    }
                    .allowsHitTesting(false)
                    .accessibilityHidden(true)
                }
            }
            .ignoresSafeArea()
        }
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            if profile?.isMe == true {
                ToolbarItem(placement: .topBarTrailing) {
                    NavigationLink(value: AppRoute.account) { Text("Edit") }
                }
            } else if profile?.canInvite == true, session.me?.isBrand == true {
                ToolbarItem(placement: .topBarTrailing) { Button("Invite") { inviting = true } }
            }
        }
        .task { await load() }
        .sheet(isPresented: $inviting) {
            if let profile {
                InviteSheet(username: profile.username, name: profile.name) { code in invited = code }
            }
        }
        .confirmationDialog("Profile photo", isPresented: $asksPhoto, titleVisibility: .hidden) {
            Button("Change photo") { picksPhoto = true }
            if profile?.imageUrl != nil { Button("View photo") { enlarged = true } }
        }
        .photosPicker(isPresented: $picksPhoto, selection: $photoItem, matching: .images)
        .onChange(of: photoItem) { Task { await uploadPhoto() } }
        .fullScreenCover(isPresented: $enlarged) {
            if let url = profile?.imageUrl.flatMap(URL.init(string:)) {
                PhotoViewer(url: url, name: profile?.name ?? "") { enlarged = false }
            }
        }
    }

    private func uploadPhoto() async {
        guard let photoItem else { return }
        defer { self.photoItem = nil }
        do {
            guard let data = try await photoItem.loadTransferable(type: Data.self),
                  let jpeg = UIImage(data: data)?.jpegData(compressionQuality: 0.85) else { return }
            _ = try await AccountAPI.photo(jpeg, session)
            await load()
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }

    @ViewBuilder
    private func content(_ p: Profile) -> some View {
        VStack(alignment: .leading, spacing: 24) {
            hero(p)

            if let invited {
                NavigationLink(value: AppRoute.booking(invited)) {
                    Label("Invitation sent", systemImage: "checkmark.circle").frame(maxWidth: .infinity)
                }
                .buttonStyle(.secondary)
            }

            // One row, like the audience: status in words, the count, a reply bound.
            VStack(spacing: 14) {
                Divider().overlay(theme.border)
                HStack(alignment: .top, spacing: 0) {
                    stat("Status", StandingText.standing(p.standing), seal: p.standing.badge?.isTop == true)
                    stat("Collaborations", p.standing.completed.formatted(.number.locale(Locale(identifier: "en_GB"))))
                    stat("Replies", StandingText.replyShort(p.replyMinutes))
                }
            }

            if !p.isBrand, !p.socials.isEmpty {
                // As on the web: each platform's logo over its count, side by side.
                VStack(alignment: .leading, spacing: 12) {
                    Divider().overlay(theme.border)
                    Text("Audience")
                        .controlLabel(size: 10)
                        .foregroundStyle(theme.fgMuted)
                        .accessibilityAddTraits(.isHeader)
                    HStack(spacing: 0) {
                        ForEach(p.socials, id: \.self) { social in
                            Button {
                                if let url = Self.platformURL(social) { openURL(url) }
                            } label: {
                                VStack(spacing: 8) {
                                    Image("Platform-\(social.platform)")
                                        .resizable()
                                        .scaledToFit()
                                        .frame(width: 20, height: 20)
                                        .foregroundStyle(theme.fgMuted)
                                    Text(StandingText.short(social.followers))
                                        .displayFont(22, relativeTo: .title3)
                                        .foregroundStyle(theme.fg)
                                }
                                .frame(maxWidth: .infinity)
                                .contentShape(Rectangle())
                            }
                            .buttonStyle(.plain)
                            .accessibilityLabel("\(Platform.name(social.platform)) @\(social.username): \(StandingText.short(social.followers)) followers")
                        }
                    }
                }
            }

            if let bio = p.bio, !bio.isEmpty {
                VStack(alignment: .leading, spacing: 8) {
                    SectionTitle("About")
                    Text(bio).foregroundStyle(theme.fgMuted)
                }
            }

            VStack(alignment: .leading, spacing: 14) {
                SectionTitle(p.isBrand ? "Open invitations" : "Recent collaborations")
                if p.items.isEmpty {
                    Text("Nothing to show yet.").font(.subheadline).foregroundStyle(theme.fgMuted)
                }
                // Two columns, as on the web.
                LazyVGrid(columns: Self.grid, alignment: .leading, spacing: 20) {
                    ForEach(p.items) { item in
                        let card = PhotoCard(title: item.title, subtitle: item.subtitle, detail: "", seed: item.id,
                                             images: [item.coverUrl].compactMap { $0 }.compactMap(URL.init(string:)), compact: true)
                        if p.isBrand, let route = Self.route(item.code, mine: p.isMe, creator: session.me?.isCreator != false) {
                            NavigationLink(value: route) { card }.buttonStyle(.plain)
                        } else {
                            card
                        }
                    }
                }
            }
        }
        .padding(.horizontal, 20)
        .padding(.top, 2)
        .padding(.bottom, 44)
    }

    /// Creators open the invitation; a brand only its own, on its own page.
    private static func route(_ code: String, mine: Bool, creator: Bool) -> AppRoute? {
        if creator { return .invitation(code) }
        return mine ? .houseInvitation(code) : nil
    }

    @Environment(\.openURL) private var openURL

    private func hero(_ p: Profile) -> some View {
        HStack(alignment: .center, spacing: 18) {
            Button {
                if p.isMe { asksPhoto = true } else if p.imageUrl != nil { enlarged = true }
            } label: {
                Avatar(name: p.name, imageURL: p.imageUrl.flatMap(URL.init(string:)), size: 112)
            }
            .buttonStyle(.plain)
            .accessibilityLabel(p.isMe ? "Change your photo" : "View \(p.name)'s photo")
            VStack(alignment: .leading, spacing: 6) {
                Text(p.name)
                    .displayFont(28)
                    .foregroundStyle(theme.fg)
                    .lineLimit(3)
                    .minimumScaleFactor(0.8)
                Text("@\(p.username)").font(.subheadline).foregroundStyle(theme.fgMuted)
                if let place = p.place { Text(place).font(.subheadline).foregroundStyle(theme.fgMuted) }
                Text(subline(p)).font(.subheadline).foregroundStyle(theme.accent)
                if !p.niches.isEmpty {
                    Text(p.niches.joined(separator: " · "))
                        .controlLabel(size: 10)
                        .foregroundStyle(theme.fgMuted)
                        .padding(.top, 2)
                }
            }
            Spacer(minLength: 0)
        }
        // Close under the bar (user decision 2026-12-18: up a little).
        .padding(.horizontal, 18)
        .padding(.bottom, 18)
        .frame(maxWidth: .infinity)
        // Where the block ends on screen: the wash behind the page follows it.
        .onGeometryChange(for: CGFloat.self) { $0.frame(in: .global).maxY } action: { heroBottom = $0 }
    }

    private func subline(_ p: Profile) -> String {
        if !p.isBrand { return StandingText.audience(p.audience) }
        var parts: [String] = []
        switch p.openInvitations ?? 0 {
        case 0: parts.append("No open invitations right now")
        case 1: parts.append("One open invitation")
        case let n: parts.append("\(n) open invitations")
        }
        if let count = p.locations?.count, count > 1 { parts.append("\(count) locations") }
        return parts.joined(separator: " · ")
    }

    static let grid = [GridItem(.flexible(), spacing: 12, alignment: .top), GridItem(.flexible(), spacing: 12, alignment: .top)]

    private func stat(_ label: String, _ value: String, seal: Bool = false) -> some View {
        VStack(spacing: 8) {
            Text(label).controlLabel(size: 10).foregroundStyle(theme.fgMuted)
            HStack(spacing: 5) {
                if seal { Image(systemName: "crown.fill").font(.footnote).foregroundStyle(theme.accent) }
                Text(value)
                    .displayFont(20, relativeTo: .title3)
                    // Only City Elite stands out: accent with a solid crown (user decision 2026-12-19).
                    .foregroundStyle(seal ? theme.accent : theme.fg)
                    .lineLimit(1)
                    .minimumScaleFactor(0.7)
            }
        }
        .frame(maxWidth: .infinity)
        .accessibilityElement(children: .combine)
    }

    private func load() async {
        do {
            if let api = session.api, session.me != nil {
                profile = try await api.get("profiles/\(username)")
            } else {
                profile = Sample.profile(username)
            }
            failure = nil
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }

    /// A handle's public page (as `platformUrl()` on the web).
    static func platformURL(_ s: Profile.Social) -> URL? {
        let h = s.username.hasPrefix("@") ? String(s.username.dropFirst()) : s.username
        guard let handle = h.addingPercentEncoding(withAllowedCharacters: .urlPathAllowed) else { return nil }
        switch s.platform {
        case "instagram": return URL(string: "https://www.instagram.com/\(handle)/")
        case "tiktok": return URL(string: "https://www.tiktok.com/@\(handle)")
        case "youtube": return URL(string: "https://www.youtube.com/@\(handle)")
        case "facebook": return URL(string: "https://www.facebook.com/\(handle)")
        case "x": return URL(string: "https://x.com/\(handle)")
        default: return nil
        }
    }
}

/// A member's photo, full screen on black; a tap or a swipe down closes it.
struct PhotoViewer: View {
    let url: URL
    let name: String
    let close: () -> Void
    @State private var drag: CGFloat = 0
    /// The black behind thins out as the photo is dragged away.
    private var dimming: Double { 1 - min(0.6, Double(abs(drag)) / 600) }

    var body: some View {
        ZStack {
            Color.black.opacity(dimming).ignoresSafeArea()
            AsyncImage(url: url) { image in
                image.resizable().scaledToFit()
            } placeholder: {
                ProgressView().tint(.white)
            }
            .clipShape(Circle())
            .padding(24)
            .offset(y: drag)
            .accessibilityLabel("\(name)'s photo")
        }
        .contentShape(Rectangle())
        .onTapGesture(perform: close)
        .gesture(DragGesture().onChanged { drag = $0.translation.height }.onEnded { v in
            if abs(v.translation.height) > 120 { close() } else { withAnimation(.snappy) { drag = 0 } }
        })
        .overlay(alignment: .topTrailing) {
            Button(action: close) {
                Image(systemName: "xmark").font(.headline).foregroundStyle(.white).frame(width: 44, height: 44)
            }
            .accessibilityLabel("Close")
            .padding(8)
        }
    }
}
