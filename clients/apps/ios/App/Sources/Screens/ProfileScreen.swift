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
    /// Their own name, for a creator known by another one.
    var realName: String? = nil
    let imageUrl: String?
    /// The same photo, larger, where there is one: for the big one at the top.
    var photoUrl: String? = nil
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
    /// For a brand: this creator is on its own list (nil for everybody else).
    var saved: Bool? = nil

    var isBrand: Bool { type == "brand" }
    var largestPhoto: URL? { (photoUrl ?? imageUrl).url }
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

/// A member's profile (the web's /{username}): the big photo with who it is
/// (`ProfileTop`), and their recent work.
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
    @State private var scroll = CoverScroll()
    @State private var width: CGFloat = 393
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
        .onGeometryChange(for: CGSize.self) { CGSize(width: $0.size.width, height: $0.safeAreaInsets.top) } action: { size in
            width = size.width
            scroll.rest = size.height
        }
        .background {
            ZStack(alignment: .top) {
                theme.bg
                if let url = profile?.largestPhoto { ProfileCover(url: url, width: width, scroll: scroll) }
            }
            .ignoresSafeArea()
        }
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            if let profile, profile.isMe {
                // Nobody else sees a brand's page before it is approved.
                if session.me?.brandWaiting != true { ToolbarItem(placement: .topBarTrailing) { share(profile) } }
                ToolbarItem(placement: .topBarTrailing) {
                    NavigationLink(value: AppRoute.account) { Text("Edit") }
                }
            }
        }
        // Invite, the heart, Share, then the three dots (user decision 2026-12-26).
        .moreActions(on: member, report: "Report \(profile?.name ?? username)", about: .profile(username: username), blocked: { dismiss() }) {
            if profile?.canInvite == true, session.me?.isBrand == true {
                ToolbarItem(placement: .topBarTrailing) { Button("Invite") { inviting = true } }
            }
            if let profile, let saved = profile.saved {
                ToolbarItem(placement: .topBarTrailing) { SaveButton(username: profile.username, name: profile.name, saved: saved) }
            }
            if let profile, !profile.isMe { ToolbarItem(placement: .topBarTrailing) { share(profile) } }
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
        .onChange(of: photoItem) { Task { await openPhoto() } }
        .framesProfilePhoto($picked) { jpeg in Task { await upload(jpeg) } }
        .fullScreenCover(isPresented: $enlarged) {
            if let url = profile?.largestPhoto {
                PhotoViewer(url: url, name: profile?.name ?? "") { enlarged = false }
            }
        }
    }

    private func share(_ profile: Profile) -> some View {
        ShareLink(item: AppConfig.profileLink(profile.username), subject: Text(profile.name)) {
            Image(systemName: "square.and.arrow.up")
        }
        .accessibilityLabel("Share profile")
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
            part {
                ProfileTop(p: p, width: width) {
                    if p.isMe { asksPhoto = true } else if p.imageUrl != nil { enlarged = true }
                }
                // Where the page stands: the photo behind it follows.
                .onGeometryChange(for: CGFloat.self) { $0.frame(in: .global).minY } action: { scroll.top = $0 }
            }

            if let invited {
                NavigationLink(value: AppRoute.booking(invited)) {
                    Label("Invitation sent", systemImage: "checkmark.circle").frame(maxWidth: .infinity)
                }
                .buttonStyle(.secondary)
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
        .padding(.bottom, 44)
    }

    /// Creators open the invitation; a brand only its own, on its own page.
    private static func route(_ code: String, mine: Bool, creator: Bool) -> AppRoute? {
        if creator { return .invitation(code) }
        return mine ? .houseInvitation(code) : nil
    }

    static let grid = [GridItem(.flexible(), spacing: 12, alignment: .top), GridItem(.flexible(), spacing: 12, alignment: .top)]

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
            part { arrow("chevron.left", "Previous page", to: page - 1) }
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
            part { arrow("chevron.right", "Next page", to: page + 1) }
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
