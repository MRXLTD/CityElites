import DesignSystem
import SwiftUI
import UIKit

/// App Settings: appearance and accent, as on the web (/settings).
struct AppSettingsScreen: View {
    @Environment(\.theme) private var theme
    @Environment(AppearanceStore.self) private var appearance
    @Environment(Session.self) private var session
    @State private var changing: String?
    @AppStorage(AccentIcon.key) private var iconFollowsAccent = false

    /// A preview build shows the sample member's switches.
    private var me: Me? {
        if let me = session.me { return me }
        guard session.state == .preview else { return nil }
        var sample = Sample.account.user
        if LaunchOptions.languages { sample.languages = [.init(code: "en", name: "English"), .init(code: "lv", name: "Latviešu"), .init(code: "et", name: "Eesti")] }
        return sample
    }

    private let swatchColumns = Array(repeating: GridItem(.flexible(), spacing: 12), count: 6)

    var body: some View {
        @Bindable var appearance = appearance
        PageScrollView {
            VStack(alignment: .leading, spacing: 28) {
                part { look($appearance.mode) }
                if let me {
                    if let languages = me.languages, languages.count > 1 { part { choice(languages, me.language ?? "en") } }
                    part { alerts(me) }
                    if let kinds = me.notifications, !kinds.isEmpty { part { NoticeChoices(kinds: kinds) } }
                }
            }
            .padding(20)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle(tr("App settings"))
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
        SettingsBlock(tr("Appearance")) {
            VStack(alignment: .leading, spacing: 18) {
                TabSlider(tr("Appearance"), selection: mode, options: AppearanceMode.allCases.map { (value: $0, label: $0.label) })
                Divider().overlay(theme.border)
                Text(tr("Accent colour")).foregroundStyle(theme.fg)
                LazyVGrid(columns: swatchColumns, spacing: 14) {
                    ForEach(Tokens.accents) { accent in swatch(accent) }
                }
                if UIApplication.shared.supportsAlternateIcons {
                    Checkbox(tr("Apply to app icon"), isOn: $iconFollowsAccent)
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
        .accessibilityLabel(tr(name: accent.label))
        .accessibilityAddTraits(isOn ? .isSelected : [])
    }

    /// Only while there is something to choose from (user decision 2026-12-30).
    private func choice(_ languages: [Me.Language], _ language: String) -> some View {
        SettingsBlock(tr("Language")) {
            FlowLayout(spacing: 4) {
                ForEach(languages) { one in
                    let isOn: Bool = one.code == (changing ?? language)
                    Button {
                        guard !isOn, changing == nil else { return }
                        changing = one.code
                        Task {
                            await session.speak(one.code)
                            changing = nil
                        }
                    } label: {
                        Text(one.name)
                            .controlLabel(size: 11)
                            .lineLimit(1)
                            .padding(.horizontal, 16)
                            .frame(height: 32)
                            .choiceGlass(Capsule(), on: isOn)
                            .padding(.vertical, 6)
                            .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityAddTraits(isOn ? .isSelected : [])
                }
            }
        }
        .sensoryFeedback(.selection, trigger: changing)
    }

    private func alerts(_ me: Me) -> some View {
        SettingsBlock(tr("Notifications")) {
            VStack(alignment: .leading, spacing: 14) {
                PushSwitch()
                Divider().overlay(theme.border)
                Toggle(isOn: Binding(get: { me.notificationSoundEnabled ?? true }, set: { on in Task { await saveSound(on) } })) {
                    VStack(alignment: .leading, spacing: 2) {
                        Text(tr("Sound"))
                        Text(tr("One chime for new messages, another for everything else."))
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
