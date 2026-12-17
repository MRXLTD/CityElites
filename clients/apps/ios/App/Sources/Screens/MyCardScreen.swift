import DesignSystem
import SwiftUI
import UIKit

/// My Card: the member card on black, full screen; any tap closes it.
/// The screen stays awake while it is open (the web's wake lock).
struct MyCardScreen: View {
    @Environment(\.dismiss) private var dismiss
    @Environment(\.theme) private var theme

    var body: some View {
        ZStack {
            Color.black.ignoresSafeArea()
            VStack(spacing: 24) {
                MemberCardFace(name: Sample.member, cardNumber: Sample.cardNumber, tier: "Insider")
                    .padding(.horizontal, 24)
                Text("Tap anywhere to close")
                    .controlLabel(size: 11)
                    .foregroundStyle(Color.white.opacity(0.6))
            }
        }
        .contentShape(Rectangle())
        .onTapGesture { dismiss() }
        .onAppear { UIApplication.shared.isIdleTimerDisabled = true }
        .onDisappear { UIApplication.shared.isIdleTimerDisabled = false }
        .statusBarHidden()
        .accessibilityAction(named: "Close") { dismiss() }
    }
}
