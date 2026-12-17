import DesignSystem
import SwiftUI

enum MeRoute: Hashable {
    case settings, server
}

struct MeScreen: View {
    @Environment(\.theme) private var theme
    @State private var path: [MeRoute] = LaunchOptions.opensSettings ? [.settings] : []

    var body: some View {
        NavigationStack(path: $path) {
            List {
                Section {
                    HStack(spacing: 16) {
                        Avatar(name: Sample.member, size: 112)
                        VStack(alignment: .leading, spacing: 6) {
                            Text(Sample.member)
                                .displayFont(26)
                                .foregroundStyle(theme.fg)
                            Text("@\(Sample.handle)")
                                .font(.subheadline)
                                .foregroundStyle(theme.fgMuted)
                            Pill("Well regarded", tone: .accent)
                        }
                    }
                    .padding(.vertical, 8)
                    .listRowBackground(theme.bg)
                }

                Section {
                    row("Profile", systemImage: "person")
                    row("Account", systemImage: "gearshape")
                    row("Activity", systemImage: "bell")
                    row("Card Settings", systemImage: "person.text.rectangle")
                    NavigationLink(value: MeRoute.settings) {
                        Label("App Settings", systemImage: "slider.horizontal.3")
                    }
                    .listRowBackground(theme.surface)
                }

                Section("This build") {
                    NavigationLink(value: MeRoute.server) {
                        Label("Server check", systemImage: "antenna.radiowaves.left.and.right")
                    }
                    .listRowBackground(theme.surface)
                    LabeledContent("Version", value: AppConfig.version)
                        .listRowBackground(theme.surface)
                }
            }
            .scrollContentBackground(.hidden)
            .background(theme.bg)
            .foregroundStyle(theme.fg)
            .navigationTitle("Me")
            .navigationDestination(for: MeRoute.self) { route in
                switch route {
                case .settings: AppSettingsScreen()
                case .server: ServerCheckScreen()
                }
            }
        }
    }

    /// Rows that open screens still to come (Profile, Account and so on).
    private func row(_ title: String, systemImage: String) -> some View {
        HStack {
            Label(title, systemImage: systemImage)
            Spacer()
            Text("Soon")
                .font(.footnote)
                .foregroundStyle(theme.fgSubtle)
        }
        .listRowBackground(theme.surface)
    }
}
