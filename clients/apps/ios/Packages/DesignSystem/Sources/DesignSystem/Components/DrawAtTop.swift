import SwiftUI
import UIKit

public extension View {
    /// For a page with something at its top that opens and closes as the page is drawn there
    /// (Discover's map). It takes a swipe of its own (user decision 2026-12-31): one that begins
    /// while the page has come to rest at its top, and is let go well below or above it. The
    /// swing of a page thrown back to its top never does it.
    func turnsWhenDrawnAtTop(isOpen: Bool, turn: @escaping () -> Void) -> some View {
        background { DrawWatch(isOpen: isOpen, turn: turn) }
    }
}

private struct DrawWatch: UIViewRepresentable {
    let isOpen: Bool
    let turn: () -> Void

    func makeUIView(context _: Context) -> Watcher { Watcher() }

    func updateUIView(_ watcher: Watcher, context _: Context) {
        watcher.isOpen = isOpen
        watcher.turn = turn
    }

    final class Watcher: UIView {
        var isOpen = false
        var turn: (() -> Void)?
        private weak var page: UIScrollView?
        private var watching: NSKeyValueObservation?
        /// How far it is drawn down from its top (negative: scrolled up), and when it came to rest there.
        private var drawn: CGFloat = 0
        private var landed: CFTimeInterval = 0
        private var left: CFTimeInterval = 0
        private var counts = false

        override init(frame: CGRect) {
            super.init(frame: frame)
            isUserInteractionEnabled = false
        }

        @available(*, unavailable)
        required init?(coder _: NSCoder) { fatalError("Made in code only") }

        override func didMoveToWindow() {
            super.didMoveToWindow()
            if window != nil { Task { @MainActor [weak self] in self?.find() } }
        }

        private func find() {
            guard let found = ScrollWatch.Watcher.nearest(to: self), found !== page else { return }
            page?.panGestureRecognizer.removeTarget(self, action: nil)
            page = found
            found.panGestureRecognizer.addTarget(self, action: #selector(panned(_:)))
            watching = found.observe(\.contentOffset, options: [.initial, .new]) { [weak self] scroll, _ in
                MainActor.assumeIsolated {
                    self?.moved(to: -(scroll.contentOffset.y + scroll.adjustedContentInset.top))
                }
            }
        }

        private func moved(to now: CGFloat) {
            let rested: Bool = abs(drawn) < 1
            let rests: Bool = abs(now) < 1
            if rests, !rested { landed = CACurrentMediaTime() }
            if rested, !rests { left = CACurrentMediaTime() }
            drawn = now
        }

        /// A finger has just begun: the page may have moved its first points already.
        private var began: Bool {
            let now: CFTimeInterval = CACurrentMediaTime()
            let isAtRest: Bool = abs(drawn) < 1
            guard isAtRest || (now - left < 0.15 && abs(drawn) < 40) else { return false }
            // The last of several quick throws to the top isn't meant for the map either.
            return isOpen || (isAtRest ? now : left) - landed > 0.3
        }

        @objc private func panned(_ pan: UIPanGestureRecognizer) {
            switch pan.state {
            case .began:
                counts = began
            case .ended:
                guard counts else { return }
                counts = false
                let way: CGFloat = drawn
                // After the page's own answer to the finger, which would go on swinging.
                Task { @MainActor [weak self] in self?.letGo(at: way) }
            case .cancelled, .failed:
                counts = false
            default:
                break
            }
        }

        private func letGo(at way: CGFloat) {
            guard isOpen else {
                if way > 90 { turn?() }
                return
            }
            guard way < 0, let page else { return }
            // Closing ends where the page begins; half-way it goes back to the open map.
            let top = CGPoint(x: page.contentOffset.x, y: -page.adjustedContentInset.top)
            page.setContentOffset(page.contentOffset, animated: false)
            if way < -80 { turn?() }
            page.setContentOffset(top, animated: true)
        }
    }
}
