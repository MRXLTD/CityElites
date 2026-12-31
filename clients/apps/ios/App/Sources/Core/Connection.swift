import DesignSystem
import Observation
import SwiftUI

/// Whether the server answers. One lost request is no lost connection: it is
/// only said after a second one, and we knock until somebody opens.
@MainActor
@Observable
final class Connection {
    static let shared = Connection()

    private(set) var isLost = false
    @ObservationIgnored private var silent = 0
    @ObservationIgnored private var knocking: Task<Void, Never>?
    /// Asks the server something small; it says by itself whether it was answered.
    @ObservationIgnored var knock: (@MainActor () async -> Void)?

    /// The server answers, only to say that the club is closed for a moment.
    @ObservationIgnored var onClosed: (@MainActor () -> Void)?

    private init() {}

    nonisolated static func answered() {
        Task { @MainActor in shared.heard() }
    }

    nonisolated static func closed() {
        Task { @MainActor in
            shared.heard()
            shared.onClosed?()
        }
    }

    nonisolated static func silence() {
        Task { @MainActor in shared.lost() }
    }

    private func heard() {
        silent = 0
        knocking?.cancel()
        knocking = nil
        if isLost { isLost = false }
    }

    private func lost() {
        silent += 1
        if silent > 1, !isLost { isLost = true }
        guard knocking == nil else { return }
        knocking = Task { [weak self] in
            var pause = 2
            while !Task.isCancelled {
                try? await Task.sleep(for: .seconds(pause))
                guard !Task.isCancelled, let self else { return }
                await self.knock?()
                pause = min(30, pause * 2)
            }
        }
    }
}

extension View {
    /// A short word at the top when the connection is lost, and when it is back.
    func saysWhenOffline() -> some View { modifier(OfflineWord()) }
}

private struct OfflineWord: ViewModifier {
    @Environment(\.theme) private var theme
    @State private var word: String?

    func body(content: Content) -> some View {
        content
            .overlay(alignment: .top) {
                if let word {
                    Text(word)
                        .font(.subheadline.weight(.medium))
                        .foregroundStyle(theme.fg)
                        .padding(.horizontal, 18)
                        .padding(.vertical, 10)
                        .glassSurface(Capsule(), interactive: false)
                        .padding(.top, 4)
                        .transition(.move(edge: .top).combined(with: .opacity))
                        .allowsHitTesting(false)
                }
            }
            .animation(.snappy, value: word)
            .onChange(of: Connection.shared.isLost) { _, lost in
                word = lost ? tr("You’re offline") : tr("You’re back online")
                UIAccessibility.post(notification: .announcement, argument: word)
            }
            .task(id: word) {
                guard word != nil, (try? await Task.sleep(for: .seconds(4))) != nil else { return }
                word = nil
            }
    }
}
