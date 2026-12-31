import DesignSystem
import SwiftUI

/// A phone number as a Settings-style row: the country with its code, then the
/// rest (user decision 2026-12-25). `phone` always has the plus.
struct PhoneField: View {
    @Environment(\.theme) private var theme
    let label: String
    @Binding var phone: String
    /// In a box with the label above it (the first setup), not a row of a list.
    var boxed = false
    @State private var iso: String?
    /// As typed (a leading 0, a lone digit) for as long as it still means `phone`.
    @State private var typed: String?
    @State private var choosing = false

    private var country: Country { Country.split(phone, iso: iso).country ?? Country.named(iso) ?? Country.home }

    var body: some View {
        Group {
            if boxed {
                FilledField(label, named: false) {
                    HStack(spacing: 12) {
                        code
                        number
                    }
                }
            } else {
                HStack(spacing: 10) {
                    Text(label).foregroundStyle(theme.fg)
                    Spacer(minLength: 8)
                    code
                    number.frame(maxWidth: 150)
                }
            }
        }
        .sheet(isPresented: $choosing) {
            CountryList(chosen: country) { next in
                let digits = rest.wrappedValue
                iso = next.iso
                phone = next.number(digits)
                choosing = false
            }
        }
    }

    private var code: some View {
        Button { choosing = true } label: {
            HStack(spacing: 4) {
                Text("+\(country.dial)")
                Image(systemName: "chevron.up.chevron.down").font(.caption2.weight(.semibold))
            }
            .foregroundStyle(theme.accent)
            .frame(minHeight: 44)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(tr("Country code: \(country.name), +\(country.dial)"))
    }

    private var number: some View {
        TextField(tr("Number"), text: rest)
            .keyboardType(.phonePad)
            .textContentType(.telephoneNumber)
            .foregroundStyle(theme.fg)
            .accessibilityLabel(label)
    }

    private var rest: Binding<String> {
        Binding {
            if let typed, country.number(typed) == phone { return typed }
            return Country.split(phone, iso: iso).rest
        } set: { text in
            // A whole number pasted or filled in brings its own country.
            if text.trimmingCharacters(in: .whitespaces).hasPrefix("+") {
                typed = nil
                iso = nil
                phone = "+" + text.filter(\.isNumber)
                return
            }
            let now = country
            typed = text
            iso = now.iso
            phone = now.number(text)
        }
    }
}

private struct CountryList: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    let chosen: Country
    let choose: (Country) -> Void
    @State private var query = ""

    private var shown: [Country] {
        let words = query.trimmingCharacters(in: .whitespaces)
        guard !words.isEmpty else { return Country.all }
        let digits = words.filter(\.isNumber)
        return Country.all.filter { $0.name.localizedCaseInsensitiveContains(words) || (!digits.isEmpty && $0.dial.hasPrefix(digits)) }
    }

    var body: some View {
        NavigationStack {
            List(shown) { country in
                Button { choose(country) } label: {
                    HStack {
                        Text(country.name).foregroundStyle(theme.fg)
                        Spacer()
                        Text("+\(country.dial)").foregroundStyle(theme.fgMuted)
                        if country == chosen { Image(systemName: "checkmark").foregroundStyle(theme.accent) }
                    }
                }
                .listRowBackground(theme.surface)
            }
            .topGlass()
            .scrollContentBackground(.hidden)
            .background(theme.bg)
            .searchable(text: $query, placement: .navigationBarDrawer(displayMode: .always), prompt: tr("Country or code"))
            .navigationTitle(tr("Country code"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Cancel")) { dismiss() } } }
        }
    }
}
