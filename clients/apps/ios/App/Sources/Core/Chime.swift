import AVFoundation
import UIKit

/// The web's message chime (App Settings → Sound). Ambient, so the ring/silent
/// switch mutes it and it never stops the member's music.
@MainActor
enum Chime {
    private static var player: AVAudioPlayer?

    static func play() {
        guard let asset = NSDataAsset(name: "ChimeChat") else { return }
        try? AVAudioSession.sharedInstance().setCategory(.ambient, options: .mixWithOthers)
        player = try? AVAudioPlayer(data: asset.data)
        player?.play()
    }
}
