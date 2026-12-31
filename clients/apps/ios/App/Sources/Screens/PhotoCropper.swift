import DesignSystem
import ImageIO
import PhotosUI
import SwiftUI

/// A photo the member chose, on its way through the cropper.
struct PickedPhoto: Identifiable, Sendable {
    let id = UUID()
    let image: UIImage
    /// Reframe: the part of it that is shown now, and that it is no new picture.
    var area: PhotoArea? = nil
    var isAgain = false

    /// Said when a chosen photo cannot be read.
    static var unusable: String { tr("That photo could not be used. Try another one.") }

    init(image: UIImage, area: PhotoArea? = nil, isAgain: Bool = false) {
        self.image = image
        self.area = area
        self.isAgain = isAgain
    }

    /// Decoded upright and no larger than the cropper needs, so a 48-megapixel
    /// photo moves as smoothly as a small one.
    init?(_ item: PhotosPickerItem) async {
        let options: [CFString: Any] = [
            kCGImageSourceCreateThumbnailFromImageAlways: true,
            kCGImageSourceCreateThumbnailWithTransform: true,
            kCGImageSourceShouldCacheImmediately: true,
            kCGImageSourceThumbnailMaxPixelSize: 3000,
        ]
        guard let data = try? await item.loadTransferable(type: Data.self),
              let source = CGImageSourceCreateWithData(data as CFData, nil),
              let picture = CGImageSourceCreateThumbnailAtIndex(source, 0, options as CFDictionary)
        else { return nil }
        image = UIImage(cgImage: picture)
    }
}

/// Part of a picture, in fractions of its width and height.
struct PhotoArea: Codable, Sendable, Equatable {
    let x: Double
    let y: Double
    let width: Double
    let height: Double
}

/// What the cropper hands over: the part that was framed and where it lies. A new
/// picture goes along whole, so that it can be framed again later (user decision 2026-12-26).
struct FramedPhoto: Sendable {
    let jpeg: Data
    let area: PhotoArea
    var original: Data? = nil
    var isAgain = false
}

extension View {
    /// A new profile picture is framed in a rounded square before it is uploaded
    /// (user decision 2026-12-24); `use` gets what was framed.
    func framesProfilePhoto(_ picked: Binding<PickedPhoto?>, use: @escaping (FramedPhoto) -> Void) -> some View {
        fullScreenCover(item: picked) { photo in
            PhotoCropper(image: photo.image, frame: .profile, start: photo.area) {
                picked.wrappedValue = nil
            } use: { framed in
                var framed = framed
                framed.isAgain = photo.isAgain
                if !photo.isAgain { framed.original = PhotoCropper.whole(photo.image) }
                picked.wrappedValue = nil
                use(framed)
            }
        }
    }
}

/// Opens the phone's photos and hands over the one that was chosen, to be framed.
struct PhotoChooser: View {
    @Binding var picked: PickedPhoto?
    @Binding var failure: String?
    /// Boxed: a view of any type cannot go into the picker's own closure (older Xcode).
    private let label: AnyView
    @State private var item: PhotosPickerItem?

    init(picked: Binding<PickedPhoto?>, failure: Binding<String?>, @ViewBuilder label: () -> some View) {
        _picked = picked
        _failure = failure
        self.label = AnyView(label())
    }

    var body: some View {
        // Out of `self` first: the picker keeps its label's closure off the main actor.
        let label = label
        return Group {
            if let sample = LaunchOptions.samplePhoto {
                // The CI journey: the system's photo picker cannot be driven reliably.
                Button { picked = PickedPhoto(image: sample) } label: { label }
            } else {
                PhotosPicker(selection: $item, matching: .images) { label }
            }
        }
        .onChange(of: item) {
            guard let chosen = item else { return }
            item = nil
            failure = nil
            Task {
                picked = await PickedPhoto(chosen)
                if picked == nil { failure = PickedPhoto.unusable }
            }
        }
    }
}

/// Frames a photo: drag to place it, pinch to zoom. An invitation's photos are
/// 16:9, a profile picture is a rounded square (user decision 2026-12-26); the rest of the photo stays in view,
/// dimmed, and always covers the frame.
struct PhotoCropper: View {
    enum Frame {
        case cover, profile

        /// What is uploaded, in pixels.
        var output: CGSize { self == .cover ? CGSize(width: 1600, height: 900) : CGSize(width: 1200, height: 1200) }

        func size(in stage: CGSize) -> CGSize {
            switch self {
            case .cover: return CGSize(width: stage.width, height: stage.width * 9 / 16)
            case .profile:
                let side = max(1, min(stage.width - 40, stage.height - 24))
                return CGSize(width: side, height: side)
            }
        }
    }

    @Environment(\.theme) private var theme
    let image: UIImage
    let frame: Frame
    /// Where it was framed before.
    let start: PhotoArea?
    let cancel: () -> Void
    let use: (FramedPhoto) -> Void

    private static let most: CGFloat = 5

    @State private var stage: CGSize = .zero
    @State private var zoom: CGFloat = 1
    @State private var zoomStart: CGFloat = 1
    @State private var offset: CGSize = .zero
    @State private var offsetStart: CGSize = .zero

    init(image: UIImage, frame: Frame = .cover, start: PhotoArea? = nil, cancel: @escaping () -> Void, use: @escaping (FramedPhoto) -> Void) {
        self.image = image
        self.frame = frame
        self.start = start
        self.cancel = cancel
        self.use = use
    }

    var body: some View {
        NavigationStack {
            VStack(spacing: 20) {
                GeometryReader { geo in
                    picture(frame.size(in: geo.size))
                        .onAppear {
                            stage = geo.size
                            begin(frame.size(in: geo.size))
                        }
                        .onChange(of: geo.size) { _, size in stage = size }
                }
                Text(tr("Drag to position, pinch to zoom."))
                    .font(.subheadline)
                    .foregroundStyle(.white.opacity(0.7))
                Button(tr("Use this photo")) {
                    if let framed = render(frame.size(in: stage)) { use(framed) }
                }
                .buttonStyle(.primary)
                .padding(.horizontal, 20)
                .padding(.bottom, 20)
            }
            .background(Color.black.ignoresSafeArea())
            .navigationTitle(frame == .cover ? tr("Frame your photo") : tr("Profile picture"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Cancel"), action: cancel) } }
        }
        .environment(\.colorScheme, .dark)
    }

    // In parts, each with its types: the older compiler gives up on one long expression.
    private func picture(_ box: CGSize) -> some View {
        layers(box)
            .clipped()
            .contentShape(Rectangle())
            .gesture(framing(in: box))
            .accessibilityElement()
            .accessibilityLabel(tr("Photo framing"))
            .accessibilityValue(zoomInWords)
            .accessibilityAdjustableAction { step($0, in: box) }
    }

    private func layers(_ box: CGSize) -> some View {
        let size: CGSize = shown(in: box)
        let photo = Image(uiImage: image)
            .resizable()
            .frame(width: size.width, height: size.height)
            .offset(offset)
        let around = Surroundings(hole: box, corner: frame == .profile ? CGFloat(theme.radius.lg) : 0)
            .fill(Color.black.opacity(0.62), style: FillStyle(eoFill: true))
        let edge = outline.frame(width: box.width, height: box.height)
        return Color.black
            .overlay { photo }
            .overlay { around }
            .overlay { edge }
    }

    @ViewBuilder
    private var outline: some View {
        if frame == .profile {
            TokenShape(theme.radius.lg).strokeBorder(theme.action, lineWidth: 2)
        } else {
            Rectangle().strokeBorder(theme.action, lineWidth: 1)
        }
    }

    private func framing(in box: CGSize) -> some Gesture {
        let drag = DragGesture()
            .onChanged { (value: DragGesture.Value) in
                let x: CGFloat = offsetStart.width + value.translation.width
                let y: CGFloat = offsetStart.height + value.translation.height
                offset = held(CGSize(width: x, height: y), in: box)
            }
            .onEnded { _ in offsetStart = offset }
        let pinch = MagnifyGesture()
            .onChanged { (value: MagnifyGesture.Value) in
                zoom(to: zoomStart * value.magnification, in: box)
            }
            .onEnded { _ in settle() }
        return drag.simultaneously(with: pinch)
    }

    private var zoomInWords: String {
        let percent = Int((zoom * 100).rounded())
        return tr("Zoom \(percent) percent")
    }

    private func step(_ direction: AccessibilityAdjustmentDirection, in box: CGSize) {
        let change: CGFloat = direction == .increment ? 0.25 : -0.25
        zoom(to: zoom + change, in: box)
        settle()
    }

    /// Opened at the part that was framed before.
    private func begin(_ box: CGSize) {
        guard let start, start.width > 0, start.height > 0, box.width > 1 else { return }
        let plain: CGSize = shown(in: box)
        zoom = min(max(box.width / (CGFloat(start.width) * plain.width), 1), Self.most)
        let size: CGSize = shown(in: box)
        let x: CGFloat = (size.width - box.width) / 2 - CGFloat(start.x) * size.width
        let y: CGFloat = (size.height - box.height) / 2 - CGFloat(start.y) * size.height
        offset = held(CGSize(width: x, height: y), in: box)
        settle()
    }

    /// The next gesture starts from here.
    private func settle() {
        zoomStart = zoom
        offsetStart = offset
    }

    /// Zooms on the middle of the frame: whatever is there stays there.
    private func zoom(to wanted: CGFloat, in box: CGSize) {
        let new: CGFloat = min(max(wanted, 1), Self.most)
        let ratio: CGFloat = new / zoom
        zoom = new
        offsetStart = CGSize(width: offsetStart.width * ratio, height: offsetStart.height * ratio)
        offset = held(CGSize(width: offset.width * ratio, height: offset.height * ratio), in: box)
    }

    /// The photo's size on screen: it fills the frame, times the zoom.
    private func shown(in box: CGSize) -> CGSize {
        let w: CGFloat = max(image.size.width, 1)
        let h: CGFloat = max(image.size.height, 1)
        let fill: CGFloat = max(box.width / w, box.height / h) * zoom
        return CGSize(width: w * fill, height: h * fill)
    }

    /// Never past the photo's edge.
    private func held(_ value: CGSize, in box: CGSize) -> CGSize {
        let size: CGSize = shown(in: box)
        let x: CGFloat = max(0, (size.width - box.width) / 2)
        let y: CGFloat = max(0, (size.height - box.height) / 2)
        return CGSize(width: min(max(value.width, -x), x), height: min(max(value.height, -y), y))
    }

    private func render(_ box: CGSize) -> FramedPhoto? {
        guard box.width > 1 else { return nil }
        let out: CGSize = frame.output
        let k: CGFloat = out.width / box.width
        let size: CGSize = shown(in: box)
        let x: CGFloat = (box.width - size.width) / 2 + offset.width
        let y: CGFloat = (box.height - size.height) / 2 + offset.height
        let rect = CGRect(x: x * k, y: y * k, width: size.width * k, height: size.height * k)
        let format = UIGraphicsImageRendererFormat()
        format.scale = 1
        format.opaque = true
        let jpeg = UIGraphicsImageRenderer(size: out, format: format).jpegData(withCompressionQuality: 0.88) { _ in image.draw(in: rect) }
        return FramedPhoto(jpeg: jpeg, area: area(of: box, in: size, x: x, y: y))
    }

    private func area(of box: CGSize, in size: CGSize, x: CGFloat, y: CGFloat) -> PhotoArea {
        func part(_ value: CGFloat) -> Double { Double(min(max(value, 0), 1)) }
        let width: Double = part(box.width / size.width)
        let height: Double = part(box.height / size.height)
        return PhotoArea(x: min(part(-x / size.width), 1 - width), y: min(part(-y / size.height), 1 - height), width: width, height: height)
    }

    /// The whole picture, as large as anything ever shows of it.
    static func whole(_ image: UIImage) -> Data? {
        let longest: CGFloat = max(image.size.width, image.size.height, 1)
        let k: CGFloat = min(1, 2400 / longest)
        let size = CGSize(width: (image.size.width * k).rounded(), height: (image.size.height * k).rounded())
        let format = UIGraphicsImageRendererFormat()
        format.scale = 1
        format.opaque = true
        return UIGraphicsImageRenderer(size: size, format: format).jpegData(withCompressionQuality: 0.85) { _ in image.draw(in: CGRect(origin: .zero, size: size)) }
    }
}

/// Everything around the frame, which sits in the middle.
private struct Surroundings: Shape {
    let hole: CGSize
    let corner: CGFloat

    func path(in rect: CGRect) -> Path {
        var path = Path(rect)
        let box = CGRect(x: rect.midX - hole.width / 2, y: rect.midY - hole.height / 2, width: hole.width, height: hole.height)
        path.addPath(RoundedRectangle(cornerRadius: corner, style: .continuous).path(in: box))
        return path
    }
}
