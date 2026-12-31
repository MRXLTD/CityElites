import DesignSystem
import PhotosUI
import SwiftUI
import UniformTypeIdentifiers

/// What was picked for a message and waits in its field: only Send sends it, with
/// or without words (user decision 2026-12-30). Before, it went out at once.
enum HeldAttachment {
    case photo(UIImage, APIClient.FilePart)
    case file(APIClient.FilePart)
    case place(InboxAPI.PlaceBody)

    static func picked(_ item: PhotosPickerItem) async throws -> HeldAttachment {
        guard let data = try await item.loadTransferable(type: Data.self), let picked = UIImage(data: data) else {
            throw APIError(status: 0, code: "photo", message: PickedPhoto.unusable)
        }
        return try taken(picked)
    }

    static func taken(_ picked: UIImage) throws -> HeldAttachment {
        guard let jpeg = picked.sized() else { throw APIError(status: 0, code: "photo", message: PickedPhoto.unusable) }
        return .photo(picked, .init(field: "photo", name: "photo.jpg", mime: "image/jpeg", data: jpeg))
    }

    static func read(_ url: URL) throws -> HeldAttachment {
        let scoped = url.startAccessingSecurityScopedResource()
        defer { if scoped { url.stopAccessingSecurityScopedResource() } }
        let data = try Data(contentsOf: url)
        guard data.count <= 10 * 1024 * 1024 else {
            throw APIError(status: 0, code: "too_big", message: tr("Files can be up to 10 MB."))
        }
        let mime = UTType(filenameExtension: url.pathExtension)?.preferredMIMEType ?? "application/octet-stream"
        return .file(.init(field: "file", name: url.lastPathComponent, mime: mime, data: data))
    }

    /// Nil for a place: that is no file.
    var part: APIClient.FilePart? {
        switch self {
        case .photo(_, let part), .file(let part): return part
        case .place: return nil
        }
    }

    var name: String {
        switch self {
        case .photo: return tr("Photo")
        case .file(let part): return part.name
        case .place: return tr("Location")
        }
    }
}

/// The attachment in the field, above the words, with its way out.
struct HeldRow: View {
    @Environment(\.theme) private var theme
    let held: HeldAttachment
    let remove: () -> Void

    var body: some View {
        HStack(spacing: 12) {
            picture
                .frame(width: 44, height: 44)
                .background(theme.surfaceRaised)
                .clipShape(TokenShape(theme.radius.md))
                .accessibilityHidden(true)
            Text(held.name).font(.subheadline).foregroundStyle(theme.fg).lineLimit(1).accessibilityLabel(tr("Attached: \(held.name)"))
            Spacer(minLength: 0)
            Button(action: remove) {
                Image(systemName: "xmark").font(.system(size: 13, weight: .semibold)).foregroundStyle(theme.fgMuted).frame(width: 44, height: 44).contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel(tr("Remove attachment"))
        }
        .padding(.leading, 6)
        .padding(.top, 4)
    }

    @ViewBuilder
    private var picture: some View {
        switch held {
        case .photo(let image, _): Image(uiImage: image).resizable().scaledToFill().allowsHitTesting(false)
        case .file: Image(systemName: "doc").foregroundStyle(theme.accent)
        case .place: Image(systemName: "mappin.and.ellipse").foregroundStyle(theme.accent)
        }
    }
}
