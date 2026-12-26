import DesignSystem
import SwiftUI

/// Your profile → Photos (user decisions 2026-12-26; the web's `PhotosSection`):
/// up to five, the main one first. The chosen one stands large on a card with
/// itself behind it, blurred and dark; it can be changed, framed again, made the
/// main one or removed.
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

    /// It lies on a picture, whatever the appearance.
    private var theme: Theme { appTheme.dark }
    private var photos: [AccountData.Photo] { account.photos ?? [] }
    private var photo: AccountData.Photo? { photos.first { $0.id == chosen } ?? photos.first }

    var body: some View {
        VStack(alignment: .leading, spacing: 18) {
            if let photo {
                part { large(photo) }
                part { row }
                if !photo.main { part { choices(photo) } }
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
        .confirmationDialog("Remove this photo?", isPresented: $removes, titleVisibility: .visible) {
            Button("Remove photo", role: .destructive) { Task { await remove() } }
            Button("Cancel", role: .cancel) {}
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
                .overlay(alignment: .bottomLeading) { if photo.main { Pill("Main", tone: .accent).padding(8) } }
                .accessibilityLabel(photo.main ? "Your main photo" : "Photo \((photos.firstIndex { $0.id == photo.id } ?? 0) + 1)")
            VStack(spacing: 10) {
                PhotoChooser(picked: aimed(at: photo.id), failure: $failure) {
                    Text(working ? "Uploading" : "Change photo").lineLimit(1).frame(maxWidth: .infinity)
                }
                Button { Task { await reframe(photo) } } label: { Text("Reframe").frame(maxWidth: .infinity) }
            }
            .buttonStyle(.secondaryCompact)
            .disabled(working)
        }
    }

    private var row: some View {
        HStack(spacing: 8) {
            ForEach(Array(photos.enumerated()), id: \.element.id) { index, p in
                let isOn: Bool = p.id == photo?.id
                Button { chosen = p.id } label: {
                    picture(p.imageUrl.url)
                        .aspectRatio(1, contentMode: .fit)
                        .clipShape(TokenShape(theme.radius.md))
                        .overlay { TokenShape(theme.radius.md).strokeBorder(isOn ? theme.accent : theme.border, lineWidth: isOn ? 2 : 1) }
                }
                .accessibilityLabel("Photo \(index + 1)")
                .accessibilityAddTraits(isOn ? .isSelected : [])
            }
            if photos.count < limit {
                PhotoChooser(picked: aimed(at: nil), failure: $failure) {
                    Color.clear
                        .aspectRatio(1, contentMode: .fit)
                        .overlay { Image(systemName: "plus").font(.system(size: 17, weight: .medium)).foregroundStyle(theme.fg) }
                        .overlay { TokenShape(theme.radius.md).strokeBorder(theme.borderStrong, style: StrokeStyle(lineWidth: 1, dash: [4, 4])) }
                        .contentShape(Rectangle())
                }
                .disabled(working)
                .accessibilityLabel("Add a photo")
            }
            // The rest of five places, so that every photo keeps its size.
            ForEach(0 ..< max(0, limit - photos.count - 1), id: \.self) { _ in Color.clear.aspectRatio(1, contentMode: .fit) }
        }
        .buttonStyle(.plain)
    }

    private var limit: Int { account.maxPhotos ?? 5 }

    private func choices(_ photo: AccountData.Photo) -> some View {
        HStack(spacing: 10) {
            Button("Make main photo") { Task { await run { try await AccountAPI.mainPhoto(photo.id, session) } } }
                .buttonStyle(.primaryCompact)
            Button("Remove photo") { removes = true }
                .buttonStyle(.secondaryCompact)
        }
        .disabled(working)
    }

    private var empty: some View {
        HStack(spacing: 16) {
            Avatar(name: account.user.displayName, imageURL: nil, size: 72, elite: account.user.elite == true)
            PhotoChooser(picked: aimed(at: nil), failure: $failure) {
                Label(working ? "Uploading" : "Add a photo", systemImage: "plus")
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
