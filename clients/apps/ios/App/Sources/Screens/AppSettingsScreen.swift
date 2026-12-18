import DesignSystem
import SwiftUI
import UIKit

/// App Settings: appearance and accent, as on the web (/settings).
struct AppSettingsScreen: View {
    @Environment(\.theme) private var theme
    @Environment(AppearanceStore.self) private var appearance
    @Environment(Session.self) private var session
    @AppStorage(AccentIcon.key) private var iconFollowsAccent = false

    private let swatchColumns = Array(repeating: GridItem(.flexible(), spacing: 12), count: 6)

    var body: some View {
        @Bindable var appearance = appearance
        PageScrollView {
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
                    if UIApplication.shared.supportsAlternateIcons {
                        Button {
                            iconFollowsAccent.toggle()
                        } label: {
                            HStack(spacing: 12) {
                                RoundedRectangle(cornerRadius: 6, style: .continuous)
                                    .fill(iconFollowsAccent ? theme.action : Color.clear)
                                    .strokeBorder(iconFollowsAccent ? Color.clear : theme.fgMuted, lineWidth: 1.5)
                                    .frame(width: 24, height: 24)
                                    .overlay {
                                        if iconFollowsAccent {
                                            Image(systemName: "checkmark")
                                                .font(.system(size: 13, weight: .bold))
                                                .foregroundStyle(theme.actionFg)
                                        }
                                    }
                                Text("Apply to app icon")
                                    .foregroundStyle(theme.fg)
                                Spacer(minLength: 0)
                            }
                            .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                        .padding(.top, 6)
                        .accessibilityAddTraits(iconFollowsAccent ? .isSelected : [])
                    }
                }

                if session.me != nil {
                    VStack(alignment: .leading, spacing: 12) {
                        Text("Notifications")
                            .controlLabel()
                            .foregroundStyle(theme.fgMuted)
                        Toggle(isOn: Binding(get: { session.me?.notificationSoundEnabled ?? true }, set: { on in Task { await saveSound(on) } })) {
                            VStack(alignment: .leading, spacing: 2) {
                                Text("Sound")
                                Text("Play a chime when a new message arrives.")
                                    .font(.footnote)
                                    .foregroundStyle(theme.fgMuted)
                            }
                        }
                        .tint(theme.action)
                    }
                }

                VStack(alignment: .leading, spacing: 12) {
                    Text("Preview")
                        .controlLabel()
                        .foregroundStyle(theme.fgMuted)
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
        .onChange(of: appearance.accentName) {
            Task { await session.saveAppearance() }
            if iconFollowsAccent { AccentIcon.follow(appearance.accentName) }
        }
        .onChange(of: iconFollowsAccent) { AccentIcon.follow(appearance.accentName) }
    }

    private func saveSound(_ on: Bool) async {
        guard let api = session.api else { return }
        do {
            _ = try await api.patch("me/preferences", PreferencesPatch(notificationSoundEnabled: on), as: Empty.self)
            await session.reloadMe()
            if on { Chime.play() }
        } catch {
            session.handle(error)
        }
    }
}
