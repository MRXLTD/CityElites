import DesignSystem
import Observation
import SwiftUI

/// What the blocks of a page have saved, are saving, and why not (the web's `useBlock`).
@MainActor
@Observable
final class BlockSaves {
    private(set) var busy: String?
    private(set) var saved: Set<String> = []
    private(set) var failures: [String: String] = [:]
    /// One more each time something is saved, for the tap one feels.
    private(set) var times = 0

    func run(_ block: String, _ session: Session, _ work: () async throws -> Void) async {
        guard busy == nil else { return }
        busy = block
        failures[block] = nil
        defer { busy = nil }
        do {
            try await work()
            saved.insert(block)
            times += 1
        } catch {
            session.handle(error)
            failures[block] = error.localizedDescription
        }
    }
}

/// The foot of a block: Save, there only once something in it has changed; saved,
/// it goes grey and says so (user decision 2026-12-30).
struct SaveRow: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let block: String
    let saves: BlockSaves
    let changed: Bool
    /// Everything the block needs is there.
    var ready = true
    let save: @MainActor () async throws -> Void

    var body: some View {
        if let failure = saves.failures[block] {
            Text(failure).font(.footnote).foregroundStyle(theme.negative).listRowBackground(theme.surface)
        }
        if changed {
            row {
                Button(saves.busy == block ? tr("Saving") : tr("Save")) { Task { await saves.run(block, session, save) } }
                    .buttonStyle(.primaryCompact)
                    .disabled(!ready || saves.busy != nil)
            }
        } else if saves.saved.contains(block) {
            row {
                Button(tr("Saved")) {}.buttonStyle(.secondaryCompact).disabled(true).opacity(0.6)
            }
        }
    }

    private func row(@ViewBuilder _ button: () -> some View) -> some View {
        HStack {
            button()
            Spacer(minLength: 0)
        }
        .padding(.vertical, 4)
        .listRowBackground(theme.surface)
    }
}
