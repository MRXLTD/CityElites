import DesignSystem
import SwiftUI

/// A member's photos, large as rounded squares on black, to swipe through; it
/// opens at the one that was tapped (user decisions 2026-12-26). A tap beside
/// them or a pull down closes it.
struct PhotoGallery: View {
    @Environment(\.theme) private var theme
    let photos: [URL]
    let name: String
    let close: () -> Void
    @State private var index: Int
    @State private var drag: CGFloat = 0

    init(photos: [URL], start: Int, name: String, close: @escaping () -> Void) {
        self.photos = photos
        self.name = name
        self.close = close
        _index = State(initialValue: min(max(0, start), max(0, photos.count - 1)))
    }

    /// The black behind thins out as the photo is dragged away.
    private var dimming: Double { 1 - min(0.6, Double(abs(drag)) / 600) }

    var body: some View {
        ZStack {
            Color.black.opacity(dimming).ignoresSafeArea()
            TabView(selection: $index) {
                ForEach(Array(photos.enumerated()), id: \.offset) { i, url in
                    ZStack {
                        Color.clear.contentShape(Rectangle()).onTapGesture(perform: close)
                        photo(url, i)
                    }
                    .tag(i)
                }
            }
            .tabViewStyle(.page(indexDisplayMode: photos.count > 1 ? .always : .never))
            .offset(y: drag)
            .simultaneousGesture(pull)
        }
        .overlay(alignment: .topTrailing) {
            Button(action: close) {
                Image(systemName: "xmark").font(.headline).foregroundStyle(.white).frame(width: 44, height: 44)
            }
            .accessibilityLabel(tr("Close"))
            .padding(8)
        }
        .environment(\.colorScheme, .dark)
        .presentationBackground(.clear)
    }

    private func photo(_ url: URL, _ i: Int) -> some View {
        RemotePhoto(url: url)
            .aspectRatio(1, contentMode: .fit)
            .clipShape(TokenShape(theme.radius.xl))
            .frame(maxWidth: 640)
            .padding(16)
            .accessibilityElement()
            .accessibilityLabel(photos.count > 1 ? tr("Photo \(i + 1) of \(photos.count)") : tr("\(name)'s photo"))
            .accessibilityAddTraits(.isImage)
    }

    /// Down or up closes; sideways is the next photo's.
    private var pull: some Gesture {
        DragGesture(minimumDistance: 20)
            .onChanged { (value: DragGesture.Value) in
                if abs(value.translation.height) > abs(value.translation.width) || drag != 0 { drag = value.translation.height }
            }
            .onEnded { _ in
                if abs(drag) > 120 { close() } else { withAnimation(.snappy) { drag = 0 } }
            }
    }
}
