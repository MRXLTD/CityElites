import DesignSystem
import SwiftUI

/// `GET /profiles/{username}`: a member's public page.
struct Profile: Decodable, Sendable {
    struct Social: Decodable, Sendable, Hashable {
        let platform: String
        let username: String
        /// None for a brand's: they are links.
        let followers: Int?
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

    struct Photo: Decodable, Sendable {
        let imageUrl: String?
        let photoUrl: String?
    }

    /// What they say about themselves; nil while there is nothing (user decision 2026-12-26).
    struct About: Decodable, Sendable {
        struct Answer: Decodable, Sendable { let key: String; let question: String; let answer: String }
        struct Detail: Decodable, Sendable { let key: String; let label: String; let value: String }
        struct Hours: Decodable, Sendable { let days: String; let time: String }
        struct Link: Decodable, Sendable { let name: String; let url: String }
        let answers: [Answer]
        let details: [Detail]
        let hours: [Hours]
        let links: [Link]
        let more: String?
    }

    /// Whom a member has worked with, as the Club shows creators: a brand's creators, a creator's brands.
    struct Person: Decodable, Sendable, Identifiable {
        let username: String
        let name: String
        let imageUrl: String?
        let city: String?
        /// None for a brand.
        let audience: Int?
        /// A creator's status in words, a brand's stars or "New".
        let status: String
        let elite: Bool
        var id: String { username }
    }

    struct Collaborators: Decodable, Sendable {
        let total: Int
        let page: Int
        let pages: Int
        let people: [Person]
    }

    let type: String
    let username: String
    let name: String
    /// Their own name, for a creator known by another one.
    var realName: String? = nil
    let imageUrl: String?
    /// The same photo, larger, where there is one: for the big one at the top.
    var photoUrl: String? = nil
    /// Up to five, the main one first.
    var photos: [Photo]? = nil
    /// One sentence under the name.
    var intro: String? = nil
    var about: About? = nil
    /// Whom they have worked with, the latest first.
    var collaborators: Collaborators? = nil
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
    /// Every photo, as large as there is one.
    var gallery: [URL] {
        let all = (photos ?? []).compactMap { ($0.photoUrl ?? $0.imageUrl).url }
        return all.isEmpty ? [(photoUrl ?? imageUrl).url].compactMap { $0 } : all
    }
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
    private enum Tab: Hashable { case work, about }

    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(\.openRoute) private var openRoute
    @Environment(\.scenePhase) private var phase
    @Environment(\.accessibilityReduceMotion) private var reducesMotion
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
    @State private var slides = Slides()
    /// The clock and the buttons stand on the photo's black top.
    @State private var isNight = false
    /// About comes first; while it is empty the page opens on Collaborations (user decision 2026-12-26).
    @State private var tab: Tab = .about
    /// The collaborators after the first page.
    @State private var others: [Profile.Person] = []
    @State private var peoplePage = 1
    /// Tapping the photo: your own asks whether to look at it or change it, anyone
    /// else's opens (user decision 2026-12-26).
    @State private var asksPhoto = false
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
        .topGlass(night: { hasNight ? scroll.night(width) : 0 })
        .toolbarColorScheme(hasNight && isNight ? .dark : nil, for: .navigationBar)
        .onGeometryChange(for: CGSize.self) { CGSize(width: $0.size.width, height: $0.safeAreaInsets.top) } action: { size in
            width = size.width
            scroll.rest = size.height
        }
        .background {
            ZStack(alignment: .top) {
                theme.bg
                if let photos = profile?.gallery, !photos.isEmpty { ProfileCover(photos: photos, slides: slides, width: width, scroll: scroll, isNight: $isNight) }
            }
            .ignoresSafeArea()
        }
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            if let profile, profile.isMe {
                // Nobody else sees a brand's page before it is approved.
                if session.me?.brandWaiting != true { ToolbarItem(placement: .topBarTrailing) { share(profile) } }
                ToolbarItem(placement: .topBarTrailing) {
                    NavigationLink(value: AppRoute.account) { Text("Edit") }.tint(barTheme.accent)
                }
            }
        }
        // Invite, the heart, Share, then the three dots (user decision 2026-12-26).
        .moreActions(on: member, report: "Report \(profile?.name ?? username)", about: .profile(username: username), blocked: { dismiss() }) {
            if profile?.canInvite == true, session.me?.isBrand == true {
                ToolbarItem(placement: .topBarTrailing) { Button("Invite") { inviting = true }.tint(barTheme.accent) }
            }
            if let profile, let saved = profile.saved {
                ToolbarItem(placement: .topBarTrailing) { SaveButton(username: profile.username, name: profile.name, saved: saved, brand: profile.isBrand).environment(\.theme, barTheme) }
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
            Button("View photo") { enlarged = true }
            Button("Change photo") { openRoute(.account) }
        }
        .fullScreenCover(isPresented: $enlarged) {
            PhotoGallery(photos: profile?.gallery ?? [], start: slides.index, name: profile?.name ?? "") { enlarged = false }
        }
        .task(id: slidesOn) { await slide() }
    }

    /// In a light theme the photo's top is black all the same (user decision 2026-12-26).
    private var hasNight: Bool { !theme.isDark && profile?.gallery.isEmpty == false }
    private var barTheme: Theme { hasNight && isNight ? theme.dark : theme }

    /// Whether the photos move on by themselves.
    private var slidesOn: Bool { (profile?.gallery.count ?? 0) > 1 && !slides.isStopped && !reducesMotion }

    /// Every five seconds, while somebody can see it.
    private func slide() async {
        guard slidesOn else { return }
        while true {
            guard (try? await Task.sleep(for: .seconds(5))) != nil else { return }
            let count = profile?.gallery.count ?? 0
            guard count > 1, phase == .active, !enlarged, !asksPhoto, scroll.shift > -width / 2 else { continue }
            slides.glide(to: (slides.index + 1) % count)
        }
    }

    private func share(_ profile: Profile) -> some View {
        ShareLink(item: AppConfig.profileLink(profile.username), subject: Text(profile.name)) {
            Image(systemName: "square.and.arrow.up")
        }
        .tint(barTheme.accent)
        .accessibilityLabel("Share profile")
    }

    /// Somebody else, whom the "…" is about.
    private var member: Member? {
        guard let profile, !profile.isMe else { return nil }
        return Member(username: profile.username, name: profile.name, canBeBlocked: session.shown?.isBrand != profile.isBrand)
    }

    @ViewBuilder
    private func content(_ p: Profile) -> some View {
        VStack(alignment: .leading, spacing: 24) {
            part {
                ProfileTop(p: p, width: width, slides: slides) {
                    if !p.isMe {
                        enlarged = true
                    } else if p.gallery.isEmpty {
                        openRoute(.account)
                    } else {
                        asksPhoto = true
                    }
                }
                // Where the page stands: the photo behind it follows.
                .onGeometryChange(for: CGFloat.self) { $0.frame(in: .global).minY } action: { scroll.top = $0 }
                .padding(.horizontal, 20)
            }

            if let invited {
                NavigationLink(value: AppRoute.booking(invited)) {
                    Label("Invitation sent", systemImage: "checkmark.circle").frame(maxWidth: .infinity)
                }
                .buttonStyle(.secondary)
                .padding(.horizontal, 20)
            }

            // Visitors have the tabs only when About has something in it.
            if p.about != nil || p.isMe {
                SwipePages("What to see", selection: $tab, options: [(value: Tab.about, label: "About"), (value: Tab.work, label: "Collaborations")], width: width) { open in
                    open == .work ? AnyView(work(p)) : AnyView(AboutTab(p: p))
                }
            } else {
                part { work(p).padding(.horizontal, 20) }
            }
        }
        .padding(.bottom, 44)
    }

    /// What they did lately (a brand: its open invitations), then whom they have worked with.
    private func work(_ p: Profile) -> some View {
        VStack(alignment: .leading, spacing: 32) {
            VStack(alignment: .leading, spacing: 14) {
                SectionTitle(p.isBrand ? "Open invitations" : "Recent collaborations")
                if p.items.isEmpty {
                    Text("Nothing to show yet.").font(.subheadline).foregroundStyle(theme.fgMuted)
                }
                part { TwoColumns(items: p.items, spacing: 20) { item in self.item(item, p) } }
                    .opacity(turning ? 0.5 : 1)
                if let pages = p.pages, pages > 1 {
                    PageNumbers(page: page, pages: pages) { n in Task { await turn(to: n) } }
                        .disabled(turning)
                }
            }
            if let all = p.collaborators, !all.people.isEmpty { part { people(all) } }
        }
    }

    @ViewBuilder
    private func item(_ item: Profile.Item, _ p: Profile) -> some View {
        let card = PhotoCard(title: item.title, subtitle: item.subtitle, detail: "", seed: item.id,
                             images: [item.coverUrl].compactMap { $0 }.compactMap(URL.init(string:)), compact: true)
        if p.isBrand, let route = Self.route(item.code, mine: p.isMe, creator: session.me?.isCreator != false) {
            NavigationLink(value: route) { card }.buttonStyle(.plain)
        } else {
            card
        }
    }

    /// Who completed a collaboration with them, on the Club's cards (user decisions 2026-12-26).
    private func people(_ all: Profile.Collaborators) -> some View {
        VStack(alignment: .leading, spacing: 14) {
            SectionTitle("Collaborators")
            TwoColumns(items: all.people + others, spacing: 12) { person in
                NavigationLink(value: AppRoute.profile(person.username)) { ClubCard(person: person) }.buttonStyle(.plain)
            }
            if peoplePage < all.pages {
                Button("Show more") { Task { await morePeople() } }
                    .buttonStyle(.secondaryCompact)
                    .frame(maxWidth: .infinity)
                    .disabled(turning)
            }
        }
    }

    /// Creators open the invitation; a brand only its own, on its own page.
    private static func route(_ code: String, mine: Bool, creator: Bool) -> AppRoute? {
        if creator { return .invitation(code) }
        return mine ? .houseInvitation(code) : nil
    }

    static let grid = [GridItem(.flexible(), spacing: 12, alignment: .top), GridItem(.flexible(), spacing: 12, alignment: .top)]

    private func morePeople() async {
        struct Answer: Decodable, Sendable { let collaborators: Profile.Collaborators }
        guard let api = session.api, session.me != nil else { return }
        turning = true
        defer { turning = false }
        do {
            let next: Answer = try await api.get("profiles/\(username)/collaborators?page=\(peoplePage + 1)")
            let known = Set(((profile?.collaborators?.people ?? []) + others).map(\.id))
            others += next.collaborators.people.filter { !known.contains($0.id) }
            peoplePage += 1
        } catch {
            session.handle(error)
        }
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
            let found: Profile?
            if let api = session.api, session.me != nil {
                found = try await api.get("profiles/\(username)?page=\(page)")
            } else {
                found = Sample.profile(username)
            }
            if profile == nil { tab = found?.about == nil || LaunchOptions.showsWork ? .work : .about }
            profile = found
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

/// Cards in two columns, all of them laid out at once: a lazy grid would not know its
/// height inside pages that lie side by side.
struct TwoColumns<Item: Identifiable, Cell: View>: View {
    let items: [Item]
    let spacing: CGFloat
    @ViewBuilder let cell: (Item) -> Cell

    var body: some View {
        VStack(spacing: spacing) {
            ForEach(Array(stride(from: 0, to: items.count, by: 2)), id: \.self) { i in
                HStack(alignment: .top, spacing: 12) {
                    cell(items[i]).frame(maxWidth: .infinity, alignment: .top)
                    if i + 1 < items.count {
                        cell(items[i + 1]).frame(maxWidth: .infinity, alignment: .top)
                    } else {
                        Color.clear.frame(maxWidth: .infinity, maxHeight: 1)
                    }
                }
            }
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
