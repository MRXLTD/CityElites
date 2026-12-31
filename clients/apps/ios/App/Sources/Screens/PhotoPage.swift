import DesignSystem
import SwiftUI

/// An opened booking or invitation (user decision 2026-12-30, picture 2A; the web's `usePhotoTop`):
/// its photos fill the top of the screen as on a profile, blurred more and more as the page
/// moves over them, and the title, the date and the status stand at their foot.
struct PhotoPage<Content: View>: View {
    @Environment(\.theme) private var theme
    let photos: [URL]
    /// Greyscale: not open to this member.
    var muted = false
    /// Nothing there yet, or what went wrong.
    var isReady = true
    let title: String
    var detail: String?
    var tag: AnyView?
    /// Whose it is and what kind, above the title.
    var eyebrow = ""
    /// What matters most, each with its icon, in place of `detail` (user decision 2026-12-30).
    var facts: [PhotoCard.Fact] = []
    @ViewBuilder let content: () -> Content

    @State private var scroll = CoverScroll()
    @State private var slides = Slides()
    @State private var width: CGFloat = 393
    @State private var enlarged = false

    var body: some View {
        PageScrollView {
            if isReady { page } else { LoadingDetail(room: ProfileCover.room(width)) }
        }
        .topGlass()
        .onGeometryChange(for: CGSize.self) { CGSize(width: $0.size.width, height: $0.safeAreaInsets.top) } action: { size in
            width = size.width
            scroll.rest = size.height
        }
        .background { behind }
        .navigationBarTitleDisplayMode(.inline)
        .fullScreenCover(isPresented: $enlarged) {
            PhotoGallery(photos: photos, start: slides.index, name: title) { enlarged = false }
        }
    }

    private var behind: some View {
        ZStack(alignment: .top) {
            theme.bg
            if !photos.isEmpty { ProfileCover(photos: photos, slides: slides, width: width, scroll: scroll).saturation(muted ? 0 : 1) }
        }
        .ignoresSafeArea()
    }

    private var page: some View {
        VStack(alignment: .leading, spacing: 20) {
            part { head }
            content()
        }
        .padding(.horizontal, 20)
        .padding(.bottom, 44)
        .frame(maxWidth: .infinity, alignment: .leading)
        .onGeometryChange(for: CGFloat.self) { $0.frame(in: .global).minY } action: { scroll.top = $0 }
    }

    private var head: some View {
        VStack(alignment: .leading, spacing: 8) {
            if !photos.isEmpty { photo }
            if let tag { tag.fixedSize() }
            if !eyebrow.isEmpty { Text(eyebrow).controlLabel(size: 11).foregroundStyle(theme.fgMuted).lineLimit(1) }
            Text(title)
                .displayFont(title.count > 26 ? 30 : 34, relativeTo: .largeTitle)
                .foregroundStyle(theme.fg)
                .fixedSize(horizontal: false, vertical: true)
                .accessibilityAddTraits(.isHeader)
            if !facts.isEmpty {
                PhotoFacts(facts, all: true).foregroundStyle(theme.fg)
            } else if let detail {
                Text(detail).font(.body).foregroundStyle(theme.fg)
            }
        }
    }

    private var photo: some View {
        let room: CGFloat = ProfileCover.room(width)
        return PhotoSwipe(name: title, count: photos.count, isMine: false, size: CGSize(width: width, height: room), slides: slides) { enlarged = true }
            .overlay(alignment: .topTrailing) {
                if photos.count > 1 {
                    PhotoStrip(photos: photos, slides: slides).fixedSize()
                        .offset(y: max(0, (room - PhotoStrip.height(photos.count)) / 2))
                        .padding(.trailing, 14)
                }
            }
            .padding(.horizontal, -20)
    }
}

/// The other side on an opened page: a plain line below the photo, the way to
/// their profile (user decision 2026-12-30; the web's `PersonLine`).
struct PersonLine: View {
    @Environment(\.theme) private var theme
    let name: String
    let image: URL?
    var elite = false
    var detail: String?
    var platforms: [String] = []
    /// "4.9/5", a brand's.
    var rating: String?
    var badge: MemberCardData.Badge?
    let username: String

    var body: some View {
        NavigationLink(value: AppRoute.profile(username)) {
            HStack(spacing: 12) {
                Avatar(name: name, imageURL: image, size: 48, elite: elite)
                VStack(alignment: .leading, spacing: 3) {
                    HStack(spacing: 4) {
                        Text(name).displayFont(18, relativeTo: .headline).foregroundStyle(theme.fg).lineLimit(1)
                        Image(systemName: "chevron.right").font(.caption.weight(.semibold)).foregroundStyle(theme.fgSubtle).accessibilityHidden(true)
                    }
                    if let detail {
                        HStack(spacing: 8) {
                            Text(detail).font(.subheadline).foregroundStyle(theme.fgMuted)
                            ForEach(platforms.filter(Platform.all.contains), id: \.self) { p in
                                Image("Platform-\(p)").resizable().scaledToFit().frame(width: 15, height: 15).foregroundStyle(theme.fgMuted)
                                    .accessibilityLabel(Platform.name(p))
                            }
                        }
                    }
                }
                Spacer(minLength: 8)
                if let rating { VerifiedRating(rating) }
                StatusTag(badge: badge)
            }
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityElement(children: .combine)
    }
}

/// "4.9/5" and the ribbon with a tick after it, never a star (user decision
/// 2026-12-30: a star beside "5/5" reads as five photos).
struct VerifiedRating: View {
    @Environment(\.theme) private var theme
    let value: String
    var size: CGFloat = 15

    init(_ value: String, size: CGFloat = 15) {
        self.value = value
        self.size = size
    }

    var body: some View {
        HStack(spacing: 4) {
            Text(value).displayFont(size, relativeTo: .subheadline)
            Image(systemName: "checkmark.seal.fill").font(.system(size: size * 0.95)).foregroundStyle(theme.accent)
        }
        .foregroundStyle(theme.fg)
        .lineLimit(1)
        .fixedSize()
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(tr("Rating \(value)"))
    }
}

/// A title and what stands below it, to read as it is (never folded away on a
/// booking, user decision 2026-12-30).
struct TextBlock: View {
    @Environment(\.theme) private var theme
    let title: String
    let text: String
    var more: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionTitle(title)
            if !text.isEmpty { Text(text).foregroundStyle(theme.fgMuted) }
            if let more { Text(more).foregroundStyle(theme.fgMuted) }
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }

    /// "What to show": the brand's words, and the languages it may be in.
    static func brief(_ brief: String?, _ languages: [Invitation.Language]?, title: String = tr("What to show")) -> TextBlock? {
        let spoken: String? = InvitationText.languages((languages ?? []).map(\.name))
        guard brief?.isEmpty == false || spoken != nil else { return nil }
        return TextBlock(title: title, text: brief ?? "", more: spoken)
    }
}

/// The same four answers on an invitation and a booking, in the same words
/// (the web's `facts.tsx`).
enum AgreedFacts {
    /// Longer than this does not fit a tile: it stands in the list below.
    private static let short = 60

    /// A single short reward says all of it on its tile.
    static func fits(_ rewards: [Invitation.Reward]) -> Bool {
        guard rewards.count == 1, let one = rewards.first else { return false }
        return one.details.count <= short && !["custom", "gift_card"].contains(one.type)
    }

    static func receive(_ rewards: [Invitation.Reward], brand: Bool) -> Fact {
        Fact(brand ? tr("They receive") : tr("You receive"), systemImage: "gift",
             value: rewards.map { InvitationText.reward($0.type) }.joined(separator: " + "),
             detail: fits(rewards) ? rewards.first?.details : nil)
    }

    /// "1 Reel, 3 Stories", "Within 14 days"; `due` once there is a date.
    static func create(type: String?, summary: String?, days: Int?, brand: Bool, due: String? = nil) -> Fact {
        let label: String = brand ? tr("They create") : tr("You create")
        if type == "attendance" { return Fact(label, systemImage: "camera", value: tr("Nothing"), detail: brand ? tr("They only come along") : tr("You only come along")) }
        if type == "gift" { return Fact(label, systemImage: "camera", value: tr("Nothing"), detail: tr("A gift, no strings")) }
        return Fact(label, systemImage: "camera", value: summary ?? (type == "advertisement" ? tr("An advertisement") : tr("An honest review")), detail: due ?? InvitationText.deadline(days))
    }

    static var remote: Fact { Fact(tr("Where"), systemImage: "point.topleft.down.to.point.bottomright.curvepath", value: tr("Remote"), detail: tr("Nobody has to travel")) }

    static func place(_ label: String, lat: Double?, lng: Double?, address: String) -> Fact {
        Fact(tr("Where"), systemImage: "mappin.and.ellipse", value: label, action: AnyView(Directions(lat: lat, lng: lng, address: address)))
    }
}

/// Opens the member's own maps: which one, they choose.
struct Directions: View {
    @Environment(\.openURL) private var openURL
    let lat: Double?
    let lng: Double?
    let address: String
    @State private var asks = false

    var body: some View {
        if let lat, let lng {
            Button { asks = true } label: { Label(tr("Directions"), systemImage: "arrow.triangle.turn.up.right.diamond").labelStyle(.titleAndIcon) }
                .buttonStyle(.secondaryCompact)
                .confirmationDialog(tr("Directions"), isPresented: $asks, titleVisibility: .visible) {
                    Button(tr("Apple Maps")) { go("https://maps.apple.com/?daddr=\(lat),\(lng)") }
                    Button(tr("Google Maps")) { go("https://www.google.com/maps/dir/?api=1&destination=\(lat),\(lng)") }
                    Button(tr("Waze")) { go("https://waze.com/ul?ll=\(lat),\(lng)&navigate=yes") }
                } message: { Text(address) }
        }
    }

    private func go(_ link: String) { if let url = URL(string: link) { openURL(url) } }
}
