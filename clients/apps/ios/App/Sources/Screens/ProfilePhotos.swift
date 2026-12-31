import DesignSystem
import SwiftUI

/// Which of a profile's photos is in front. They slide on by themselves until
/// somebody moves them by hand (user decision 2026-12-26).
@MainActor
@Observable
final class Slides {
    var index = 0
    /// Where the photos stand, in photos: between two while a finger moves them.
    private(set) var across: CGFloat = 0
    private(set) var isStopped = false

    /// The scroller above the photos has moved to there. In between two there is a finger on it.
    func moved(to place: CGFloat, of count: Int) {
        let held: CGFloat = min(max(place, 0), CGFloat(max(0, count - 1)))
        guard abs(held - across) > 0.0005 else { return }
        if abs(held - held.rounded()) > 0.01 { isStopped = true }
        across = held
    }

    /// Chosen by hand.
    func open(_ i: Int) {
        isStopped = true
        glide(to: i)
    }

    func glide(to i: Int) {
        withAnimation(.smooth(duration: 0.6)) { across = CGFloat(i) }
        index = i
    }
}

/// Over the big photo: swiped to the next one, tapped to see them large. The
/// photos themselves lie behind the page (`ProfileCover`) and follow it.
struct PhotoSwipe: View {
    let name: String
    let count: Int
    let isMine: Bool
    let size: CGSize
    let slides: Slides
    let tap: () -> Void

    var body: some View {
        let place = Binding<Int?>(get: { slides.index }, set: { if let new = $0, new != slides.index { slides.index = new } })
        ScrollView(.horizontal) {
            HStack(spacing: 0) {
                ForEach(0 ..< count, id: \.self) { i in
                    Button(action: tap) {
                        Color.clear.frame(width: size.width, height: size.height).contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(label(i))
                    .accessibilityHidden(i != slides.index)
                    .id(i)
                }
            }
            .scrollTargetLayout()
            .onGeometryChange(for: CGFloat.self) { $0.frame(in: .scrollView(axis: .horizontal)).minX } action: { x in
                slides.moved(to: -x / max(1, size.width), of: count)
            }
        }
        .scrollTargetBehavior(.paging)
        .scrollPosition(id: place)
        .scrollIndicators(.hidden)
        .scrollDisabled(count < 2)
        .frame(width: size.width, height: size.height)
    }

    private func label(_ i: Int) -> String {
        let whose = isMine ? tr("View or change your photo") : tr("View \(name)'s photo")
        return count > 1 ? tr("\(whose), \(i + 1) of \(count)") : whose
    }
}

/// The small round photos at the right of the big one (user decision
/// 2026-12-26): the one in front has a white edge, a tap goes there.
struct PhotoStrip: View {
    @Environment(\.theme) private var theme
    let photos: [URL]
    let slides: Slides

    static func height(_ count: Int) -> CGFloat { CGFloat(count) * 28 + 4 }

    var body: some View {
        VStack(spacing: 0) {
            ForEach(Array(photos.enumerated()), id: \.offset) { i, url in
                let isOn: Bool = i == slides.index
                Button { slides.open(i) } label: {
                    RemotePhoto(url: url)
                        .frame(width: 22, height: 22)
                        .clipShape(Circle())
                        .overlay { Circle().strokeBorder(theme.onPhoto, lineWidth: isOn ? 1.5 : 0) }
                        .opacity(isOn ? 1 : 0.7)
                        // Small to see (user decision 2026-12-26), larger to tap.
                        .padding(.vertical, 3)
                        .padding(.horizontal, 11)
                        .contentShape(Rectangle())
                        .padding(.horizontal, -11)
                }
                .buttonStyle(.plain)
                .accessibilityLabel(tr("Photo \(i + 1)"))
                .accessibilityAddTraits(isOn ? .isSelected : [])
            }
        }
        .padding(.vertical, 2)
        .padding(.horizontal, 5)
        .glassSurface(Capsule(), tint: Color.black.opacity(0.25))
        .animation(.easeOut(duration: 0.2), value: slides.index)
    }
}
