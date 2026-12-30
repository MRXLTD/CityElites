import DesignSystem
import SwiftUI

/// The languages somebody makes content in: chosen from a list, never typed (user decision 2026-12-30).
struct LanguagePicker: View {
    @Environment(\.theme) private var theme
    let languages: [AccountData.Language]
    let max: Int
    @Binding var chosen: [String]
    @State private var opens = false

    var body: some View {
        FlowLayout(spacing: 8) {
            ForEach(chosen, id: \.self) { code in
                if let language = languages.first(where: { $0.code == code }) { tag(language) }
            }
            if chosen.count < max {
                Button { opens = true } label: {
                    HStack(spacing: 6) {
                        Image(systemName: "plus").font(.system(size: 12, weight: .bold)).foregroundStyle(theme.accent)
                        Text("Add a language").controlLabel(size: 11).foregroundStyle(theme.fg)
                    }
                    .padding(.horizontal, 14)
                    .frame(height: 36)
                    .overlay { TokenShape(theme.radius.control).strokeBorder(theme.borderStrong, lineWidth: 1) }
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel("Add a language")
            }
        }
        .sheet(isPresented: $opens) {
            LanguageList(languages: languages.filter { !chosen.contains($0.code) }) { code in
                chosen.append(code)
                opens = false
            }
        }
    }

    private func tag(_ language: AccountData.Language) -> some View {
        HStack(spacing: 4) {
            Text(language.name).controlLabel(size: 11)
            Button { chosen.removeAll { $0 == language.code } } label: {
                Image(systemName: "xmark").font(.caption2.weight(.bold)).frame(width: 22, height: 22).contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Remove \(language.name)")
        }
        .padding(.leading, 14)
        .padding(.trailing, 8)
        .frame(height: 36)
        .foregroundStyle(theme.actionFg)
        .background(theme.action, in: TokenShape(theme.radius.pill))
    }
}

private struct LanguageList: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    let languages: [AccountData.Language]
    let choose: (String) -> Void
    @State private var query = ""

    private var shown: [AccountData.Language] {
        let wanted = query.trimmingCharacters(in: .whitespaces)
        return wanted.isEmpty ? languages : languages.filter { $0.name.localizedCaseInsensitiveContains(wanted) }
    }

    var body: some View {
        NavigationStack {
            List(shown) { language in
                Button(language.name) { choose(language.code) }
                    .foregroundStyle(theme.fg)
                    .listRowBackground(theme.surface)
            }
            .scrollContentBackground(.hidden)
            .background(theme.bg)
            .searchable(text: $query, placement: .navigationBarDrawer(displayMode: .always), prompt: "Search")
            .navigationTitle("Add a language")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel") { dismiss() } } }
        }
        .presentationDetents([.medium, .large])
    }
}
