import DesignSystem
import SwiftUI

/// Me → Support (user decision 2026-12-18): describe the problem and send it;
/// it reaches the team and the answer comes back by email.
struct SupportScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var message = ""
    @State private var sending = false
    @State private var sent = false
    @State private var failure: String?

    private var trimmed: String { message.trimmingCharacters(in: .whitespacesAndNewlines) }
    private var email: String? { session.me?.email }

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 20) {
                if sent {
                    Text("Sent")
                        .displayFont(28)
                    Text(email.map { "Thank you. We will answer at \($0), usually within a day." } ?? "Thank you. We will answer by email, usually within a day.")
                        .foregroundStyle(theme.fgMuted)
                } else {
                    Text("Tell us what happened and what you were trying to do. " + (email.map { "We answer by email at \($0)." } ?? "We answer by email."))
                        .foregroundStyle(theme.fgMuted)
                    FilledField("How can we help?", multiline: true) {
                        TextField("", text: $message, axis: .vertical)
                            .lineLimit(6...14)
                            .padding(.vertical, 14)
                    }
                    if let failure { FormMessage(failure) }
                    Button { Task { await send() } } label: {
                        Text(sending ? "Sending…" : "Send").frame(maxWidth: .infinity)
                    }
                    .buttonStyle(.primary)
                    .disabled(sending || trimmed.count < 10)
                }
            }
            .padding(20)
        }
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .navigationTitle("Support")
        .navigationBarTitleDisplayMode(.inline)
        .sensoryFeedback(.success, trigger: sent)
    }

    private struct SupportRequest: Encodable, Sendable { let message: String }

    private func send() async {
        guard let api = session.api, session.me != nil else {
            failure = "This preview build has no server, so nothing can be sent."
            return
        }
        sending = true
        defer { sending = false }
        do {
            _ = try await api.post("support", SupportRequest(message: trimmed), as: Empty.self)
            failure = nil
            sent = true
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}
