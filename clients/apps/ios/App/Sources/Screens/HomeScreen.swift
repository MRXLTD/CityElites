import DesignSystem
import SwiftUI

struct HomeScreen: View {
    @Environment(\.theme) private var theme
    @Binding var showsCard: Bool

    private let columns = [GridItem(.flexible(), spacing: 12), GridItem(.flexible(), spacing: 12)]

    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(alignment: .leading, spacing: 28) {
                    LazyVGrid(columns: columns, spacing: 12) {
                        StatTile(value: "3", label: "Bookings")
                        StatTile(value: "12", label: "Collaborations")
                        StatTile(value: "2", label: "Requests")
                        StatTile(value: "48K", label: "Audience")
                    }

                    VStack(alignment: .leading, spacing: 12) {
                        SectionTitle("Next booking")
                        if let next = Sample.bookings.first {
                            Card {
                                VStack(alignment: .leading, spacing: 12) {
                                    HStack(alignment: .top) {
                                        VStack(alignment: .leading, spacing: 4) {
                                            Text(next.title)
                                                .displayFont(20, relativeTo: .title3)
                                                .foregroundStyle(theme.fg)
                                            Text("\(next.brand) · \(next.when)")
                                                .font(.subheadline)
                                                .foregroundStyle(theme.fgMuted)
                                        }
                                        Spacer(minLength: 8)
                                        Pill(next.status, tone: .positive)
                                    }
                                    Button("Show card") { showsCard = true }
                                        .buttonStyle(.primary)
                                }
                            }
                        }
                    }

                    VStack(alignment: .leading, spacing: 12) {
                        SectionTitle("New for you this week")
                        ScrollView(.horizontal, showsIndicators: false) {
                            HStack(alignment: .top, spacing: 16) {
                                ForEach(Sample.invitations) { item in
                                    PhotoCard(title: item.title, subtitle: item.brand, detail: item.rewards, tag: item.tag, seed: item.id)
                                        .frame(width: 256)
                                }
                            }
                        }
                    }
                }
                .padding(.horizontal, 20)
                .padding(.bottom, 32)
            }
            .background(theme.bg)
            .navigationTitle("Home")
            .toolbar {
                ToolbarItem(placement: .topBarLeading) {
                    Wordmark(AppConfig.displayName, size: 20)
                }
                ToolbarItem(placement: .topBarTrailing) {
                    Button {
                        showsCard = true
                    } label: {
                        Image(systemName: "person.text.rectangle")
                    }
                    .accessibilityLabel("My Card")
                }
            }
        }
    }
}
