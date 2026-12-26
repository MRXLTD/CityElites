import DesignSystem
import ImageIO
import PhotosUI
import SwiftUI

/// A photo the member chose, on its way through the cropper.
struct PickedPhoto: Identifiable, Sendable {
    let id = UUID()
    let image: UIImage

    /// Said when a chosen photo cannot be read.
    static let unusable = "That photo could not be used. Try another one."

    init(image: UIImage) { self.image = image }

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

extension View {
    /// A new profile picture is framed in a circle before it is uploaded
    /// (user decision 2026-12-24); `use` gets what was framed.
    func framesProfilePhoto(_ picked: Binding<PickedPhoto?>, use: @escaping (Data) -> Void) -> some View {
        fullScreenCover(item: picked) { photo in
            PhotoCropper(image: photo.image, frame: .profile) {
                picked.wrappedValue = nil
            } use: { jpeg in
                picked.wrappedValue = nil
                use(jpeg)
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
/// 16:9, a profile picture is a circle; the rest of the photo stays in view,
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
    let cancel: () -> Void
    let use: (Data) -> Void

    private static let most: CGFloat = 5

    @State private var stage: CGSize = .zero
    @State private var zoom: CGFloat = 1
    @State private var zoomStart: CGFloat = 1
    @State private var offset: CGSize = .zero
    @State private var offsetStart: CGSize = .zero

    init(image: UIImage, frame: Frame = .cover, cancel: @escaping () -> Void, use: @escaping (Data) -> Void) {
        self.image = image
        self.frame = frame
        self.cancel = cancel
        self.use = use
    }

    var body: some View {
        NavigationStack {
            VStack(spacing: 20) {
                GeometryReader { geo in
                    picture(frame.size(in: geo.size))
                        .onAppear { stage = geo.size }
                        .onChange(of: geo.size) { _, size in stage = size }
                }
                Text("Drag to position, pinch to zoom.")
                    .font(.subheadline)
                    .foregroundStyle(.white.opacity(0.7))
                Button("Use this photo") {
                    if let jpeg = render(frame.size(in: stage)) { use(jpeg) }
                }
                .buttonStyle(.primary)
                .padding(.horizontal, 20)
                .padding(.bottom, 20)
            }
            .background(Color.black.ignoresSafeArea())
            .navigationTitle(frame == .cover ? "Frame your photo" : "Profile picture")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel", action: cancel) } }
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
            .accessibilityLabel("Photo framing")
            .accessibilityValue(zoomInWords)
            .accessibilityAdjustableAction { step($0, in: box) }
    }

    private func layers(_ box: CGSize) -> some View {
        let size: CGSize = shown(in: box)
        let photo = Image(uiImage: image)
            .resizable()
            .frame(width: size.width, height: size.height)
            .offset(offset)
        let around = Surroundings(hole: box, round: frame == .profile)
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
            Circle().strokeBorder(theme.accent, lineWidth: 2)
        } else {
            Rectangle().strokeBorder(theme.accent, lineWidth: 1)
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
        return "Zoom \(percent) percent"
    }

    private func step(_ direction: AccessibilityAdjustmentDirection, in box: CGSize) {
        let change: CGFloat = direction == .increment ? 0.25 : -0.25
        zoom(to: zoom + change, in: box)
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

    private func render(_ box: CGSize) -> Data? {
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
        return UIGraphicsImageRenderer(size: out, format: format).jpegData(withCompressionQuality: 0.88) { _ in image.draw(in: rect) }
    }
}

/// Everything around the frame, which sits in the middle.
private struct Surroundings: Shape {
    let hole: CGSize
    let round: Bool

    func path(in rect: CGRect) -> Path {
        var path = Path(rect)
        let box = CGRect(x: rect.midX - hole.width / 2, y: rect.midY - hole.height / 2, width: hole.width, height: hole.height)
        if round { path.addEllipse(in: box) } else { path.addRect(box) }
        return path
    }
}
