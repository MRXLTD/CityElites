import DesignSystem
import SwiftUI

/// Your profile → Photos (user decisions 2026-12-26; the web's `PhotosSection`):
/// up to five, the main one first. The chosen one stands large on a card with
/// itself behind it, blurred and dark; it can be changed, framed again, made the
/// main one or removed; the small ones are held and dragged into another order
/// (user decision 2026-12-30).
struct PhotosCard: View {
    @Environment(\.theme) private var appTheme
    @Environment(Session.self) private var session
    let account: AccountData
    let changed: (AccountData) -> Void

    @State private var chosen: Int?
    @State private var picked: PickedPhoto?
    /// Which photo the one in the cropper is for: nil = one more.
    @State private var target: Int?
    @State private var working = false
    @State private var removes = false
    @State private var failure: String?
    /// The new order, from the moment one is dropped until the server has it.
    @State private var order: [Int]?
    /// The small photo in the hand: where it was, where it would land, and how far it has moved.
    @State private var lifted: Lift?
    @State private var rowWidth: CGFloat = 0
    @State private var lifts = 0

    private struct Lift: Equatable {
        let from: Int
        var to: Int
        var move: CGSize = .zero
    }

    /// It lies on a picture, whatever the appearance.
    private var theme: Theme { appTheme.dark }
    private var photos: [AccountData.Photo] {
        let all = account.photos ?? []
        guard let order else { return all }
        return order.compactMap { id in all.first { $0.id == id } }
    }
    private var photo: AccountData.Photo? { photos.first { $0.id == chosen } ?? photos.first }

    var body: some View {
        VStack(alignment: .leading, spacing: 18) {
            if let photo {
                part { large(photo) }
                part { row }
                // The only photo cannot go.
                if photos.count > 1 { part { choices(photo) } }
            } else {
                part { empty }
            }
            if let failure { FormMessage(failure) }
        }
        .padding(18)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background { behind }
        .clipShape(TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        .environment(\.theme, theme)
        .environment(\.colorScheme, .dark)
        .framesProfilePhoto($picked) { framed in Task { await send(framed) } }
        .confirmationDialog(tr("Remove this photo?"), isPresented: $removes, titleVisibility: .visible) {
            Button(tr("Remove photo"), role: .destructive) { Task { await remove() } }
            Button(tr("Cancel"), role: .cancel) {}
        }
    }

    @ViewBuilder
    private var behind: some View {
        ZStack {
            theme.surface
            if let url = photo?.imageUrl.url {
                RemotePhoto(url: url, placeholder: false).scaleEffect(1.25).blur(radius: 24, opaque: true)
                Color.black.opacity(0.5)
            }
        }
        .allowsHitTesting(false)
        .accessibilityHidden(true)
    }

    private func large(_ photo: AccountData.Photo) -> some View {
        HStack(spacing: 16) {
            picture(photo.photoUrl.url ?? photo.imageUrl.url)
                .frame(width: 136, height: 136)
                .clipShape(TokenShape(theme.radius.lg))
                .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
                .overlay(alignment: .bottomLeading) { if photo.main { PhotoTag(tr("Main"), tone: .accent).padding(8) } }
                .accessibilityLabel(photo.main ? tr("Your main photo") : tr("Photo \((photos.firstIndex { $0.id == photo.id } ?? 0) + 1)"))
            VStack(spacing: 10) {
                PhotoChooser(picked: aimed(at: photo.id), failure: $failure) {
                    Text(working ? tr("Uploading") : tr("Change photo")).lineLimit(1).frame(maxWidth: .infinity)
                }
                Button { Task { await reframe(photo) } } label: { Text(tr("Reframe")).frame(maxWidth: .infinity) }
            }
            .buttonStyle(.secondaryCompact)
            .disabled(working)
        }
    }

    private var row: some View {
        HStack(spacing: 8) {
            ForEach(Array(photos.enumerated()), id: \.element.id) { index, p in small(p, index) }
            if photos.count < limit {
                PhotoChooser(picked: aimed(at: nil), failure: $failure) {
                    Color.clear
                        .aspectRatio(1, contentMode: .fit)
                        .overlay { Image(systemName: "plus").font(.system(size: 17, weight: .medium)).foregroundStyle(theme.fg) }
                        .overlay { TokenShape(theme.radius.md).strokeBorder(theme.borderStrong, style: StrokeStyle(lineWidth: 1, dash: [4, 4])) }
                        .contentShape(Rectangle())
                }
                .disabled(working)
                .accessibilityLabel(tr("Add a photo"))
            }
            // The rest of five places, so that every photo keeps its size.
            ForEach(0 ..< max(0, limit - photos.count - 1), id: \.self) { _ in Color.clear.aspectRatio(1, contentMode: .fit) }
        }
        .buttonStyle(.plain)
        .onGeometryChange(for: CGFloat.self) { $0.size.width } action: { rowWidth = $0 }
        .sensoryFeedback(.impact(weight: .medium), trigger: lifts)
    }

    private func small(_ p: AccountData.Photo, _ index: Int) -> some View {
        let isOn: Bool = p.id == photo?.id
        let isHeld: Bool = lifted?.from == index
        return Button { chosen = p.id } label: {
            picture(p.imageUrl.url)
                .aspectRatio(1, contentMode: .fit)
                .clipShape(TokenShape(theme.radius.md))
                .overlay { TokenShape(theme.radius.md).strokeBorder(isOn ? theme.action : theme.border, lineWidth: isOn ? 2 : 1) }
                // The photo everybody sees wears the crown here too (user decision 2026-12-30).
                .overlay(alignment: .topTrailing) { if p.main, account.user.elite == true { EliteBubble(width: 20).offset(x: 5, y: -5) } }
        }
        .accessibilityLabel(tr("Photo \(index + 1)"))
        .accessibilityAddTraits(isOn ? .isSelected : [])
        .accessibilityActions {
            if index > 0 { Button(tr("Move earlier")) { put(index, at: index - 1) } }
            if index < photos.count - 1 { Button(tr("Move later")) { put(index, at: index + 1) } }
        }
        .overlay {
            HoldToDrag(tap: { chosen = p.id }, lift: { lift(index) }, move: { drag(by: $0) }, drop: { drop() })
                .accessibilityHidden(true)
        }
        .scaleEffect(isHeld ? 1.1 : 1)
        .shadow(color: isHeld ? .black.opacity(0.5) : .clear, radius: 10, y: 4)
        .offset(place(index))
        .zIndex(isHeld ? 1 : 0)
        .disabled(working)
    }

    // MARK: Another order

    /// From one small photo to the next.
    private var pitch: CGFloat { (rowWidth + 8) / CGFloat(max(1, limit)) }

    /// The one in the hand follows it; the others make room.
    private func place(_ index: Int) -> CGSize {
        guard let lifted else { return .zero }
        if index == lifted.from { return lifted.move }
        if lifted.from < index, index <= lifted.to { return CGSize(width: -pitch, height: 0) }
        if lifted.to <= index, index < lifted.from { return CGSize(width: pitch, height: 0) }
        return .zero
    }

    private func lift(_ index: Int) {
        guard photos.count > 1, !working, lifted == nil else { return }
        lifts += 1
        withAnimation(.snappy(duration: 0.2)) { lifted = Lift(from: index, to: index) }
    }

    private func drag(by move: CGSize) {
        guard var now = lifted, pitch > 0 else { return }
        now.move = CGSize(width: move.width, height: min(20, max(-20, move.height)))
        now.to = min(photos.count - 1, max(0, now.from + Int((move.width / pitch).rounded())))
        if now.to == lifted?.to { lifted = now } else { withAnimation(.snappy(duration: 0.25)) { lifted = now } }
    }

    private func drop() {
        guard var now = lifted else { return }
        now.move = CGSize(width: CGFloat(now.to - now.from) * pitch, height: 0)
        let end = now
        withAnimation(.snappy(duration: 0.2)) { lifted = end } completion: {
            put(end.from, at: end.to)
            lifted = nil
        }
    }

    private func put(_ from: Int, at to: Int) {
        guard from != to, photos.indices.contains(from), photos.indices.contains(to) else { return }
        var ids = photos.map(\.id)
        ids.insert(ids.remove(at: from), at: to)
        order = ids
        Task {
            await run { try await AccountAPI.orderPhotos(ids, session) }
            order = nil
        }
    }

    private var limit: Int { account.maxPhotos ?? 5 }

    private func choices(_ photo: AccountData.Photo) -> some View {
        HStack(spacing: 10) {
            Button(tr("Make main photo")) { Task { await run { try await AccountAPI.mainPhoto(photo.id, session) } } }
                .buttonStyle(.primaryCompact)
                .disabled(photo.main)
            Button(tr("Remove photo")) { removes = true }
                .buttonStyle(.secondaryCompact)
        }
        .disabled(working)
    }

    private var empty: some View {
        HStack(spacing: 16) {
            Avatar(name: account.user.displayName, imageURL: nil, size: 72, elite: account.user.elite == true)
            PhotoChooser(picked: aimed(at: nil), failure: $failure) {
                Label(working ? tr("Uploading") : tr("Add a photo"), systemImage: "plus")
            }
            .buttonStyle(.secondaryCompact)
            .disabled(working)
        }
    }

    @ViewBuilder
    private func picture(_ url: URL?) -> some View {
        if let url { RemotePhoto(url: url) } else { theme.surfaceRaised }
    }

    /// The cropper's photo, remembering whose place it takes.
    private func aimed(at id: Int?) -> Binding<PickedPhoto?> {
        Binding(get: { nil }, set: { new in
            target = id
            picked = new
        })
    }

    private func reframe(_ photo: AccountData.Photo) async {
        working = true
        failure = nil
        defer { working = false }
        do {
            let whole = try await AccountAPI.original(photo.id, session)
            guard let image = UIImage(data: whole) else {
                failure = PickedPhoto.unusable
                return
            }
            target = photo.id
            picked = PickedPhoto(image: image, area: photo.frame, isAgain: true)
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func send(_ framed: FramedPhoto) async {
        let id = target
        await run {
            guard let id else {
                let answer = try await AccountAPI.addPhoto(framed, session)
                // The new one is in front.
                chosen = answer.photos?.last?.id
                return answer
            }
            return try await AccountAPI.changePhoto(id, framed, session)
        }
    }

    private func remove() async {
        guard let photo else { return }
        await run { try await AccountAPI.removePhoto(photo.id, session) }
        if failure == nil { chosen = nil }
    }

    private func run(_ work: () async throws -> AccountData) async {
        working = true
        failure = nil
        defer { working = false }
        do {
            changed(try await work())
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// Tapped, or held and then dragged: UIKit's own recognisers, which leave the
/// page's scrolling alone until the finger has rested.
private struct HoldToDrag: UIViewRepresentable {
    let tap: () -> Void
    let lift: () -> Void
    let move: (CGSize) -> Void
    let drop: () -> Void

    func makeCoordinator() -> Coordinator { Coordinator(self) }

    func makeUIView(context: Context) -> UIView {
        let view = UIView()
        view.backgroundColor = .clear
        let tapping = UITapGestureRecognizer(target: context.coordinator, action: #selector(Coordinator.tapped))
        let holding = UILongPressGestureRecognizer(target: context.coordinator, action: #selector(Coordinator.held(_:)))
        holding.minimumPressDuration = 0.35
        view.addGestureRecognizer(tapping)
        view.addGestureRecognizer(holding)
        return view
    }

    func updateUIView(_ view: UIView, context: Context) { context.coordinator.parent = self }

    @MainActor
    final class Coordinator: NSObject {
        var parent: HoldToDrag
        private var start: CGPoint = .zero

        init(_ parent: HoldToDrag) { self.parent = parent }

        @objc func tapped() { parent.tap() }

        /// In the window, as the view itself moves along.
        @objc func held(_ press: UILongPressGestureRecognizer) {
            let at = press.location(in: nil)
            switch press.state {
            case .began:
                start = at
                parent.lift()
            case .changed: parent.move(CGSize(width: at.x - start.x, height: at.y - start.y))
            case .ended, .cancelled, .failed: parent.drop()
            default: break
            }
        }
    }
}
