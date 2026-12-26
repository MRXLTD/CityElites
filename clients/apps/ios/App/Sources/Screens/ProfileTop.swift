import DesignSystem
import SwiftUI

/// How far a profile has moved, for its photo alone: the page itself is not
/// worked out again at every step of a scroll.
@Observable
final class CoverScroll {
    /// The top of the page's content on screen, and where it rests: below the bar.
    var top: CGFloat = 0
    var rest: CGFloat = 0
    /// How far below its resting place; negative once the page has moved up.
    var shift: CGFloat { rest > 0 && top != 0 ? top - rest : 0 }

    /// How much of the photo's height the page has moved over it.
    func moved(_ width: CGFloat) -> CGFloat {
        let clock: CGFloat = max(0, rest - ProfileCover.bar)
        return max(0, -shift) / max(1, width + clock)
    }

    /// The top of the photo fades into black in every theme (user decision 2026-12-26), as long
    /// as the photo is there: 1 at rest, 0 before the name goes under the bar.
    func night(_ width: CGFloat) -> Double { Double(max(0, 1 - moved(width) * 2)) }
}

/// The big photo at the top of a profile (user decision 2026-12-26): from the
/// top of the screen, as wide as the page, sinking into the page's colour where
/// the name stands. Drawn behind the page, so nothing cuts it off. It stays where
/// it is while the page moves over it, blurred more and more on the way, as
/// Discover's map fades; pulled down, it stretches.
struct ProfileCover: View {
    @Environment(\.theme) private var theme
    let photos: [URL]
    let slides: Slides
    let width: CGFloat
    let scroll: CoverScroll
    /// Whether the clock and the buttons stand on black.
    @Binding var isNight: Bool

    /// The bar's height, without the clock: what the photo has behind the buttons.
    static let bar: CGFloat = 44

    /// What the name leaves of the photo below the bar.
    static func room(_ width: CGFloat) -> CGFloat { max(120, width * 0.56 - bar) }

    var body: some View {
        let clock: CGFloat = max(0, scroll.rest - Self.bar)
        let pulled: CGFloat = max(0, scroll.shift)
        // It sinks into the page's colour, half of the way over the first half of the photo,
        // and is gone before the page has passed it; the blur hardly shows at first, so that
        // the face stays a face for a while (user decisions 2026-12-26; the web's
        // --ch-cover-dim and --ch-cover-blur).
        let moved: CGFloat = scroll.moved(width)
        let night: Double = scroll.night(width)
        let sinking: CGFloat = moved < 0.5 ? moved * 0.9 : 0.45 + (moved - 0.5) * 1.4
        let dim: Double = Double(min(1, sinking))
        let blur: CGFloat = 12 * pow(min(1, moved), 1.5)
        let height: CGFloat = width + clock + pulled
        strip(height)
            .frame(width: width, height: height, alignment: .leading)
            .clipped()
            // Opaque: a blur would let the edges go.
            .blur(radius: blur, opaque: true)
            .overlay { theme.bg.opacity(dim) }
            .mask { Self.fade }
            .background { Self.black.opacity(night) }
            .onChange(of: night > 0.5, initial: true) { isNight = night > 0.5 }
            .allowsHitTesting(false)
            .accessibilityHidden(true)
    }

    /// Side by side, moved along by a finger or by themselves.
    private func strip(_ height: CGFloat) -> some View {
        HStack(spacing: 0) {
            ForEach(Array(photos.enumerated()), id: \.offset) { _, url in
                RemotePhoto(url: url).frame(width: width, height: height)
            }
        }
        .offset(x: -slides.across * width)
    }

    /// What the top of the photo fades into.
    private static let black = LinearGradient(
        stops: [.init(color: .black, location: 0), .init(color: .black, location: 0.24), .init(color: .clear, location: 0.5)],
        startPoint: .top, endPoint: .bottom
    )

    /// Soft behind the clock, whole around the face, nearly gone at the foot.
    private static let fade = LinearGradient(
        stops: [
            .init(color: .black.opacity(0.25), location: 0),
            .init(color: .black, location: 0.24),
            .init(color: .black, location: 0.5),
            .init(color: .black.opacity(0.45), location: 0.67),
            .init(color: .black.opacity(0.14), location: 0.83),
            .init(color: .clear, location: 1),
        ],
        startPoint: .top, endPoint: .bottom
    )
}

/// Who it is, on the photo (the web's `ProfileTop` on a phone): status, name,
/// place, niches, accounts, then the numbers in a row. Without a photo the
/// round one with the initials stands above the name.
struct ProfileTop: View {
    @Environment(\.theme) private var theme
    @Environment(\.openURL) private var openURL
    let p: Profile
    let width: CGFloat
    let slides: Slides
    /// The photo was tapped: one's own asks what to do, anybody else's opens.
    let onPhoto: () -> Void

    private var isTop: Bool { p.standing.badge?.isTop == true }

    var body: some View {
        VStack(alignment: .leading, spacing: 0) {
            // The small photos may reach down beside the status.
            part { photo }.zIndex(1)
            part { names }
            if !p.socials.isEmpty { part { accounts.padding(.top, 8) } }
            part { numbers.padding(.top, 18) }
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }

    @ViewBuilder
    private var photo: some View {
        let photos: [URL] = p.gallery
        if photos.isEmpty {
            Button(action: onPhoto) {
                Avatar(name: p.name, imageURL: nil, size: 112, elite: isTop).padding(.top, 8).padding(.bottom, 16)
            }
            .buttonStyle(.plain)
            .disabled(!p.isMe)
            .accessibilityLabel(p.isMe ? "Add a photo" : p.name)
        } else {
            PhotoSwipe(name: p.name, count: photos.count, isMine: p.isMe, size: CGSize(width: width, height: ProfileCover.room(width)), slides: slides, tap: onPhoto)
                .overlay(alignment: .topTrailing) {
                    if photos.count > 1 { PhotoStrip(photos: photos, slides: slides).fixedSize().offset(y: stripTop(photos.count)).padding(.trailing, 14) }
                }
                .padding(.horizontal, -20)
        }
    }

    /// The small photos stand halfway between the buttons and the name, which
    /// begins below the status (user decision 2026-12-26).
    private func stripTop(_ count: Int) -> CGFloat {
        let foot: CGFloat = ProfileCover.room(width) + (p.standing.label == nil ? 0 : 36)
        return max(0, (foot - PhotoStrip.height(count)) / 2)
    }

    @ViewBuilder
    private var names: some View {
        VStack(alignment: .leading, spacing: 6) {
            // Brands have none while brand statuses are off (user decision 2026-12-23).
            if let status = p.standing.label { StatusPill(status, elite: isTop).padding(.bottom, 4) }
            Text(p.name)
                .displayFont(p.name.count > 18 ? 34 : 42, relativeTo: .largeTitle)
                .foregroundStyle(theme.fg)
                .lineLimit(3)
                .minimumScaleFactor(0.7)
                .accessibilityAddTraits(.isHeader)
            if let real = p.realName { Text("(\(real))").font(.body).foregroundStyle(theme.fg) }
            Text(whereabouts).font(.subheadline).foregroundStyle(theme.fgMuted)
            if let intro = p.intro { Text(intro).font(.body).foregroundStyle(theme.fg).padding(.top, 4) }
            if !p.niches.isEmpty {
                Text(p.niches.joined(separator: " · ")).controlLabel(size: 10).foregroundStyle(theme.fgMuted).padding(.top, 6)
            }
            if p.isBrand { StatusPill(open).padding(.top, 8) }
        }
    }

    private var whereabouts: String {
        let count = p.locations?.count ?? 0
        let more = count > max(1, p.locations?.cities.count ?? 0) ? HouseText.count(count, "location", "locations") : nil
        return ["@\(p.username)", p.place, more].compactMap { $0 }.joined(separator: " · ")
    }

    private var open: String {
        let n = p.openInvitations ?? 0
        return n == 0 ? "No open invitations right now" : HouseText.count(n, "open invitation", "open invitations")
    }

    /// The platforms on one line over the whole width (one or two stand together at its
    /// beginning): the logo
    /// and its rounded count, as large as fits (the web's `.ch-accounts`; user decisions
    /// 2026-12-26). A brand's have their names; five are the logos alone.
    private var accounts: some View {
        ViewThatFits(in: .horizontal) {
            accounts(size: 17)
            accounts(size: 15)
            accounts(size: 13.5)
            accounts(size: 12)
            accounts(size: 10.5)
        }
    }

    private func accounts(size: CGFloat) -> some View {
        let isNear: Bool = p.socials.count < 3
        return HStack(spacing: isNear ? 28 : 0) {
            ForEach(Array(p.socials.enumerated()), id: \.offset) { i, social in
                if i > 0, !isNear { Spacer(minLength: size) }
                account(social, size: size)
            }
            if isNear { Spacer(minLength: 0) }
        }
    }

    /// What stands beside the logo.
    private func words(_ social: Profile.Social) -> String? {
        if let followers = social.followers { return StandingText.short(followers) }
        return p.socials.count < 5 ? Platform.name(social.platform) : nil
    }

    private func account(_ social: Profile.Social, size: CGFloat) -> some View {
        let whose = "\(Platform.name(social.platform)) @\(social.username)"
        let label: String = social.followers.map { "\(whose): \(StandingText.short($0)) followers" } ?? whose
        let icon: CGFloat = words(social) == nil ? 22 : size * 1.1
        return Button {
            if let url = ProfileScreen.platformURL(social) { openURL(url) }
        } label: {
            HStack(spacing: size * 0.45) {
                Image("Platform-\(social.platform)")
                    .resizable()
                    .scaledToFit()
                    .frame(width: icon, height: icon)
                    .foregroundStyle(theme.fgMuted)
                if let text = words(social) {
                    Text(text)
                        .displayFont(size, relativeTo: .headline)
                        .foregroundStyle(theme.fg)
                        .lineLimit(1)
                        .fixedSize()
                }
            }
            .frame(minWidth: 32, minHeight: 44)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(label)
    }

    /// Never a score (a brand's stars excepted, user decision 2026-12-25): the count and a reply bound.
    private var numbers: some View {
        HStack(alignment: .top, spacing: 12) {
            if p.isBrand {
                stat("Rating", p.rating?.label ?? "New")
                Spacer(minLength: 0)
            }
            stat("Collaborations", p.standing.completed.formatted(.number.locale(Locale(identifier: "en_GB"))))
            Spacer(minLength: 0)
            stat("Replies", StandingText.replyShort(p.replyMinutes))
            if !p.isBrand {
                Spacer(minLength: 0)
                stat("Audience", StandingText.short(p.audience ?? 0))
            }
        }
    }

    private func stat(_ label: String, _ value: String) -> some View {
        VStack(alignment: .leading, spacing: 7) {
            Text(label).controlLabel(size: 10).foregroundStyle(theme.fgMuted)
            Text(value).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
        }
        .lineLimit(1)
        .minimumScaleFactor(0.7)
        .accessibilityElement(children: .combine)
    }
}
