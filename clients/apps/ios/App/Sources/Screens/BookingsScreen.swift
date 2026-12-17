import DesignSystem
import SwiftUI

struct BookingsScreen: View {
    enum Scope: String, CaseIterable, Identifiable {
        case upcoming = "Upcoming"
        case requests = "Requests"
        case past = "Past"
        var id: String { rawValue }
    }

    @Environment(\.theme) private var theme
    @State private var scope: Scope = .upcoming

    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(spacing: 12) {
                    Picker("Bookings", selection: $scope) {
                        ForEach(Scope.allCases) { Text($0.rawValue).tag($0) }
                    }
                    .pickerStyle(.segmented)
                    .padding(.bottom, 12)

                    ForEach(Sample.bookings) { booking in
                        Card {
                            HStack(alignment: .top, spacing: 12) {
                                VStack(alignment: .leading, spacing: 4) {
                                    Text(booking.title)
                                        .displayFont(19, relativeTo: .title3)
                                        .foregroundStyle(theme.fg)
                                    Text(booking.brand)
                                        .font(.subheadline)
                                        .foregroundStyle(theme.fgMuted)
                                    Text(booking.when)
                                        .font(.subheadline)
                                        .foregroundStyle(theme.fgMuted)
                                }
                                Spacer(minLength: 8)
                                Pill(booking.status, tone: booking.needsYou ? .accent : .neutral)
                            }
                        }
                    }
                }
                .padding(.horizontal, 20)
                .padding(.bottom, 32)
            }
            .background(theme.bg)
            .navigationTitle("Bookings")
        }
    }
}
