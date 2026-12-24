import DesignSystem
import SwiftUI

/// Calls GET /api/v1/health on the server this build points at (API_BASE_URL).
struct ServerCheckScreen: View {
    private struct Health: Decodable {
        let status: String
        let version: String
        let time: String
    }

    private enum State {
        case idle
        case checking
        case ok(Health)
        case failed(String)
    }

    @Environment(\.theme) private var theme
    @SwiftUI.State private var state: State = .idle

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 20) {
                Card {
                    VStack(alignment: .leading, spacing: 8) {
                        Text("Server")
                            .controlLabel(size: 11)
                            .foregroundStyle(theme.fgMuted)
                        Text(AppConfig.apiBaseURL?.absoluteString ?? "Not set for this build")
                            .font(.body.monospaced())
                            .foregroundStyle(theme.fg)
                            .textSelection(.enabled)
                    }
                }

                Button("Check the server") {
                    Task { await check() }
                }
                .buttonStyle(.primary)
                .disabled(AppConfig.apiBaseURL == nil || isChecking)

                result
            }
            .padding(20)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle("Server check")
        .navigationBarTitleDisplayMode(.inline)
    }

    private var isChecking: Bool {
        if case .checking = state { return true }
        return false
    }

    @ViewBuilder
    private var result: some View {
        switch state {
        case .idle:
            EmptyView()
        case .checking:
            ProgressView().tint(theme.accent)
        case .ok(let health):
            Card {
                VStack(alignment: .leading, spacing: 8) {
                    Pill("Reachable", tone: .positive)
                    LabeledContent("Status", value: health.status)
                    LabeledContent("API version", value: health.version)
                    LabeledContent("Server time", value: health.time)
                }
                .foregroundStyle(theme.fg)
            }
        case .failed(let message):
            Card {
                VStack(alignment: .leading, spacing: 8) {
                    Pill("Not reachable", tone: .negative)
                    Text(message)
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                }
            }
        }
    }

    private func check() async {
        guard let base = AppConfig.apiBaseURL else { return }
        state = .checking
        do {
            var request = URLRequest(url: base.appending(path: "api/v1/health"))
            request.setValue("application/json", forHTTPHeaderField: "Accept")
            let (data, response) = try await URLSession.shared.data(for: request)
            guard let http = response as? HTTPURLResponse, http.statusCode == 200 else {
                state = .failed("The server answered with an error.")
                return
            }
            state = .ok(try JSONDecoder().decode(Health.self, from: data))
        } catch {
            state = .failed(error.localizedDescription)
        }
    }
}
