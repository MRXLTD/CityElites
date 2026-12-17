import DesignSystem
import SwiftUI

/// App Settings: appearance and accent, as on the web (/settings).
struct AppSettingsScreen: View {
    @Environment(\.theme) private var theme
    @Environment(AppearanceStore.self) private var appearance
    @Environment(Session.self) private var session

    private let swatchColumns = Array(repeating: GridItem(.flexible(), spacing: 12), count: 6)

    var body: some View {
        @Bindable var appearance = appearance
        ScrollView {
            VStack(alignment: .leading, spacing: 28) {
                VStack(alignment: .leading, spacing: 12) {
                    Text("Appearance")
                        .controlLabel()
                        .foregroundStyle(theme.fgMuted)
                    Picker("Appearance", selection: $appearance.mode) {
                        ForEach(AppearanceMode.allCases) { Text($0.label).tag($0) }
                    }
                    .pickerStyle(.segmented)
                }

                VStack(alignment: .leading, spacing: 12) {
                    Text("Accent colour")
                        .controlLabel()
                        .foregroundStyle(theme.fgMuted)
                    LazyVGrid(columns: swatchColumns, spacing: 14) {
                        ForEach(Tokens.accents) { accent in
                            Button {
                                appearance.accentName = accent.name
                            } label: {
                                Circle()
                                    .fill(accent.swatch.color)
                                    .frame(width: 40, height: 40)
                                    .overlay {
                                        if appearance.accentName == accent.name {
                                            Image(systemName: "checkmark")
                                                .font(.system(size: 15, weight: .bold))
                                                .foregroundStyle((theme.isDark ? accent.dark : accent.light).onFill.color)
                                        }
                                    }
                                    .padding(3)
                                    .overlay {
                                        Circle().strokeBorder(appearance.accentName == accent.name ? theme.fg : Color.clear, lineWidth: 2)
                                    }
                            }
                            .buttonStyle(.plain)
                            .accessibilityLabel(accent.label)
                            .accessibilityAddTraits(appearance.accentName == accent.name ? .isSelected : [])
                        }
                    }
                }

                VStack(alignment: .leading, spacing: 12) {
                    Text("Preview")
                        .controlLabel()
                        .foregroundStyle(theme.fgMuted)
                    MemberCardFace(name: session.me?.displayName ?? Sample.member, cardNumber: Sample.cardNumber, tier: "Insider")
                    Button("Primary action") {}
                        .buttonStyle(.primary)
                    Button("Secondary action") {}
                        .buttonStyle(.secondary)
                    HStack(spacing: 8) {
                        Pill("Needs you", tone: .accent)
                        Pill("Confirmed", tone: .positive)
                        Pill("Declined", tone: .negative)
                        Pill("Past")
                    }
                }
            }
            .padding(20)
        }
        .background(theme.bg)
        .navigationTitle("App Settings")
        .navigationBarTitleDisplayMode(.inline)
        // Saved to the account, so the web and other devices follow.
        .onChange(of: appearance.mode) { Task { await session.saveAppearance() } }
        .onChange(of: appearance.accentName) { Task { await session.saveAppearance() } }
    }
}
