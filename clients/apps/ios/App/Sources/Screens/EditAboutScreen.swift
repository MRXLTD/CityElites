import DesignSystem
import SwiftUI

/// Your profile → About (user decision 2026-12-26; the web's `EditAboutScreen`):
/// up to three of ten questions, what is good to know, and a few words of one's
/// own. Everything is optional; what is empty is never shown.
struct EditAboutScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var about: AboutData?
    @State private var failure: String?
    @State private var editing: AboutEdit?
    @State private var words = ""
    @State private var saves = BlockSaves()

    var body: some View {
        List {
            if let failure { FormMessage(failure).listRowBackground(Color.clear) }
            if let about {
                part { answers(about) }
                part { details(about) }
                part { more(about) }
            } else if failure == nil {
                LoadingForm([3, 3, 1]).inListRow()
            }
        }
        .topGlass()
        .scrollContentBackground(.hidden)
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .tint(theme.accent)
        .navigationTitle(tr("About"))
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
        .sheet(item: $editing) { edit in
            if let about {
                AboutSheet(about: about, first: edit) { self.about = $0 }
            }
        }
    }

    private func header(_ text: String) -> some View {
        Text(text).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
    }

    private func answers(_ a: AboutData) -> some View {
        Section {
            ForEach(a.answers) { x in
                row(label: x.question, value: x.answer) { editing = .question(x.key) }
            }
            if a.answers.count < a.maxAnswers { add(tr("Choose a question")) { editing = .chooseQuestion } }
        } header: {
            header(tr("In your own words"))
        } footer: {
            Text(tr("Choose up to \(a.maxAnswers) questions and answer each in up to \(a.maxAnswer) characters. Everything here is optional."))
        }
    }

    private func details(_ a: AboutData) -> some View {
        Section {
            if let hours = a.hours {
                let open = hours.filter { $0.opens != nil }.map { AboutLook.day($0.day) }.joined(separator: ", ")
                row(label: tr("Opening hours"), value: open, symbol: "hours") { editing = .hours }
            }
            ForEach(a.details) { d in
                row(label: d.label, value: d.value, symbol: d.key) { editing = .detail(d.key) }
            }
            if !a.links.isEmpty {
                let names = a.links.map { $0.name ?? $0.url.replacingOccurrences(of: "https://", with: "") }.joined(separator: ", ")
                row(label: tr("Links"), value: names, symbol: "links") { editing = .links }
            }
            add(tr("Add a detail")) { editing = .chooseDetail }
        } header: {
            header(tr("Good to know"))
        }
    }

    private func more(_ a: AboutData) -> some View {
        Section {
            CountedField(label: tr("Anything else"), text: $words, max: a.maxMore, lines: 4 ... 10, isLine: false)
                .listRowBackground(theme.surface)
            SaveRow(block: "more", saves: saves, changed: words.trimmingCharacters(in: .whitespacesAndNewlines) != a.more ?? "") {
                let new = try await AboutAPI.save(AboutPatch(more: words.trimmingCharacters(in: .whitespacesAndNewlines)), session)
                about = new
                words = new.more ?? ""
            }
        } header: {
            header(a.hasHours ? tr("More about us") : tr("More about me"))
        } footer: {
            Text(tr("In your own words."))
        }
    }

    private func row(label: String, value: String, symbol: String? = nil, open: @escaping () -> Void) -> some View {
        Button(action: open) {
            HStack(spacing: 14) {
                if let symbol {
                    Image(systemName: AboutLook.symbol(symbol)).foregroundStyle(theme.accent).frame(width: 24).accessibilityHidden(true)
                }
                VStack(alignment: .leading, spacing: 4) {
                    Text(label).controlLabel(size: 10).foregroundStyle(theme.fgMuted)
                    Text(value).foregroundStyle(theme.fg).multilineTextAlignment(.leading)
                }
                Spacer(minLength: 8)
                Image(systemName: "pencil").font(.footnote).foregroundStyle(theme.fgSubtle).accessibilityHidden(true)
            }
            .padding(.vertical, 4)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .listRowBackground(theme.surface)
    }

    private func add(_ title: String, open: @escaping () -> Void) -> some View {
        Button(action: open) {
            HStack(spacing: 14) {
                Image(systemName: "plus").frame(width: 24)
                Text(title)
            }
            .foregroundStyle(theme.accent)
        }
        .listRowBackground(theme.surface)
    }

    private func load() async {
        do {
            let first = about == nil
            let loaded = try await AboutAPI.load(session)
            about = loaded
            if first { words = loaded.more ?? "" }
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            if about == nil { failure = error.localizedDescription }
        }
    }
}

/// What the sheet is about; a new one begins with the choice.
enum AboutEdit: Hashable, Identifiable {
    case chooseQuestion, question(String), chooseDetail, detail(String), hours, links
    var id: AboutEdit { self }
}

private struct AboutSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    let about: AboutData
    let first: AboutEdit
    let changed: (AboutData) -> Void
    @State private var path: [AboutEdit] = []

    var body: some View {
        NavigationStack(path: $path) {
            page(first)
                .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Cancel")) { dismiss() } } }
                .navigationDestination(for: AboutEdit.self) { page($0) }
        }
        .tint(theme.accent)
        .presentationDetents([.large])
    }

    private func page(_ edit: AboutEdit) -> AnyView {
        switch edit {
        case .chooseQuestion: return AnyView(questions.navigationTitle(tr("Choose a question")).navigationBarTitleDisplayMode(.inline))
        case .chooseDetail: return AnyView(details.navigationTitle(tr("Add a detail")).navigationBarTitleDisplayMode(.inline))
        case .question(let key): return AnyView(AboutTextForm(about: about, key: key, isQuestion: true, done: done))
        case .detail("languages") where about.languageChoices?.isEmpty == false: return AnyView(AboutLanguagesForm(about: about, done: done))
        case .detail(let key): return AnyView(AboutTextForm(about: about, key: key, isQuestion: false, done: done))
        case .hours: return AnyView(AboutHoursForm(about: about, done: done))
        case .links: return AnyView(AboutLinksForm(about: about, done: done))
        }
    }

    private func done(_ new: AboutData) {
        changed(new)
        dismiss()
    }

    private var questions: some View {
        List(about.questions) { q in
            let used = about.answers.contains { $0.key == q.key }
            Button { path.append(.question(q.key)) } label: {
                HStack {
                    Text(q.question).foregroundStyle(theme.fg)
                    Spacer(minLength: 8)
                    Image(systemName: used ? "checkmark" : "chevron.right").font(.footnote).foregroundStyle(theme.fgSubtle).accessibilityHidden(true)
                }
            }
            .disabled(used)
            .opacity(used ? 0.5 : 1)
            .listRowBackground(theme.surface)
        }
        .scrollContentBackground(.hidden)
        .background(theme.bg)
    }

    private var details: some View {
        List {
            if about.hasHours, about.hours == nil { choice("hours", tr("Opening hours"), .hours) }
            ForEach(about.choices.filter { c in !about.details.contains { $0.key == c.key } }) { c in
                choice(c.key, c.label, .detail(c.key))
            }
            if about.links.isEmpty { choice("links", tr("Links"), .links) }
        }
        .scrollContentBackground(.hidden)
        .background(theme.bg)
    }

    private func choice(_ key: String, _ label: String, _ next: AboutEdit) -> some View {
        Button { path.append(next) } label: {
            HStack(spacing: 14) {
                Image(systemName: AboutLook.symbol(key)).foregroundStyle(theme.accent).frame(width: 24).accessibilityHidden(true)
                Text(label).foregroundStyle(theme.fg)
                Spacer(minLength: 8)
                Image(systemName: "chevron.right").font(.footnote).foregroundStyle(theme.fgSubtle).accessibilityHidden(true)
            }
        }
        .listRowBackground(theme.surface)
    }
}

/// Saving and removing are the same everywhere in the sheet.
private struct AboutForm<Content: View>: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let title: String
    let ready: Bool
    /// Nil keeps Remove away: there is nothing yet.
    let removal: AboutPatch?
    let patch: () -> AboutPatch
    let done: (AboutData) -> Void
    @ViewBuilder let content: () -> Content
    @State private var busy = false
    @State private var failure: String?

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 20) {
                content()
                if let failure { FormMessage(failure) }
                Button { Task { await send(patch()) } } label: {
                    if busy { ProgressView().tint(theme.actionFg) } else { Text(tr("Save")) }
                }
                .buttonStyle(.primary)
                .disabled(!ready || busy)
                if let removal {
                    Button(tr("Remove")) { Task { await send(removal) } }
                        .font(.subheadline)
                        .foregroundStyle(theme.negative)
                        .buttonStyle(.plain)
                        .frame(maxWidth: .infinity, minHeight: 44)
                        .disabled(busy)
                }
            }
            .padding(20)
        }
        .scrollDismissesKeyboard(.interactively)
        .topGlass()
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .navigationTitle(title)
        .navigationBarTitleDisplayMode(.inline)
    }

    private func send(_ patch: AboutPatch) async {
        guard !busy else { return }
        busy = true
        failure = nil
        defer { busy = false }
        do {
            done(try await AboutAPI.save(patch, session))
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// One answer, or one fact.
private struct AboutTextForm: View {
    @Environment(\.theme) private var theme
    let about: AboutData
    let key: String
    let isQuestion: Bool
    let done: (AboutData) -> Void
    private let before: String?
    @State private var text: String
    @FocusState private var focused: Bool

    init(about: AboutData, key: String, isQuestion: Bool, done: @escaping (AboutData) -> Void) {
        self.about = about
        self.key = key
        self.isQuestion = isQuestion
        self.done = done
        let old = isQuestion ? about.answers.first { $0.key == key }?.answer : about.details.first { $0.key == key }?.value
        before = old
        _text = State(initialValue: old ?? "")
    }

    private var max: Int { isQuestion ? about.maxAnswer : about.maxDetail }
    private var trimmed: String { text.trimmingCharacters(in: .whitespacesAndNewlines) }
    private var choice: AboutData.Choice? { about.choices.first { $0.key == key } }
    private var title: String {
        isQuestion ? about.questions.first { $0.key == key }?.question ?? "" : choice?.label ?? ""
    }

    var body: some View {
        AboutForm(title: title, ready: !trimmed.isEmpty, removal: before == nil ? nil : patch(""), patch: { patch(trimmed) }, done: done) {
            VStack(alignment: .leading, spacing: 8) {
                FilledField(isQuestion ? tr("Your answer") : tr("What to know"), multiline: true) {
                    TextField("", text: $text, axis: .vertical)
                        .lineLimit(isQuestion ? 4 ... 8 : 2 ... 6)
                        .padding(.vertical, 14)
                        .focused($focused)
                        .onChange(of: text) { _, typed in
                            let kept = String(typed.replacingOccurrences(of: "\n", with: " ").prefix(max))
                            if kept != typed { text = kept }
                        }
                }
                HStack(alignment: .top) {
                    if !isQuestion, let choice { Text(tr("For example: \(choice.example)")) }
                    Spacer(minLength: 8)
                    Text("\(text.count) / \(max)").monospacedDigit()
                }
                .font(.footnote)
                .foregroundStyle(theme.fgMuted)
                .padding(.horizontal, 16)
            }
        }
        .onAppear { focused = true }
    }

    /// The whole list as it is to be; an empty text leaves this one out.
    private func patch(_ value: String) -> AboutPatch {
        if isQuestion {
            var all = about.answers.map { AboutPatch.Answer(key: $0.key, answer: $0.key == key ? value : $0.answer) }
            if before == nil { all.append(.init(key: key, answer: value)) }
            return AboutPatch(answers: all.filter { !$0.answer.isEmpty })
        }
        var all = about.details.filter { $0.key != key }.map { AboutPatch.Detail(key: $0.key, value: $0.value) }
        if !value.isEmpty { all.append(.init(key: key, value: value)) }
        return AboutPatch(details: all)
    }
}

/// Seven days, each open or closed; the first one's hours can be used for all.
private struct AboutHoursForm: View {
    let about: AboutData
    let done: (AboutData) -> Void
    @State private var week: [AboutData.Day]

    init(about: AboutData, done: @escaping (AboutData) -> Void) {
        self.about = about
        self.done = done
        _week = State(initialValue: WeekFields.full(about.hours))
    }

    var body: some View {
        AboutForm(title: tr("Opening hours"), ready: WeekFields.isReady(week), removal: about.hours == nil ? nil : AboutPatch(clearsHours: true), patch: { AboutPatch(hours: week) }, done: done) {
            WeekFields(week: $week)
        }
    }
}

/// The service's languages and the staff's, in one selector.
private struct AboutLanguagesForm: View {
    @Environment(\.theme) private var theme
    let about: AboutData
    let done: (AboutData) -> Void
    @State private var chosen: [String]

    init(about: AboutData, done: @escaping (AboutData) -> Void) {
        self.about = about
        self.done = done
        _chosen = State(initialValue: about.languages ?? [])
    }

    var body: some View {
        let has: Bool = about.details.contains { $0.key == "languages" }
        AboutForm(title: tr("Languages"), ready: !chosen.isEmpty, removal: has ? AboutPatch(languages: []) : nil, patch: { AboutPatch(languages: chosen) }, done: done) {
            Text(tr("Up to {max} languages you create in. Brands look for them.")).font(.subheadline).foregroundStyle(theme.fgMuted)
            LanguagePicker(languages: about.languageChoices ?? [], max: about.maxLanguages ?? 8, chosen: $chosen)
        }
    }
}

private struct AboutLinksForm: View {
    let about: AboutData
    let done: (AboutData) -> Void
    @State private var links: [Row]

    struct Row: Identifiable {
        let id = UUID()
        var url = ""
        var name = ""
    }

    init(about: AboutData, done: @escaping (AboutData) -> Void) {
        self.about = about
        self.done = done
        let kept = about.links.map { Row(url: $0.url, name: $0.name ?? "") }
        _links = State(initialValue: kept.isEmpty ? [Row()] : kept)
    }

    private var filled: [AboutData.Link] {
        links.compactMap { row in
            let url = row.url.trimmingCharacters(in: .whitespacesAndNewlines)
            let name = row.name.trimmingCharacters(in: .whitespacesAndNewlines)
            return url.isEmpty ? nil : AboutData.Link(name: name.isEmpty ? nil : name, url: url)
        }
    }

    var body: some View {
        AboutForm(title: tr("Links"), ready: !filled.isEmpty, removal: about.links.isEmpty ? nil : AboutPatch(links: []), patch: { AboutPatch(links: filled) }, done: done) {
            ForEach($links) { $row in
                VStack(spacing: 12) {
                    FilledField(tr("Web address")) {
                        TextField("", text: $row.url)
                            .keyboardType(.URL)
                            .textContentType(.URL)
                            .textInputAutocapitalization(.never)
                            .autocorrectionDisabled()
                    }
                    FilledField(tr("Name (optional)")) { TextField("", text: $row.name) }
                }
            }
            if links.count < about.maxLinks {
                Button { links.append(Row()) } label: { Label(tr("Add a link"), systemImage: "plus") }
                    .buttonStyle(.secondaryCompact)
            }
        }
    }
}
