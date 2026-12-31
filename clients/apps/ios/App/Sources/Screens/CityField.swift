import DesignSystem
import SwiftUI

/// A creator's city (one since 2026-12-30, U): chosen from the list that appears
/// while typing. Left without a choice, the one before stands.
struct CityField: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Binding var city: AccountData.City?
    /// In a box with the label above it (the first setup), not a row of a list.
    var boxed = false
    /// Where to look, other than among all cities (joining: those of a country, its largest ones at once).
    var find: ((String) async -> [AccountData.City])?

    @State private var query = ""
    /// Nothing before the first search.
    @State private var found: [AccountData.City]?
    @FocusState private var focused: Bool

    var body: some View {
        VStack(alignment: .leading, spacing: boxed ? 10 : 6) {
            if boxed {
                FilledField(tr("City")) { field }
            } else {
                field.frame(minHeight: 32)
            }
            if focused { results }
        }
        .task(id: query) { await search() }
        .onChange(of: focused) { if !focused { query = "" } }
    }

    /// Shows the city there is; a tap begins a new search, with the old one as its hint.
    private var field: some View {
        TextField(tr("City"), text: $query, prompt: Text(city?.label ?? tr("Search for your city")).foregroundStyle(city == nil || focused ? theme.fgSubtle : theme.fg))
            .textInputAutocapitalization(.words)
            .autocorrectionDisabled()
            .submitLabel(.done)
            .focused($focused)
            .accessibilityLabel(tr("City"))
            .accessibilityValue(query.isEmpty ? city?.label ?? "" : query)
    }

    @ViewBuilder
    private var results: some View {
        if let found {
            if found.isEmpty {
                Text(tr("No city by that name.")).font(.subheadline).foregroundStyle(theme.fgMuted).padding(.vertical, 8)
            } else {
                VStack(spacing: 0) {
                    ForEach(found.prefix(6)) { result in
                        if result.id != found.first?.id { Divider().overlay(theme.border) }
                        Button {
                            city = result
                            focused = false
                        } label: {
                            Label(result.label, systemImage: "mappin")
                                .foregroundStyle(theme.fg)
                                .frame(maxWidth: .infinity, minHeight: 44, alignment: .leading)
                                .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                    }
                }
                .padding(.horizontal, boxed ? 16 : 0)
                .background(boxed ? theme.surface : Color.clear, in: TokenShape(theme.radius.lg))
            }
        }
    }

    private func search() async {
        let text = query.trimmingCharacters(in: .whitespaces)
        guard text.count >= 2 || find != nil else { found = nil; return }
        try? await Task.sleep(for: .milliseconds(300))
        guard !Task.isCancelled else { return }
        let answer: [AccountData.City]
        if let find { answer = await find(text) } else { answer = (try? await AccountAPI.searchCities(text, session)) ?? [] }
        if !Task.isCancelled { found = answer }
    }
}
