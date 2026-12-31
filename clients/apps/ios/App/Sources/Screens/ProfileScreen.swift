import DesignSystem
import SwiftUI

/// `GET /profiles/{username}`: a member's public page.
struct Profile: Decodable, Sendable {
    struct Social: Decodable, Sendable, Hashable {
        let platform: String
        let username: String
        /// None while they are not counted.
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
        struct Place: Decodable, Sendable { let label: String; let address: String }
        let count: Int
        let cities: [String]
        var places: [Place]? = nil
    }

    struct Item: Decodable, Sendable, Identifiable {
        private enum CodingKeys: String, CodingKey { case number = "id", code, title, subtitle, coverUrl, date, anyTime, collaboration }
        let number: Int
        let code: String
        let title: String
        let subtitle: String
        let coverUrl: String?
        /// When it took place, or its next date.
        var date: String? = nil
        var anyTime: Bool? = nil
        /// The collaboration it was, once it is over.
        var collaboration: String? = nil
        /// The same invitation can be there twice.
        var id: String { "\(number)-\(date ?? "")" }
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
        /// A creator's status in words, a brand's rating or "New".
        let status: String
        /// A brand's, once there is one.
        var rating: Double? = nil
        let elite: Bool
        var id: String { username }
    }

    /// What a brand has done with creators, apart from its open invitations.
    struct Past: Decodable, Sendable {
        let pages: Int
        let items: [Item]
    }

    /// From the status they have to the next one, 0 to 100, for themselves alone (user decision 2026-12-30).
    struct Way: Decodable, Sendable {
        let from: String
        let to: String
        let share: Int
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
    /// The page opens on About: there is something of their own in it.
    var aboutFirst: Bool? = nil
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
    var past: Past? = nil
    var nextStatus: Way? = nil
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
    static var statuses: [String: String] { ["member": tr("Member"), "insider": tr("Insider"), "club": tr("Club"), "city_elite": tr("City Elite")] }

    /// The profile row's short bound (`replyShort()`): <1 hour … 3 weeks+.
    static func replyShort(_ minutes: Int?) -> String {
        guard let minutes else { return tr("Not yet") }
        let h = Double(minutes) / 60
        if h < 1 { return tr("<1 hour") }
        if h < 2 { return tr("<2 hours") }
        if h < 24 { return tr("<1 day") }
        if h < 72 { return tr("<3 days") }
        if h < 168 { return tr("<1 week") }
        if h < 504 { return tr("<3 weeks") }
        return tr("3 weeks+")
    }

    static func collaborations(_ n: Int) -> String {
        n <= 0 ? tr("Collaborations to come") : HouseText.count(n, tr("1 collaboration"), { tr("\($0) collaborations") }, none: "")
    }

    static func replies(_ minutes: Int?) -> String {
        guard let minutes else { return tr("Still getting acquainted") }
        if minutes < 60 { return tr("Usually replies within the hour") }
        if minutes < 24 * 60 { return tr("Usually replies the same day") }
        if minutes < 72 * 60 { return tr("Usually replies within a few days") }
        return tr("Replies in their own time")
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
        guard let n, n > 0 else { return tr("First guests to come") }
        return tr("An audience of \(short(n))")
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
    /// Nobody by that name.
    @State private var isGone = false
    /// There, but not to be seen now (`profile_unavailable`).
    @State private var isHidden = false
    @State private var showsPlaces = false
    @State private var scroll = CoverScroll()
    @State private var width: CGFloat = 393
    @State private var slides = Slides()
    /// About comes first; while it is empty the page opens on Collaborations (user decision 2026-12-26).
    @State private var tab: Tab = .about
    /// The collaborators after the first page.
    @State private var others: [Profile.Person] = []
    @State private var peoplePage = 1
    @State private var turningPeople = false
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
                EmptyList(systemImage: "person", title: tr("Page not found"), message: tr("This page doesn’t exist, or it has moved. The address may have a typo in it.")).padding(20)
            } else if isHidden {
                Color.clear.frame(height: 1)
            } else if let failure {
                FormMessage(failure).padding(20)
            } else {
                LoadingProfile(room: ProfileCover.room(width))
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
                if let photos = profile?.gallery, !photos.isEmpty { ProfileCover(photos: photos, slides: slides, width: width, scroll: scroll) }
            }
            .ignoresSafeArea()
        }
        .overlay { if isHidden { HiddenProfile() } }
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            if let profile, profile.isMe {
                ToolbarItem(placement: .topBarTrailing) {
                    NavigationLink(value: AppRoute.account) { Text(tr("Edit")) }
                }
            }
        }
        // Invite, the heart, then the three dots, which begin with Share (user decision 2026-12-30).
        .moreActions(on: member, report: tr("Report \(profile?.name ?? username)"), about: .profile(username: username), share: shared, blocked: { dismiss() }) {
            if profile?.canInvite == true, session.me?.isBrand == true {
                ToolbarItem(placement: .topBarTrailing) { Button(tr("Invite")) { inviting = true } }
            }
            if let profile, let saved = profile.saved {
                ToolbarItem(placement: .topBarTrailing) { SaveButton(username: profile.username, name: profile.name, saved: saved, brand: profile.isBrand) }
            }
        }
        .task { await load() }
        .sheet(isPresented: $showsPlaces) { PlacesSheet(name: profile?.name ?? "", places: profile?.locations?.places ?? []) }
        .sheet(isPresented: $inviting) {
            if let profile {
                InviteSheet(username: profile.username, name: profile.name) { code in
                    invited = code
                    // The conversation begins with it (user decision 2026-12-31).
                    openRoute(.thread(code))
                }
            }
        }
        .confirmationDialog(tr("Profile photo"), isPresented: $asksPhoto, titleVisibility: .hidden) {
            Button(tr("View photo")) { enlarged = true }
            Button(tr("Change photo")) { openRoute(.account) }
        }
        .fullScreenCover(isPresented: $enlarged) {
            PhotoGallery(photos: profile?.gallery ?? [], start: slides.index, name: profile?.name ?? "") { enlarged = false }
        }
        .task(id: slidesOn) { await slide() }
    }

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

    /// What "Share profile" sends. Nobody else sees a brand's page before it is approved.
    private var shared: SharedPage? {
        guard let profile, !profile.isMe || session.me?.brandWaiting != true else { return nil }
        return SharedPage(url: AppConfig.profileLink(profile.username), name: profile.name)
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
                ProfileTop(p: p, width: width, slides: slides, onPlaces: { showsPlaces = true }) {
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
                    Label(tr("Invitation sent"), systemImage: "checkmark.circle").frame(maxWidth: .infinity)
                }
                .buttonStyle(.secondary)
                .padding(.horizontal, 20)
            }

            // Visitors have the tabs only when About has something in it.
            if p.about != nil || p.isMe {
                SwipePages(tr("What to see"), selection: $tab, options: [(value: Tab.about, label: tr("About")), (value: Tab.work, label: p.isBrand ? tr("Collaborate") : tr("Collaborations"))], width: width) { open in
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
            part { WorkRow(username: username, title: p.isBrand ? tr("Open invitations") : tr("Past collaborations"), items: p.items, pages: p.pages ?? 1, route: route) }
            // A brand's other half: what it has done with creators.
            if let past = p.past, !past.items.isEmpty {
                part { WorkRow(username: username, list: "past", title: tr("Past collaborations"), items: past.items, pages: past.pages, route: route) }
            }
            if let all = p.collaborators, !all.people.isEmpty { part { people(all) } }
        }
    }

    /// What is over opens its general page, one's own the booking; an open invitation its page
    /// (user decision 2026-12-30). A brand opens only its own invitations.
    private func route(_ item: Profile.Item) -> AppRoute? {
        let mine: Bool = profile?.isMe == true
        if let past = item.collaboration { return mine ? .booking(past) : .past(past) }
        if session.me?.isBrand != true { return .invitation(item.code) }
        return mine ? .houseInvitation(item.code) : nil
    }

    /// Who completed a collaboration with them, on the Club's cards, in one row to
    /// swipe (user decisions 2026-12-26 and 30).
    private func people(_ all: Profile.Collaborators) -> some View {
        VStack(alignment: .leading, spacing: 14) {
            SectionTitle(tr("Collaborators"))
            ScrollView(.horizontal, showsIndicators: false) {
                LazyHStack(alignment: .top, spacing: 12) {
                    ForEach(all.people + others) { person in
                        NavigationLink(value: AppRoute.profile(person.username)) { ClubCard(person: person) }
                            .buttonStyle(.plain)
                            .frame(width: personWidth)
                            // The next ones come while the last ones are being reached.
                            .onAppear {
                                guard peoplePage < all.pages, person.id == (all.people + others).suffix(3).first?.id else { return }
                                Task { await morePeople() }
                            }
                    }
                }
            }
            // A lazy row would not know how high it is inside pages that lie side by side.
            .frame(height: personWidth)
            .contentMargins(.horizontal, 20, for: .scrollContent)
            .padding(.horizontal, -20)
        }
    }

    /// The same size everywhere: as wide as one of two in the Club (user decision 2026-12-30).
    private var personWidth: CGFloat { max(120, (width - 52) / 2) }

    static let grid = [GridItem(.flexible(), spacing: 12, alignment: .top), GridItem(.flexible(), spacing: 12, alignment: .top)]

    private func morePeople() async {
        struct Answer: Decodable, Sendable { let collaborators: Profile.Collaborators }
        guard let api = session.api, session.me != nil, !turningPeople else { return }
        turningPeople = true
        defer { turningPeople = false }
        do {
            let next: Answer = try await api.get("profiles/\(username)/collaborators?page=\(peoplePage + 1)")
            let known = Set(((profile?.collaborators?.people ?? []) + others).map(\.id))
            others += next.collaborators.people.filter { !known.contains($0.id) }
            peoplePage += 1
        } catch {
            session.handle(error)
        }
    }

    private func load() async {
        do {
            let found: Profile?
            if let api = session.api, session.me != nil {
                found = try await api.get("profiles/\(username)")
            } else {
                found = Sample.profile(username)
            }
            if profile == nil { tab = !(found?.aboutFirst ?? (found?.about != nil)) || LaunchOptions.showsWork ? .work : .about }
            profile = found
            failure = nil
            isGone = false
            isHidden = false
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            isGone = (error as? APIError)?.status == 404
            isHidden = (error as? APIError)?.code == "profile_unavailable"
            if isGone || isHidden { profile = nil }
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

/// Past collaborations, or a brand's open invitations: two rows to swipe, as the
/// collaborators below (user decision 2026-12-30; the web's `Work`).
private struct WorkRow: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let username: String
    /// A brand has both lists.
    var list: String?
    let title: String
    let items: [Profile.Item]
    let pages: Int
    let route: (Profile.Item) -> AppRoute?
    @State private var further: [Profile.Item] = []
    @State private var page = 1
    @State private var turning = false

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            SectionTitle(title)
            if items.isEmpty {
                Text(tr("Nothing to show yet.")).font(.subheadline).foregroundStyle(theme.fgMuted)
            } else {
                SwipeCards(items + further, two: true, end: { Task { await more() } }) { card($0) }
            }
        }
    }

    @ViewBuilder
    private func card(_ item: Profile.Item) -> some View {
        let day: String? = item.date.map { BookingText.day($0, anyTime: item.anyTime == true) }
        let photo = PhotoCard(.swipe, eyebrow: item.subtitle, title: item.title, facts: day.map { [.init($0, systemImage: "calendar")] } ?? [],
                              seed: item.number, image: item.coverUrl.url)
        if let to = route(item) { NavigationLink(value: to) { photo }.buttonStyle(.plain) } else { photo }
    }

    /// The next ones, while the last ones are being reached.
    private func more() async {
        guard page < pages, !turning, let api = session.api, session.me != nil else { return }
        turning = true
        defer { turning = false }
        do {
            let next: Profile = try await api.get("profiles/\(username)?page=\(page + 1)" + (list.map { "&list=\($0)" } ?? ""))
            let known = Set((items + further).map(\.id))
            let found: [Profile.Item] = list == "past" ? next.past?.items ?? [] : next.items
            further += found.filter { !known.contains($0.id) }
            page += 1
        } catch {
            session.handle(error)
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

/// Where a brand is: its locations as a list, opened from "3 locations" (user decision 2026-12-30).
struct PlacesSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    let name: String
    let places: [Profile.Places.Place]

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(spacing: 0) {
                    ForEach(Array(places.enumerated()), id: \.offset) { index, place in
                        if index > 0 { Divider().overlay(theme.border).padding(.leading, 50) }
                        row(place)
                    }
                }
                .background(theme.surface, in: TokenShape(theme.radius.lg))
                .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
                .padding(20)
            }
            .background(theme.bg)
            .navigationTitle(tr("\(name)’s locations"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .topBarTrailing) { Button(tr("Close")) { dismiss() } } }
        }
        .presentationDetents([.medium, .large])
    }

    private func row(_ place: Profile.Places.Place) -> some View {
        HStack(alignment: .firstTextBaseline, spacing: 14) {
            Image(systemName: "mappin.and.ellipse").foregroundStyle(theme.accent).accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 2) {
                Text(place.label).font(.headline).foregroundStyle(theme.fg)
                if place.address != place.label { Text(place.address).font(.subheadline).foregroundStyle(theme.fgMuted) }
            }
            Spacer(minLength: 0)
        }
        .padding(16)
        .accessibilityElement(children: .combine)
    }
}
