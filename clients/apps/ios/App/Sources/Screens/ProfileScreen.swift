import DesignSystem
import SwiftUI

/// `GET /profiles/{username}`: a member's public page.
struct Profile: Decodable, Sendable {
    struct Social: Decodable, Sendable, Hashable {
        let platform: String
        let username: String
        let followers: Int
    }

    struct Standing: Decodable, Sendable {
        struct Badge: Decodable, Sendable { let tier: String; let label: String }
        let rated: Int
        let completed: Int
        let badge: Badge?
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

    var isBrand: Bool { type == "brand" }
}

/// The web's words for standing (format.ts): never a score, rate or "%".
enum StandingText {
    static func standing(_ s: Profile.Standing) -> String {
        switch s.badge?.tier {
        case "gold": return "City Elite"
        case "silver": return "Well regarded"
        default: return s.rated < 3 ? "New to the club" : "Building their status"
        }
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

    var body: some View {
        ScrollView {
            if let profile {
                content(profile)
            } else if let failure {
                FormMessage(failure).padding(20)
            } else {
                ProgressView().padding(.top, 60)
            }
        }
        .background(theme.bg)
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            if profile?.isMe == true {
                ToolbarItem(placement: .topBarTrailing) {
                    NavigationLink(value: AppRoute.account) { Text("Edit profile") }
                }
            }
        }
        .task { await load() }
    }

    @ViewBuilder
    private func content(_ p: Profile) -> some View {
        VStack(alignment: .leading, spacing: 24) {
            hero(p)

            if !p.isBrand, !p.socials.isEmpty {
                HStack(spacing: 0) {
                    ForEach(p.socials, id: \.self) { social in
                        Button {
                            if let url = Self.platformURL(social) { openURL(url) }
                        } label: {
                            VStack(spacing: 4) {
                                Text(StandingText.short(social.followers))
                                    .displayFont(22, relativeTo: .title3)
                                    .foregroundStyle(theme.fg)
                                Text(Platform.name(social.platform))
                                    .controlLabel(size: 10)
                                    .foregroundStyle(theme.fgMuted)
                            }
                            .frame(maxWidth: .infinity)
                        }
                        .buttonStyle(.plain)
                        .accessibilityLabel("\(Platform.name(social.platform)) @\(social.username): \(StandingText.short(social.followers)) followers")
                    }
                }
                .padding(.vertical, 14)
                .background(theme.surface, in: TokenShape(theme.radius.lg))
                .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
            }

            VStack(spacing: 0) {
                statement("Status", StandingText.standing(p.standing))
                Divider().overlay(theme.border)
                statement("Collaborations", StandingText.collaborations(p.standing.completed))
                Divider().overlay(theme.border)
                statement("Replies", StandingText.replies(p.replyMinutes))
            }
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }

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
                ForEach(p.items) { item in
                    let card = PhotoCard(title: item.title, subtitle: item.subtitle, detail: "", seed: item.id,
                                         images: [item.coverUrl].compactMap { $0 }.compactMap(URL.init(string:)))
                    if p.isBrand && session.me?.isCreator != false {
                        NavigationLink(value: AppRoute.invitation(item.code)) { card }.buttonStyle(.plain)
                    } else {
                        card
                    }
                }
            }
        }
        .padding(20)
        .padding(.bottom, 24)
    }

    @Environment(\.openURL) private var openURL

    private func hero(_ p: Profile) -> some View {
        HStack(alignment: .center, spacing: 18) {
            Avatar(name: p.name, imageURL: p.imageUrl.flatMap(URL.init(string:)), size: 112)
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
        .padding(18)
        .frame(maxWidth: .infinity)
        .background(alignment: .bottom) {
            // The member's photo, blurred, from the very top of the screen
            // (under the bar) to past the block, where it fades into the page.
            if let url = p.imageUrl.flatMap(URL.init(string:)) {
                ZStack {
                    RemotePhoto(url: url).blur(radius: 40, opaque: true).opacity(0.55)
                    theme.bg.opacity(0.55)
                }
                .padding(.top, -600)
                .padding(.bottom, -72)
                .padding(.horizontal, -20)
                .mask {
                    LinearGradient(
                        stops: [.init(color: .black, location: 0), .init(color: .black, location: 0.82), .init(color: .clear, location: 1)],
                        startPoint: .top, endPoint: .bottom
                    )
                }
                .allowsHitTesting(false)
                .accessibilityHidden(true)
            }
        }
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

    private func statement(_ label: String, _ value: String) -> some View {
        HStack(alignment: .firstTextBaseline, spacing: 16) {
            Text(label).controlLabel(size: 10).foregroundStyle(theme.fgMuted)
            Spacer(minLength: 8)
            Text(value)
                .displayFont(17, relativeTo: .body)
                .multilineTextAlignment(.trailing)
                .foregroundStyle(theme.fg)
        }
        .padding(16)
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
