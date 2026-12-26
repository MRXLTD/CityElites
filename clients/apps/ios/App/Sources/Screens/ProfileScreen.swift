import DesignSystem
import PhotosUI
import SwiftUI

/// `GET /profiles/{username}`: a member's public page.
struct Profile: Decodable, Sendable {
    struct Social: Decodable, Sendable, Hashable {
        let platform: String
        let username: String
        let followers: Int
        /// They have shown that the account is theirs.
        var proven: Bool? = nil
    }

    struct Standing: Decodable, Sendable {
        let completed: Int
        /// The status in words; none for brands while brand statuses are off.
        let label: String?
        let badge: MemberCardData.Badge?
    }

    /// What creators gave a brand, from three ratings on ("4.9/5"); before that it is new.
    struct Stars: Decodable, Sendable {
        let label: String?
        let count: Int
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
    let rating: Stars?
    let replyMinutes: Int?
    var items: [Item]
    /// How many pages of nine there are.
    let pages: Int?
    let isMe: Bool
    let canInvite: Bool?
    /// A creator's trips ahead; none for brands.
    var trips: [Trip]? = nil
    /// For a brand: this creator is on its own list (nil for everybody else).
    var saved: Bool? = nil

    var isBrand: Bool { type == "brand" }
}

/// The web's words for status (format.ts): never a score, rate or "%".
enum StandingText {
    static let statuses = ["member": "Member", "insider": "Insider", "club": "Club", "city_elite": "City Elite"]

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
        n <= 0 ? "Collaborations to come" : HouseText.count(n, "collaboration", "collaborations")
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
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let username: String

    @State private var profile: Profile?
    @State private var failure: String?
    /// Nobody by that name, or somebody who does not see this member any more.
    @State private var isGone = false
    /// The open page of past collaborations or open invitations (nine at a time; user decision 2026-12-25).
    @State private var page = 1
    @State private var turning = false
    /// The bottom of the profile block on screen (global), as it scrolls.
    @State private var heroBottom: CGFloat = 0
    /// Tapping the photo (user decision 2026-12-19): your own offers to change
    /// it, anyone else's opens it large.
    @State private var asksPhoto = false
    @State private var picksPhoto = false
    @State private var photoItem: PhotosPickerItem?
    @State private var picked: PickedPhoto?
    @State private var enlarged = false
    /// Brands: the invite sheet, then the booking it made.
    @State private var inviting = false
    @State private var invited: String?

    var body: some View {
        PageScrollView {
            if let profile {
                content(profile)
            } else if isGone {
                EmptyList(systemImage: "person", title: "Nobody here", message: "This profile doesn’t exist any more.").padding(20)
            } else if let failure {
                FormMessage(failure).padding(20)
            } else {
                ProgressView().padding(.top, 60)
            }
        }
        .topGlass()
        .background {
            // The member's photo as a boundless wash behind the whole screen
            // (user decision 2026-12-18): from the very top (under the bar),
            // the full width, blurred past recognition, fading into the page
            // just below the profile block, and scrolling with it. Drawn
            // behind the page, never inside the block, so nothing cuts its edges.
            ZStack(alignment: .top) {
                theme.bg
                if let url = profile?.imageUrl.url, heroBottom > 0 {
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
            } else {
                if let profile, let saved = profile.saved {
                    ToolbarItem(placement: .topBarTrailing) { SaveButton(username: profile.username, name: profile.name, saved: saved) }
                }
                if profile?.canInvite == true, session.me?.isBrand == true {
                    ToolbarItem(placement: .topBarTrailing) { Button("Invite") { inviting = true } }
                }
            }
        }
        .moreActions(on: member, report: "Report \(profile?.name ?? username)", about: .profile(username: username)) { dismiss() }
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
        .onChange(of: photoItem) { Task { await openPhoto() } }
        .framesProfilePhoto($picked) { jpeg in Task { await upload(jpeg) } }
        .fullScreenCover(isPresented: $enlarged) {
            if let url = profile?.imageUrl.url {
                PhotoViewer(url: url, name: profile?.name ?? "") { enlarged = false }
            }
        }
    }

    /// Somebody else, whom the "…" is about.
    private var member: Member? {
        guard let profile, !profile.isMe else { return nil }
        return Member(username: profile.username, name: profile.name, canBeBlocked: session.shown?.isBrand != profile.isBrand)
    }

    private func openPhoto() async {
        guard let item = photoItem else { return }
        photoItem = nil
        picked = await PickedPhoto(item)
        if picked == nil { failure = PickedPhoto.unusable }
    }

    private func upload(_ jpeg: Data) async {
        do {
            _ = try await AccountAPI.photo(jpeg, session)
            await load()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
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
                    // Brands have none while brand statuses are off (user decision 2026-12-23).
                    if let status = p.standing.label { stat("Status", status, seal: p.standing.badge?.isTop == true) }
                    if p.isBrand { stat("Rating", p.rating?.label ?? "New") }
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
                                        .overlay(alignment: .bottomTrailing) { if social.proven == true { tick } }
                                    Text(StandingText.short(social.followers))
                                        .displayFont(22, relativeTo: .title3)
                                        .foregroundStyle(theme.fg)
                                }
                                .frame(maxWidth: .infinity)
                                .contentShape(Rectangle())
                            }
                            .buttonStyle(.plain)
                            .accessibilityLabel("\(Platform.name(social.platform)) @\(social.username): \(StandingText.short(social.followers)) followers" + (social.proven == true ? ". Confirmed as their own" : ""))
                        }
                    }
                }
            }

            // Where they are going (user decision 2026-12-25); on your own page to add to.
            if !p.isBrand, p.isMe {
                TripsSection()
            } else if let trips = p.trips, !trips.isEmpty {
                VStack(alignment: .leading, spacing: 14) {
                    SectionTitle("Trips")
                    VStack(spacing: 0) {
                        ForEach(trips) { trip in
                            if trip.id != trips.first?.id { Divider().overlay(theme.border) }
                            TripRow(place: trip.place, days: trip.days)
                        }
                    }
                    .background(theme.surface, in: TokenShape(theme.radius.lg))
                    .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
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
                .opacity(turning ? 0.5 : 1)
                if let pages = p.pages, pages > 1 {
                    PageNumbers(page: page, pages: pages) { n in Task { await turn(to: n) } }
                        .disabled(turning)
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
                Avatar(name: p.name, imageURL: p.imageUrl.url, size: 112, elite: p.standing.badge?.isTop == true)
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
                if p.isBrand, let count = p.locations?.count, count > 1 {
                    Text(HouseText.count(count, "location", "locations")).font(.subheadline).foregroundStyle(theme.fgMuted)
                }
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

    /// A creator's audience, or a brand's open invitations in words, as on the web.
    private func subline(_ p: Profile) -> String {
        guard p.isBrand else { return StandingText.audience(p.audience) }
        let open = p.openInvitations ?? 0
        return open == 0 ? "No open invitations right now" : HouseText.count(open, "open invitation", "open invitations")
    }

    /// On the logo of an account they have shown to be theirs (user decision 2026-12-25).
    private var tick: some View {
        Image(systemName: "checkmark")
            .font(.system(size: 7, weight: .black))
            .foregroundStyle(theme.actionFg)
            .frame(width: 13, height: 13)
            .background(theme.accent, in: Circle())
            .overlay { Circle().stroke(theme.bg, lineWidth: 1.5) }
            .offset(x: 6, y: 4)
    }

    static let grid = [GridItem(.flexible(), spacing: 12, alignment: .top), GridItem(.flexible(), spacing: 12, alignment: .top)]

    private func stat(_ label: String, _ value: String, seal: Bool = false) -> some View {
        VStack(spacing: 8) {
            Text(label).controlLabel(size: 10).foregroundStyle(theme.fgMuted)
            HStack(spacing: 5) {
                if seal { LogoMark(crown: theme.accent, bar: theme.accent).frame(height: 12) }
                Text(value)
                    .displayFont(20, relativeTo: .title3)
                    // Only City Elite stands out: accent with the logo's crown (user decision 2026-12-23).
                    .foregroundStyle(seal ? theme.accent : theme.fg)
                    .lineLimit(1)
                    .minimumScaleFactor(0.7)
            }
        }
        .frame(maxWidth: .infinity)
        .accessibilityElement(children: .combine)
    }

    private func turn(to n: Int) async {
        guard let api = session.api, session.me != nil else { return }
        turning = true
        defer { turning = false }
        do {
            let next: Profile = try await api.get("profiles/\(username)?page=\(n)")
            profile?.items = next.items
            page = n
        } catch {
            session.handle(error)
        }
    }

    private func load() async {
        do {
            if let api = session.api, session.me != nil {
                profile = try await api.get("profiles/\(username)?page=\(page)")
            } else {
                profile = Sample.profile(username)
            }
            failure = nil
            isGone = false
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            isGone = (error as? APIError)?.status == 404
            if isGone { profile = nil }
            failure = error.localizedDescription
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

/// Pages of a long list: the numbers around the open one, first and last, and an arrow each way (the web's `Pages`).
struct PageNumbers: View {
    @Environment(\.theme) private var theme
    let page: Int
    let pages: Int
    let open: (Int) -> Void

    /// 0 stands for a gap.
    static func numbers(_ page: Int, of pages: Int) -> [Int] {
        let near = Set([1, page - 1, page, page + 1, pages]).filter { $0 >= 1 && $0 <= pages }.sorted()
        var shown: [Int] = []
        for n in near {
            if let last = shown.last, n - last > 1 { shown.append(n - last == 2 ? n - 1 : 0) }
            shown.append(n)
        }
        return shown
    }

    var body: some View {
        HStack(spacing: 2) {
            arrow("chevron.left", "Previous page", to: page - 1)
            ForEach(Array(Self.numbers(page, of: pages).enumerated()), id: \.offset) { _, n in
                if n == 0 {
                    Text("…").foregroundStyle(theme.fgMuted).frame(width: 24).accessibilityHidden(true)
                } else {
                    Button { open(n) } label: {
                        Text("\(n)")
                            .displayFont(15, relativeTo: .subheadline)
                            .foregroundStyle(n == page ? theme.actionFg : theme.fgMuted)
                            .frame(width: 44, height: 44)
                            .background(n == page ? theme.action : Color.clear, in: Circle())
                            .contentShape(Circle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel("Page \(n)")
                    .accessibilityAddTraits(n == page ? .isSelected : [])
                }
            }
            arrow("chevron.right", "Next page", to: page + 1)
        }
        .frame(maxWidth: .infinity)
    }

    private func arrow(_ symbol: String, _ label: String, to n: Int) -> some View {
        let there = n >= 1 && n <= pages
        return Button { open(n) } label: {
            Image(systemName: symbol).font(.system(size: 15, weight: .semibold)).foregroundStyle(theme.fg).frame(width: 44, height: 44).contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .disabled(!there)
        .opacity(there ? 1 : 0.35)
        .accessibilityLabel(label)
    }
}
