import DesignSystem
import SwiftUI
import UIKit

/// My Card: the member card on black, full screen; any tap puts it away.
/// It turns with the phone (upright card upright, landscape card sideways),
/// and the screen stays awake while it is open (the web's wake lock).
struct MyCardScreen: View {
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    @State private var card: MemberCardData?
    @State private var failure: String?

    var body: some View {
        GeometryReader { geometry in
            let landscape = geometry.size.width > geometry.size.height
            ZStack {
                Color.black.ignoresSafeArea()
                content(landscape: landscape)
                    .padding(.horizontal, landscape ? 0 : 20)
                    .padding(.vertical, landscape ? 12 : 0)
                    .frame(maxWidth: .infinity, maxHeight: .infinity)
            }
        }
        .contentShape(Rectangle())
        .onTapGesture { dismiss() }
        .task { await load() }
        .task {
            // Screenshots: turn once the cover has finished presenting.
            guard LaunchOptions.turnsSideways else { return }
            try? await Task.sleep(for: .seconds(1))
            Orientation.turnSideways()
        }
        .onAppear {
            UIApplication.shared.isIdleTimerDisabled = true
            Orientation.unlock()
        }
        .onDisappear {
            UIApplication.shared.isIdleTimerDisabled = false
            Orientation.lockUpright()
        }
        .statusBarHidden()
        .persistentSystemOverlays(.hidden)
        .accessibilityAction(named: tr("Put the card away")) { dismiss() }
    }

    @ViewBuilder
    private func content(landscape: Bool) -> some View {
        if let card {
            MemberCard(
                house: AppConfig.displayName,
                name: card.name,
                handle: card.handle,
                tier: card.tierLabel,
                facts: [.init(tr("Card number"), card.numberInBlocks), .init(tr("Member since"), card.memberSinceLabel)],
                code: card.url,
                finish: card.finish,
                shimmer: card.shimmer,
                landscape: landscape,
                elite: card.isElite
            )
        } else if let failure {
            VStack(spacing: 16) {
                Text(failure)
                    .multilineTextAlignment(.center)
                    .foregroundStyle(.white.opacity(0.8))
                // Always on black, so white whatever the theme.
                Button {
                    Task { await load() }
                } label: {
                    Text(tr("Try again"))
                        .controlLabel(size: 13)
                        .foregroundStyle(.white)
                        .frame(width: 200, height: 48)
                        .overlay { Capsule().strokeBorder(.white.opacity(0.4), lineWidth: 1) }
                }
                .buttonStyle(.plain)
            }
            .padding(32)
        } else {
            LoadingMemberCard(landscape: landscape)
        }
    }

    private func load() async {
        // A preview build (no server) shows the sample member.
        guard let api = session.api, session.me != nil else {
            card = Sample.card
            return
        }
        failure = nil
        if card == nil { card = api.last("me/card") }
        do {
            card = try await api.get("me/card")
        } catch {
            session.handle(error)
            if card == nil { failure = error.localizedDescription }
        }
    }
}
