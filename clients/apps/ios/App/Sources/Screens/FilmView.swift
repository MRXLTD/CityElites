import AVFoundation
import SwiftUI

/// The login's film (user decision 2026-12-30): in the app itself, without a sound, over and
/// over. It is loaded behind the splash, so it runs as soon as that is gone.
@MainActor
final class Film {
    static let shared = Film()

    let player = AVQueuePlayer()
    private var looper: AVPlayerLooper?

    static var still: UIImage? {
        Bundle.main.path(forResource: "welcome", ofType: "webp").flatMap(UIImage.init(contentsOfFile:))
    }

    func prepare() {
        guard looper == nil, let url = Bundle.main.url(forResource: "welcome", withExtension: "mp4") else { return }
        Chime.leaveOthersPlaying()
        player.isMuted = true
        // Whatever plays on the phone goes on playing.
        player.allowsExternalPlayback = false
        player.preventsDisplaySleepDuringVideoPlayback = false
        looper = AVPlayerLooper(player: player, templateItem: AVPlayerItem(url: url))
    }

    /// Only while a page shows it: iOS stops it when the app goes away.
    fileprivate(set) var isShown = false

    func play() {
        guard isShown, !UIAccessibility.isReduceMotionEnabled, !LaunchOptions.isJourney else { return }
        player.play()
    }

    fileprivate func pause() { player.pause() }
}

/// Fills its frame; the film's first picture stands there until it runs, and for whoever wants no motion.
struct FilmView: View {
    var body: some View {
        ZStack {
            if let still = Film.still {
                Image(uiImage: still).resizable().scaledToFill()
            }
            FilmLayer()
        }
        .frame(minWidth: 0, maxWidth: .infinity, minHeight: 0, maxHeight: .infinity)
        .clipped()
        .allowsHitTesting(false)
        .accessibilityHidden(true)
        .onAppear {
            Film.shared.prepare()
            Film.shared.isShown = true
            Film.shared.play()
        }
        .onDisappear {
            Film.shared.isShown = false
            Film.shared.pause()
        }
    }
}

private struct FilmLayer: UIViewRepresentable {
    final class Screen: UIView {
        override static var layerClass: AnyClass { AVPlayerLayer.self }
    }

    func makeUIView(context: Context) -> Screen {
        let screen = Screen()
        screen.isUserInteractionEnabled = false
        if let layer = screen.layer as? AVPlayerLayer {
            layer.player = Film.shared.player
            layer.videoGravity = .resizeAspectFill
        }
        return screen
    }

    func updateUIView(_ view: Screen, context: Context) {}
}
