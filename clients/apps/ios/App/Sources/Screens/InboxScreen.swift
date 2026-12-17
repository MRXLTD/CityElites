import DesignSystem
import SwiftUI

struct InboxScreen: View {
    @Environment(\.theme) private var theme

    var body: some View {
        NavigationStack {
            List {
                ForEach(Sample.threads) { thread in
                    HStack(spacing: 14) {
                        Avatar(name: thread.name, size: 56)
                        VStack(alignment: .leading, spacing: 4) {
                            HStack {
                                Text(thread.name)
                                    .font(.headline)
                                    .foregroundStyle(theme.fg)
                                Spacer()
                                Text(thread.time)
                                    .font(.footnote)
                                    .foregroundStyle(theme.fgSubtle)
                            }
                            HStack(alignment: .top) {
                                Text(thread.last)
                                    .font(.subheadline)
                                    .foregroundStyle(theme.fgMuted)
                                    .lineLimit(2)
                                Spacer(minLength: 8)
                                if thread.unread > 0 {
                                    Text("\(thread.unread)")
                                        .font(.caption.weight(.semibold))
                                        .foregroundStyle(theme.actionFg)
                                        .frame(minWidth: 22, minHeight: 22)
                                        .background(theme.action, in: Capsule())
                                        .accessibilityLabel("\(thread.unread) unread")
                                }
                            }
                        }
                    }
                    .padding(.vertical, 6)
                    .listRowBackground(theme.bg)
                    .listRowSeparatorTint(theme.border)
                }
            }
            .listStyle(.plain)
            .scrollContentBackground(.hidden)
            .background(theme.bg)
            .navigationTitle("Inbox")
        }
    }
}
