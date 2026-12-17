import DesignSystem
import SwiftUI

struct DiscoverScreen: View {
    enum Show: String, CaseIterable, Identifiable {
        case eligible = "Eligible"
        case all = "All"
        var id: String { rawValue }
    }

    @Environment(\.theme) private var theme
    @State private var show: Show = .eligible

    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(spacing: 24) {
                    Picker("Show", selection: $show) {
                        ForEach(Show.allCases) { Text($0.rawValue).tag($0) }
                    }
                    .pickerStyle(.segmented)

                    ForEach(Sample.invitations) { item in
                        PhotoCard(title: item.title, subtitle: item.brand, detail: item.rewards, tag: item.tag, seed: item.id)
                    }
                }
                .padding(.horizontal, 20)
                .padding(.bottom, 32)
            }
            .background(theme.bg)
            .navigationTitle("Discover")
            .toolbar {
                ToolbarItem(placement: .topBarTrailing) {
                    Menu {
                        Button("Near me") {}
                        Button("Newest") {}
                        Button("Oldest") {}
                    } label: {
                        Image(systemName: "arrow.up.arrow.down")
                    }
                    .accessibilityLabel("Sort")
                }
            }
        }
    }
}
