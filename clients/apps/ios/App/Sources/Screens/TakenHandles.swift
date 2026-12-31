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

/// The same for an email address or a phone number, of which there is one at a time.
@MainActor @Observable
final class TakenContact {
    enum Kind { case email, phone }

    private let kind: Kind
    private var asked: String?
    private var problem: String?

    init(_ kind: Kind) { self.kind = kind }

    func message(_ value: String) -> String? { asked == Self.clean(value) ? problem : nil }

    /// `saved`: what is theirs already. Without an answer (no internet), saving says what is wrong.
    func isReady(_ value: String, saved: String = "") -> Bool {
        let now = Self.clean(value)
        return !isWorthAsking(now, saved) || (asked == now && problem == nil)
    }

    func look(_ value: String, saved: String = "", _ session: Session) async {
        let now = Self.clean(value)
        guard now != asked else { return }
        guard isWorthAsking(now, saved) else {
            asked = nil
            problem = nil
            return
        }
        try? await Task.sleep(for: .milliseconds(400))
        guard !Task.isCancelled else { return }
        let question = kind == .email ? ContactCheck(email: now) : ContactCheck(phone: now)
        let answer: String? = (try? await AccountAPI.takenContact(question, session)) ?? nil
        guard !Task.isCancelled else { return }
        problem = answer
        asked = now
    }

    /// Not before it could be one.
    private func isWorthAsking(_ value: String, _ saved: String) -> Bool {
        guard !value.isEmpty, value != Self.clean(saved) else { return false }
        guard kind == .email else { return value.count > 7 }
        let parts = value.split(separator: "@")
        return parts.count == 2 && parts[1].contains(".")
    }

    private static func clean(_ value: String) -> String { value.filter { !$0.isWhitespace } }
}

/// What is wrong with a handle, an address or a number, below its field.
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
