import DesignSystem
import SwiftUI
import UIKit

/// App Settings: appearance and accent, as on the web (/settings).
struct AppSettingsScreen: View {
    @Environment(\.theme) private var theme
    @Environment(AppearanceStore.self) private var appearance
    @Environment(Session.self) private var session
    @AppStorage(AccentIcon.key) private var iconFollowsAccent = false

    /// A preview build shows the sample member's switches.
    private var me: Me? { session.me ?? (session.state == .preview ? Sample.account.user : nil) }

    private let swatchColumns = Array(repeating: GridItem(.flexible(), spacing: 12), count: 6)

    var body: some View {
        @Bindable var appearance = appearance
        PageScrollView {
            VStack(alignment: .leading, spacing: 28) {
                part { look($appearance.mode) }
                if let me {
                    part { alerts(me) }
                    if let kinds = me.notifications, !kinds.isEmpty { part { NoticeChoices(kinds: kinds) } }
                }
            }
            .padding(20)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle("App settings")
        .navigationBarTitleDisplayMode(.inline)
        // Saved to the account, so the web and other devices follow.
        .onChange(of: appearance.mode) { Task { await session.saveAppearance() } }
        .onChange(of: appearance.accentName) {
            Task { await session.saveAppearance() }
            if iconFollowsAccent { AccentIcon.follow(appearance.accentName) }
        }
        .onChange(of: iconFollowsAccent) { AccentIcon.follow(appearance.accentName) }
    }

    private func look(_ mode: Binding<AppearanceMode>) -> some View {
        SettingsBlock("Appearance") {
            VStack(alignment: .leading, spacing: 18) {
                TabSlider("Appearance", selection: mode, options: AppearanceMode.allCases.map { (value: $0, label: $0.label) })
                Divider().overlay(theme.border)
                Text("Accent colour").foregroundStyle(theme.fg)
                LazyVGrid(columns: swatchColumns, spacing: 14) {
                    ForEach(Tokens.accents) { accent in swatch(accent) }
                }
                if UIApplication.shared.supportsAlternateIcons {
                    Checkbox("Apply to app icon", isOn: $iconFollowsAccent)
                }
            }
        }
    }

    private func swatch(_ accent: AccentTokens) -> some View {
        let isOn: Bool = appearance.accentName == accent.name
        return Button { appearance.accentName = accent.name } label: {
            Circle()
                .fill(accent.swatch.color)
                .frame(width: 38, height: 38)
                .overlay {
                    if isOn {
                        Image(systemName: "checkmark")
                            .font(.system(size: 15, weight: .bold))
                            .foregroundStyle((theme.isDark ? accent.dark : accent.light).onFill.color)
                    }
                }
                .padding(3)
                .overlay { Circle().strokeBorder(isOn ? theme.fg : Color.clear, lineWidth: 2) }
        }
        .buttonStyle(.plain)
        .accessibilityLabel(accent.label)
        .accessibilityAddTraits(isOn ? .isSelected : [])
    }

    private func alerts(_ me: Me) -> some View {
        SettingsBlock("Notifications") {
            VStack(alignment: .leading, spacing: 14) {
                PushSwitch()
                Divider().overlay(theme.border)
                Toggle(isOn: Binding(get: { me.notificationSoundEnabled ?? true }, set: { on in Task { await saveSound(on) } })) {
                    VStack(alignment: .leading, spacing: 2) {
                        Text("Sound")
                        Text("One chime for new messages, another for everything else.")
                            .font(.footnote)
                            .foregroundStyle(theme.fgMuted)
                    }
                }
                .tint(theme.switchOn)
            }
        }
    }

    private func saveSound(_ on: Bool) async {
        guard let api = session.api else { return }
        do {
            _ = try await api.patch("me/preferences", PreferencesPatch(notificationSoundEnabled: on), as: Empty.self)
            await session.reloadMe()
            if on { Chime.conversation.play(asked: true) }
        } catch {
            session.handle(error)
        }
    }
}

/// Settings that belong together, on a raised surface with their name above (user decision 2026-12-30).
struct SettingsBlock<Content: View>: View {
    @Environment(\.theme) private var theme
    private let title: String
    private let content: Content

    init(_ title: String, @ViewBuilder content: () -> Content) {
        self.title = title
        self.content = content()
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            Text(title).controlLabel(size: 11).foregroundStyle(theme.fgMuted).padding(.horizontal, 16)
            content
                .foregroundStyle(theme.fg)
                .padding(16)
                .frame(maxWidth: .infinity, alignment: .leading)
                .background(theme.surface, in: TokenShape(theme.radius.lg))
                .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        }
    }
}
