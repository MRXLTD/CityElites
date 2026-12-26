import DesignSystem
import SwiftUI

/// The trips ahead of a creator, on their own profile: to add to and to change
/// (the web's `TripsSection`).
struct TripsSection: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var trips: TripList?
    @State private var failure: String?
    @State private var editing: Trip?
    @State private var adds = false

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            VStack(alignment: .leading, spacing: 4) {
                SectionTitle("Trips")
                Text("Brands there see that you’re coming, and Discover shows you what is open on those days. It’s also on your profile.")
                    .font(.footnote)
                    .foregroundStyle(theme.fgMuted)
            }
            if let trips { list(trips) } else if failure == nil { ProgressView().frame(maxWidth: .infinity) }
            if let failure { FormMessage(failure) }
        }
        .task { await load() }
        .sheet(item: $editing) { trip in TripSheet(trip: trip) { list, _ in trips = list } }
        .sheet(isPresented: $adds) { TripSheet(trip: nil) { list, _ in trips = list } }
    }

    @ViewBuilder
    private func list(_ trips: TripList) -> some View {
        if trips.data.isEmpty {
            Text("No trips planned.").font(.subheadline).foregroundStyle(theme.fgMuted)
        } else {
            VStack(spacing: 0) {
                ForEach(trips.data) { trip in
                    if trip.id != trips.data.first?.id { Divider().overlay(theme.border) }
                    Button { editing = trip } label: { TripRow(place: trip.place, days: trip.days, symbol: "pencil") }
                        .buttonStyle(.plain)
                        .accessibilityLabel("Edit the trip to \(trip.city), \(trip.days)")
                }
            }
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        }
        if trips.data.count < trips.max {
            Button { adds = true } label: { Label("Add a trip", systemImage: "plus") }.buttonStyle(.secondaryCompact)
        } else {
            Text("Up to \(trips.max) trips at a time.").font(.footnote).foregroundStyle(theme.fgMuted)
        }
    }

    private func load() async {
        do {
            trips = try await TripsAPI.list(session)
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// Where to and when, in a list.
struct TripRow: View {
    @Environment(\.theme) private var theme
    let place: String
    let days: String
    var symbol: String?

    var body: some View {
        HStack(spacing: 14) {
            Image(systemName: "mappin.and.ellipse").foregroundStyle(theme.accent).accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 3) {
                Text(place).displayFont(17, relativeTo: .body).foregroundStyle(theme.fg)
                Text(days).font(.subheadline).foregroundStyle(theme.fgMuted)
            }
            Spacer(minLength: 8)
            if let symbol { Image(systemName: symbol).foregroundStyle(theme.fgMuted).accessibilityHidden(true) }
        }
        .padding(16)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }
}

/// Add a trip, or change one: where to and which days.
struct TripSheet: View {
    private struct Place: Equatable { let id: Int; let label: String }

    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let trip: Trip?
    /// The trips as they are now, and the one just saved.
    let saved: @MainActor (TripList, Trip?) -> Void

    @State private var place: Place?
    @State private var query = ""
    @State private var found: [AccountData.City]?
    @State private var from: Date
    @State private var to: Date
    @State private var failure: String?
    @State private var working = false

    init(trip: Trip?, saved: @escaping @MainActor (TripList, Trip?) -> Void) {
        self.trip = trip
        self.saved = saved
        _place = State(initialValue: trip.map { Place(id: $0.cityId, label: $0.place) })
        let start = trip.flatMap { TripText.day($0.startsOn) } ?? Date()
        _from = State(initialValue: start)
        _to = State(initialValue: trip.flatMap { TripText.day($0.endsOn) } ?? start)
    }

    /// A trip that has begun keeps its first day.
    private var earliest: Date { min(from, Calendar.current.startOfDay(for: Date())) }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 20) {
                    if let failure { FormMessage(failure) }
                    if let place { chosen(place) } else { search }
                    Card { dates }
                    Button("Save trip") { Task { await save() } }
                        .buttonStyle(.primary)
                        .disabled(place == nil)
                    if let trip {
                        Button("Remove trip", role: .destructive) { Task { await remove(trip) } }.buttonStyle(.secondary)
                    }
                }
                .disabled(working)
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(trip == nil ? "Add a trip" : "Edit trip")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel") { dismiss() } } }
            .task(id: query) { await look() }
        }
        .presentationDetents([.large])
    }

    private func chosen(_ place: Place) -> some View {
        Card {
            HStack(spacing: 14) {
                Image(systemName: "mappin.and.ellipse").foregroundStyle(theme.accent).accessibilityHidden(true)
                Text(place.label).displayFont(17, relativeTo: .body).foregroundStyle(theme.fg)
                Spacer(minLength: 8)
                Button("Another city") { self.place = nil }.font(.subheadline).foregroundStyle(theme.accent)
            }
        }
    }

    @ViewBuilder
    private var search: some View {
        FilledField("Where to") {
            TextField("", text: $query)
                .textContentType(.addressCity)
                .autocorrectionDisabled()
                .accessibilityLabel("Where to")
        }
        if let found {
            if found.isEmpty {
                Text("No city found by that name.").font(.subheadline).foregroundStyle(theme.fgMuted)
            } else {
                VStack(spacing: 0) {
                    ForEach(found) { city in
                        if city.id != found.first?.id { Divider().overlay(theme.border) }
                        Button { choose(city) } label: {
                            HStack(spacing: 14) {
                                Image(systemName: "mappin.and.ellipse").foregroundStyle(theme.accent).accessibilityHidden(true)
                                Text(city.label).foregroundStyle(theme.fg)
                                Spacer(minLength: 0)
                            }
                            .padding(16)
                            .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                    }
                }
                .background(theme.surface, in: TokenShape(theme.radius.lg))
                .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
            }
        }
    }

    private var dates: some View {
        VStack(spacing: 0) {
            DatePicker("First day", selection: $from, in: earliest..., displayedComponents: .date).padding(.vertical, 8)
            Divider().overlay(theme.border)
            DatePicker("Last day", selection: $to, in: from..., displayedComponents: .date).padding(.vertical, 8)
        }
        .font(.subheadline)
        .foregroundStyle(theme.fg)
        .tint(theme.accent)
        .environment(\.locale, Locale(identifier: "en_GB"))
        .onChange(of: from) { if to < from { to = from } }
    }

    private func choose(_ city: AccountData.City) {
        place = Place(id: city.id, label: city.label)
        query = ""
        found = nil
    }

    private func look() async {
        let words = query.trimmingCharacters(in: .whitespaces)
        guard words.count >= 2 else {
            found = nil
            return
        }
        try? await Task.sleep(for: .milliseconds(250))
        guard !Task.isCancelled else { return }
        if let cities = try? await AccountAPI.searchCities(words, session), !Task.isCancelled { found = cities }
    }

    private func save() async {
        guard let place else { return }
        let days = (SlotBody.moment(from, anyTime: true), SlotBody.moment(to, anyTime: true))
        await run {
            let list = try await TripsAPI.save(trip?.id, city: place.id, from: from, to: to, session)
            return (list, list.data.first { trip == nil ? $0.startsOn == days.0 && $0.endsOn == days.1 : $0.id == trip?.id })
        }
    }

    private func remove(_ trip: Trip) async {
        await run { (try await TripsAPI.remove(trip.id, session), nil) }
    }

    private func run(_ call: () async throws -> (TripList, Trip?)) async {
        working = true
        failure = nil
        defer { working = false }
        do {
            let (list, mine) = try await call()
            saved(list, mine)
            dismiss()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
