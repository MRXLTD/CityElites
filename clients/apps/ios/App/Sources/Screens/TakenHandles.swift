import DesignSystem
import SwiftUI

/// Whether another member has one of the social media profiles already: asked while
/// they are typed, in the first setup and in Your profile (user decision 2026-12-31).
@MainActor @Observable
final class TakenHandles {
    /// By platform: the handle the server was asked about, and what it said.
    private var said: [String: (handle: String, message: String)] = [:]
    private var asked: [String: String]?

    func message(_ platform: String, _ handle: String) -> String? {
        guard let known = said[platform], known.handle == handle else { return nil }
        return known.message
    }

    /// Without an answer (no internet), saving says what is wrong.
    func isReady(_ handles: [String: String]) -> Bool {
        asked == Self.filled(handles) && said.isEmpty
    }

    func look(_ handles: [String: String], _ account: AccountData, _ session: Session) async {
        let wanted: [String: String] = Self.filled(handles)
        guard wanted != asked else { return }
        try? await Task.sleep(for: .milliseconds(400))
        guard !Task.isCancelled else { return }
        let problems: [String: String] = (try? await AccountAPI.takenSocials(account.socialItems(wanted), session)) ?? [:]
        guard !Task.isCancelled else { return }
        var now: [String: (handle: String, message: String)] = [:]
        for (platform, message) in problems { now[platform] = (handle: wanted[platform] ?? "", message: message) }
        said = now
        asked = wanted
    }

    private static func filled(_ handles: [String: String]) -> [String: String] { handles.filter { !$0.value.isEmpty } }
}

/// What is wrong with a handle, below its field.
struct TakenNote: View {
    @Environment(\.theme) private var theme
    let message: String

    var body: some View {
        Text(message)
            .font(.footnote)
            .foregroundStyle(theme.negative)
            .fixedSize(horizontal: false, vertical: true)
            .frame(maxWidth: .infinity, alignment: .leading)
    }
}
