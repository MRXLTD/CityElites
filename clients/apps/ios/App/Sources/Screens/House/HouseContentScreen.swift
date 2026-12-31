import DesignSystem
import SwiftUI

/// `GET /house/content`: what creators handed in, booking by booking.
struct DeliveredContent: Decodable, Sendable {
    struct Title: Decodable, Sendable, Identifiable { let code: String; let title: String; var id: String { code } }
    struct Creator: Decodable, Sendable { let name: String; let username: String?; let imageUrl: String?; let elite: Bool }
    struct Meta: Decodable, Sendable { let total: Int; let page: Int; let lastPage: Int }

    struct Delivery: Decodable, Sendable, Identifiable {
        let booking: String
        let deliveredAt: String?
        let invitation: Title
        let creator: Creator
        let links: [String]
        let pictures: [Booking.Picture]
        var id: String { booking }
    }

    let data: [Delivery]
    let meta: Meta
    /// Those with something delivered, to choose from.
    let invitations: [Title]
}

/// Everything creators delivered, to look through and to download (user decision 2026-12-31; the
/// web's /house/content). A plan may leave it out: then the page says which one has it.
struct HouseContentScreen: View {
    @Environment(\.theme) private var theme
    @Environment(\.openRoute) private var openRoute
    @Environment(Session.self) private var session

    @State private var invitation: String?
    @State private var titles: [DeliveredContent.Title] = []
    @State private var deliveries: [DeliveredContent.Delivery]?
    @State private var meta: DeliveredContent.Meta?
    @State private var upgrade: HouseOptions.Upgrade?
    @State private var leftOut: String?
    @State private var failure: String?
    @State private var working = false
    @State private var large: Large?
    @State private var file: DataFile?

    struct Large: Identifiable { let url: String; let name: String; var id: String { url } }

    init(invitation: String? = nil) { _invitation = State(initialValue: invitation) }

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 20) {
                if let failure { FormMessage(failure) }
                if leftOut != nil, let upgrade {
                    UpgradeCard(upgrade: upgrade, shape: .page)
                } else if let leftOut {
                    EmptyList(systemImage: "lock", title: tr("Not in your plan"), message: leftOut)
                } else if let deliveries {
                    if deliveries.isEmpty {
                        EmptyList(systemImage: "camera", title: tr("Nothing here yet"), message: tr("What creators deliver for your invitations comes together here."))
                    } else {
                        part { list(deliveries) }
                    }
                } else if failure == nil {
                    LoadingCards()
                }
            }
            .padding(.horizontal, 20)
            .padding(.top, 12)
            .padding(.bottom, 32)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle(tr("Your content"))
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            if deliveries?.isEmpty == false {
                ToolbarItem(placement: .topBarTrailing) {
                    Button { Task { await download() } } label: {
                        if working { ProgressView() } else { Image(systemName: "square.and.arrow.down") }
                    }
                    .disabled(working)
                    .accessibilityLabel(tr("Download all"))
                }
            }
        }
        .task(id: invitation) { await load(1) }
        .afterPayment { await load(1) }
        .sheet(item: $file, onDismiss: { try? FileManager.default.removeItem(at: TrustAPI.exports) }) { ShareSheet(url: $0.url) }
        .fullScreenCover(item: $large) { one in DeliveredPicture(url: one.url, name: one.name) { large = nil } }
    }

    private func list(_ deliveries: [DeliveredContent.Delivery]) -> some View {
        VStack(alignment: .leading, spacing: 16) {
            if titles.count > 1 {
                FlowLayout(spacing: 8) {
                    ChoicePill(tr("All invitations"), on: invitation == nil) { invitation = nil }
                    ForEach(titles) { one in
                        ChoicePill(one.title, on: invitation == one.code) { invitation = one.code }
                    }
                }
            }
            // The booking gives no right to use it elsewhere (user decision 2026-12-30).
            Text(tr("It belongs to the creators. Ask them before you use it anywhere else.")).font(.footnote).foregroundStyle(theme.fgMuted)
            ForEach(deliveries) { one in Card { delivery(one) } }
            if let meta, meta.page < meta.lastPage {
                Button(tr("Show more")) { Task { await load(meta.page + 1) } }.buttonStyle(.secondary).disabled(working)
            }
        }
    }

    private func delivery(_ d: DeliveredContent.Delivery) -> some View {
        VStack(alignment: .leading, spacing: 14) {
            part { heading(d) }
            if !d.pictures.isEmpty {
                LazyVGrid(columns: DeliverySheet.columns, spacing: 8) {
                    ForEach(Array(d.pictures.enumerated()), id: \.element.id) { n, picture in
                        let name: String = tr("Picture \(n + 1) by \(d.creator.name)")
                        Button { large = Large(url: picture.url, name: name) } label: { PictureSquare(url: picture.url) }
                            .buttonStyle(.plain)
                            .accessibilityLabel(name)
                    }
                }
            }
            ForEach(d.links, id: \.self) { link in
                if let url = URL(string: link) {
                    Link(destination: url) {
                        HStack(alignment: .firstTextBaseline, spacing: 8) {
                            Image(systemName: "link").accessibilityHidden(true)
                            Text(link).lineLimit(2).multilineTextAlignment(.leading)
                        }
                    }
                    .foregroundStyle(theme.accent)
                }
            }
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }

    private func heading(_ d: DeliveredContent.Delivery) -> some View {
        Button { openRoute(.booking(d.booking)) } label: {
            HStack(spacing: 12) {
                Avatar(name: d.creator.name, imageURL: d.creator.imageUrl.url, size: 44, elite: d.creator.elite)
                VStack(alignment: .leading, spacing: 2) {
                    Text(d.creator.name).displayFont(17, relativeTo: .headline).foregroundStyle(theme.fg).lineLimit(1)
                    Text([d.invitation.title, d.deliveredAt.map { BookingText.day($0, anyTime: false) }].compactMap { $0 }.joined(separator: ", "))
                        .font(.footnote).foregroundStyle(theme.fgMuted).lineLimit(1)
                }
                Spacer(minLength: 8)
                Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
            }
            .contentShape(Rectangle())
            .accessibilityElement(children: .combine)
        }
        .buttonStyle(.plain)
    }

    private func load(_ page: Int) async {
        working = true
        defer { working = false }
        do {
            let answer = try await HouseAPI.content(invitation, page: page, session)
            deliveries = page == 1 ? answer.data : (deliveries ?? []) + answer.data
            meta = answer.meta
            titles = answer.invitations
            leftOut = nil
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            if (error as? APIError)?.code == "plan_limit" {
                upgrade = (try? await HouseAPI.options(session))?.upgrade("content")
                leftOut = error.localizedDescription
                return
            }
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func download() async {
        working = true
        defer { working = false }
        do {
            file = DataFile(url: try await HouseAPI.contentFile(invitation, session))
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
