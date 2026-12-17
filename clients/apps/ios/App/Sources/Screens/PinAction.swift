import DesignSystem
import SwiftUI

/// "Show PIN", beside "Show card" on the visit day: the fallback when the
/// brand cannot scan the card. The PIN counts down and can be renewed.
/// Never on the card screen itself (user decision 2026-12-17).
struct PinAction: View {
    @Environment(Session.self) private var session
    @Environment(\.theme) private var theme
    let code: String

    @State private var pin: PassPin?
    @State private var expires: Date?
    @State private var working = false
    @State private var failure: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            TimelineView(.periodic(from: .now, by: 1)) { context in
                let left = expires.map { $0.timeIntervalSince(context.date) } ?? 0
                if let pin, left > 0 {
                    HStack {
                        Text(pin.pin)
                            .displayFont(32)
                            .tracking(6)
                            .foregroundStyle(theme.accent)
                            .accessibilityLabel("PIN \(pin.pin.map(String.init).joined(separator: " "))")
                        Spacer()
                        Text("Expires in \(Self.countdown(left))")
                            .font(.footnote.monospacedDigit())
                            .foregroundStyle(theme.fgMuted)
                    }
                    .padding(.horizontal, 16)
                    .frame(minHeight: 52)
                    .background(theme.surface, in: TokenShape(theme.radius.control))
                    .overlay { TokenShape(theme.radius.control).strokeBorder(theme.border, lineWidth: 1) }
                } else {
                    Button {
                        Task { await issue() }
                    } label: {
                        Label(pin == nil ? "Show PIN" : "New PIN", systemImage: "lock")
                    }
                    .buttonStyle(.secondary)
                    .disabled(working)
                }
            }
            if let failure {
                FormMessage(failure)
            }
        }
    }

    private func issue() async {
        working = true
        failure = nil
        defer { working = false }
        do {
            let fresh = try await BookingsAPI.pin(for: code, session: session)
            pin = fresh
            expires = BookingText.parse(fresh.expiresAt)
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }

    /// "09:59"
    static func countdown(_ seconds: TimeInterval) -> String {
        let total = max(0, Int(seconds.rounded(.up)))
        return String(format: "%02d:%02d", total / 60, total % 60)
    }
}
