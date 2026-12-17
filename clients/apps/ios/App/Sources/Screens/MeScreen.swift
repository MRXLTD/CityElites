import DesignSystem
import SwiftUI

enum MeRoute: Hashable {
    case settings, server
}

struct MeScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var path: [MeRoute] = LaunchOptions.opensSettings ? [.settings] : []

    var body: some View {
        NavigationStack(path: $path) {
            List {
                Section {
                    HStack(spacing: 16) {
                        Avatar(name: name, imageURL: session.me?.imageURL, size: 112)
                        VStack(alignment: .leading, spacing: 6) {
                            Text(name)
                                .displayFont(26)
                                .foregroundStyle(theme.fg)
                            Text("@\(session.me?.username ?? Sample.handle)")
                                .font(.subheadline)
                                .foregroundStyle(theme.fgMuted)
                            if session.me == nil {
                                Pill("Well regarded", tone: .accent)
                            }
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

                if let me = session.me {
                    Section {
                        Button(role: .destructive) {
                            Task { await session.logOut() }
                        } label: {
                            Text("Log out")
                                .frame(maxWidth: .infinity)
                        }
                        .disabled(session.isWorking)
                        .listRowBackground(theme.surface)
                    } footer: {
                        Text("Signed in as \(me.email)")
                            .foregroundStyle(theme.fgSubtle)
                    }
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

    private var name: String { session.me?.displayName ?? Sample.member }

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
