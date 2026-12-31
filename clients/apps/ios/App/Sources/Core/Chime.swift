import AVFoundation
import UIKit

/// The web's two chimes (App Settings → Sound, user decision 2026-12-30): one for what
/// people write, one for everything else that happens. Ambient, so the ring/silent
/// switch mutes them and they never stop the member's music.
@MainActor
enum Chime: String {
    case conversation = "ChimeConversation"
    case update = "ChimeUpdate"

    private static var player: AVAudioPlayer?
    private static var last: [Chime: Date] = [:]

    /// Said before anything plays, the login's muted film too: iOS otherwise stops what other
    /// apps play the moment a player starts, whether it makes a sound or not.
    static func leaveOthersPlaying() {
        try? AVAudioSession.sharedInstance().setCategory(.ambient, options: .mixWithOthers)
    }

    /// `asked`: the member turned the sound on and wants to hear it.
    func play(asked: Bool = false) {
        // An open conversation and the red numbers may both notice the same message.
        if !asked, let last = Self.last[self], Date().timeIntervalSince(last) < 2.5 { return }
        Self.last[self] = Date()
        guard let asset = NSDataAsset(name: rawValue) else { return }
        Self.leaveOthersPlaying()
        Self.player = try? AVAudioPlayer(data: asset.data)
        Self.player?.play()
    }
}
