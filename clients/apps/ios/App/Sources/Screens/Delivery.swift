import DesignSystem
import PhotosUI
import SwiftUI

/// The brand's own words, agreed on with the booking: the measure for what is handed in.
private struct Agreed: View {
    @Environment(\.theme) private var theme
    let brief: String

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            Text(tr("What you agreed on")).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
            Text(brief).font(.subheadline).foregroundStyle(theme.fg)
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }
}

/// What was handed in; on the brand's page with what was agreed on right below
/// it (user decision 2026-12-25; the web's `DeliveryCard`).
struct DeliveryCard: View {
    @Environment(\.theme) private var theme
    let booking: Booking
    let delivery: Booking.Delivery
    @State private var large: Booking.Picture?

    private var links: [String] { delivery.links ?? [delivery.url].compactMap { $0 } }
    private var pictures: [Booking.Picture] { delivery.pictures ?? [] }

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            Text((booking.changes?.open == true ? tr("Previous delivery") : tr("Delivery")) + (delivery.rounds > 1 ? tr(" · round \(delivery.rounds)") : ""))
                .controlLabel(size: 11)
                .foregroundStyle(theme.fgMuted)
            Card { work }
            if booking.isBrandSide, let brief = booking.offer.brief, !brief.isEmpty { Agreed(brief: brief).padding(.top, 14) }
        }
        .fullScreenCover(item: $large) { picture in
            DeliveredPicture(url: picture.url, name: name(of: picture)) { large = nil }
        }
    }

    private func name(of picture: Booking.Picture) -> String {
        tr("Picture \((pictures.firstIndex { $0.id == picture.id } ?? 0) + 1)")
    }

    private var work: some View {
        VStack(alignment: .leading, spacing: 14) {
            ForEach(links, id: \.self) { link in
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
            if !pictures.isEmpty {
                LazyVGrid(columns: DeliverySheet.columns, spacing: 8) {
                    ForEach(pictures) { picture in
                        Button { large = picture } label: { PictureSquare(url: picture.url) }
                            .buttonStyle(.plain)
                            .accessibilityLabel(name(of: picture))
                    }
                }
            }
            if let note = delivery.note, !note.isEmpty {
                Text(note).font(.subheadline).foregroundStyle(theme.fg)
            }
            if booking.isBrandSide, delivery.adLabelled == true {
                HStack(spacing: 8) {
                    Image(systemName: "checkmark").foregroundStyle(theme.accent).accessibilityHidden(true)
                    Text(tr("Marked as an ad, says \(booking.creatorName)."))
                }
                .font(.subheadline)
                .foregroundStyle(theme.fgMuted)
            }
            if booking.isBrandSide, booking.status == "delivered" {
                Text(booking.contentApproval == true
                    ? tr("An advertisement needs your sign-off. Approve it, or send it back with what to change.")
                    : tr("A review is the creator’s own opinion. It completes by itself after 3 days, unless something you agreed on is missing."))
                    .font(.footnote)
                    .foregroundStyle(theme.fgMuted)
            }
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }
}

/// One picture of a delivery in a grid of squares. Private, so fetched with the token like a
/// chat's photos: `RemotePhoto` only ever showed its placeholder here (until 0.22.0).
struct PictureSquare: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let url: String
    @State private var image: UIImage?

    var body: some View {
        Color.clear
            .aspectRatio(1, contentMode: .fit)
            .overlay {
                if let image {
                    Image(uiImage: image).resizable().scaledToFill().allowsHitTesting(false)
                } else {
                    PhotoPlaceholder(seed: 0)
                }
            }
            .task(id: url) {
                if let data = try? await InboxAPI.attachment(url, session: session) { image = UIImage(data: data) }
            }
            .clipShape(TokenShape(theme.radius.md))
            .overlay { TokenShape(theme.radius.md).strokeBorder(theme.border, lineWidth: 1) }
            .contentShape(TokenShape(theme.radius.md))
    }
}

/// A delivered picture, whole: pinch to look closer.
struct DeliveredPicture: View {
    @Environment(Session.self) private var session
    let url: String
    let name: String
    let close: () -> Void
    @State private var image: UIImage?
    @State private var zoom: CGFloat = 1
    @GestureState private var pinch: CGFloat = 1

    var body: some View {
        ZStack {
            Color.black.ignoresSafeArea()
            Group {
                if let image {
                    Image(uiImage: image).resizable().scaledToFit().accessibilityIdentifier("delivered-picture")
                } else {
                    ProgressView().tint(.white)
                }
            }
            .task(id: url) {
                if let data = try? await InboxAPI.attachment(url, session: session) { image = UIImage(data: data) }
            }
            .scaleEffect(max(1, zoom * pinch))
            .gesture(MagnifyGesture().updating($pinch) { value, state, _ in state = value.magnification }.onEnded { value in
                withAnimation(.snappy) { zoom = min(4, max(1, zoom * value.magnification)) }
            })
            .accessibilityLabel(name)
        }
        .overlay(alignment: .topTrailing) {
            Button(action: close) {
                Image(systemName: "xmark").font(.headline).foregroundStyle(.white).frame(width: 44, height: 44).contentShape(Rectangle())
            }
            .padding(12)
            .accessibilityLabel(tr("Close"))
        }
        .environment(\.colorScheme, .dark)
    }
}

/// Submit (or resubmit) the delivery: up to ten links and ten pictures, a note,
/// and that it is marked as an ad (user decision 2026-12-25).
struct DeliverySheet: View {
    static let columns = Array(repeating: GridItem(.flexible(), spacing: 8), count: 3)
    /// DeliveryItem::MAX
    private static let max = 10

    private struct Row: Identifiable, Equatable { let id = UUID(); var text = "" }

    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let booking: Booking
    /// Sends it; what went wrong, or nil.
    let send: @MainActor (DeliveryBody) async -> String?

    @State private var links: [Row]
    @State private var note: String
    @State private var isMarked: Bool
    @State private var pictures: [Booking.Picture]
    @State private var chosen: [PhotosPickerItem] = []
    @State private var uploading = 0
    @State private var sending = false
    @State private var failure: String?

    init(booking: Booking, send: @escaping @MainActor (DeliveryBody) async -> String?) {
        self.booking = booking
        self.send = send
        let before = booking.delivery
        let rows = (before?.links ?? [before?.url].compactMap { $0 }).map { Row(text: $0) }
        _links = State(initialValue: rows.isEmpty ? [Row()] : rows)
        _note = State(initialValue: before?.note ?? "")
        _isMarked = State(initialValue: before?.adLabelled ?? false)
        _pictures = State(initialValue: booking.deliveryDraft?.pictures ?? [])
    }

    private var most: Int { booking.deliveryDraft?.max ?? Self.max }
    private var filled: [String] { links.map { $0.text.trimmingCharacters(in: .whitespacesAndNewlines) }.filter { !$0.isEmpty } }
    private var words: String { note.trimmingCharacters(in: .whitespacesAndNewlines) }
    private var isEmpty: Bool { filled.isEmpty && pictures.isEmpty && words.isEmpty }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 26) {
                    if let changes = booking.changes, changes.open {
                        Notice(changes.note, tone: .warning)
                    }
                    if let brief = booking.offer.brief, !brief.isEmpty { Agreed(brief: brief) }
                    linkRows
                    pictureGrid
                    LongField(tr("Note"), text: $note, limit: 1000)
                    mark
                    if let failure { FormMessage(failure) }
                    Button { Task { await submit() } } label: {
                        if sending { ProgressView().tint(theme.actionFg) } else { Text(tr("Send")) }
                    }
                    .buttonStyle(.primary)
                    .disabled(sending || uploading > 0 || !isMarked || isEmpty)
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(booking.changes?.open == true ? tr("Resubmit delivery") : tr("Deliver content"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Cancel")) { dismiss() } } }
        }
        .presentationDetents([.large])
    }

    private var linkRows: some View {
        VStack(alignment: .leading, spacing: 12) {
            Text(tr("Links")).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
            ForEach(Array(links.enumerated()), id: \.element.id) { index, row in
                HStack(spacing: 4) {
                    FilledField(tr("Link \(index + 1)")) {
                        TextField("https://", text: text(of: row))
                            .keyboardType(.URL)
                            .textContentType(.URL)
                            .textInputAutocapitalization(.never)
                            .autocorrectionDisabled()
                            .accessibilityLabel(tr("Link \(index + 1)"))
                    }
                    if links.count > 1 {
                        Button { links.removeAll { $0.id == row.id } } label: {
                            Image(systemName: "xmark").foregroundStyle(theme.fgMuted).frame(width: 44, height: 44).contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                        .accessibilityLabel(tr("Remove link \(index + 1)"))
                    }
                }
            }
            if links.count < Self.max {
                Button { links.append(Row()) } label: { Label(tr("Add a link"), systemImage: "plus") }.buttonStyle(.secondaryCompact)
            }
        }
    }

    /// By id, never by position: a removed row's field may still ask once.
    private func text(of row: Row) -> Binding<String> {
        Binding(get: { links.first { $0.id == row.id }?.text ?? "" }, set: { new in
            if let i = links.firstIndex(where: { $0.id == row.id }) { links[i].text = new }
        })
    }

    private var pictureGrid: some View {
        VStack(alignment: .leading, spacing: 12) {
            VStack(alignment: .leading, spacing: 4) {
                Text(tr("Pictures")).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                Text(tr("Screenshots too, for example of a Story. Up to \(most).")).font(.footnote).foregroundStyle(theme.fgMuted)
            }
            if !pictures.isEmpty {
                LazyVGrid(columns: Self.columns, spacing: 8) {
                    ForEach(Array(pictures.enumerated()), id: \.element.id) { index, picture in
                        PictureSquare(url: picture.url)
                            .accessibilityLabel(tr("Picture \(index + 1)"))
                            .overlay(alignment: .topTrailing) { cross(picture, index + 1) }
                    }
                }
            }
            if pictures.count < most { adding }
        }
        .onChange(of: chosen) {
            let items = chosen
            guard !items.isEmpty else { return }
            chosen = []
            Task { await upload(items) }
        }
    }

    private func cross(_ picture: Booking.Picture, _ number: Int) -> some View {
        Button { Task { await remove(picture) } } label: {
            Image(systemName: "xmark")
                .font(.caption.weight(.bold))
                .foregroundStyle(theme.onPhoto)
                .frame(width: 26, height: 26)
                .background(.black.opacity(0.6), in: Circle())
                .frame(width: 44, height: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(tr("Remove picture \(number)"))
    }

    @ViewBuilder
    private var adding: some View {
        let label = Label(uploading > 0 ? tr("Uploading") : tr("Add pictures"), systemImage: "photo.on.rectangle")
        if let sample = LaunchOptions.samplePhoto {
            // The CI journey: the system's photo picker cannot be driven reliably.
            Button { Task { await upload([sample]) } } label: { label }.buttonStyle(.secondaryCompact).disabled(uploading > 0)
        } else {
            PhotosPicker(selection: $chosen, maxSelectionCount: most - pictures.count, matching: .images) { label }
                .buttonStyle(.secondaryCompact)
                .disabled(uploading > 0)
        }
    }

    private var mark: some View {
        Card {
            VStack(alignment: .leading, spacing: 2) {
                Checkbox(tr("It’s marked as an ad"), isOn: $isMarked)
                Text(tr("Clearly, at the very beginning.")).font(.footnote).foregroundStyle(theme.fgMuted).padding(.leading, 36)
            }
        }
    }

    private func upload(_ items: [PhotosPickerItem]) async {
        uploading = items.count
        defer { uploading = 0 }
        failure = nil
        // One after the other: each answer has the pictures so far.
        for item in items {
            guard let data = try? await item.loadTransferable(type: Data.self), let photo = UIImage(data: data) else {
                failure = PickedPhoto.unusable
                return
            }
            guard await add(photo) else { return }
            uploading -= 1
        }
    }

    private func upload(_ photos: [UIImage]) async {
        uploading = photos.count
        defer { uploading = 0 }
        failure = nil
        for photo in photos { guard await add(photo) else { return } }
    }

    private func add(_ photo: UIImage) async -> Bool {
        guard let jpeg = photo.sized() else {
            failure = PickedPhoto.unusable
            return false
        }
        do {
            let now = try await BookingsAPI.addPicture(jpeg, to: booking.code, session: session)
            pictures = now.deliveryDraft?.pictures ?? pictures
            return true
        } catch {
            session.handle(error)
            failure = error.localizedDescription
            return false
        }
    }

    private func remove(_ picture: Booking.Picture) async {
        do {
            let now = try await BookingsAPI.removePicture(picture.id, from: booking.code, session: session)
            pictures = now.deliveryDraft?.pictures ?? []
            failure = nil
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func submit() async {
        sending = true
        failure = nil
        failure = await send(DeliveryBody(links: filled, note: words.isEmpty ? nil : words, adLabelled: true))
        sending = false
    }
}
