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
                ProgressView().frame(maxWidth: .infinity).listRowBackground(Color.clear)
            }
        }
        .topGlass()
        .scrollContentBackground(.hidden)
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .tint(theme.accent)
        .navigationTitle("About")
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
            if a.answers.count < a.maxAnswers { add("Choose a question") { editing = .chooseQuestion } }
        } header: {
            header("In your own words")
        } footer: {
            Text("Choose up to \(a.maxAnswers) questions and answer each in up to \(a.maxAnswer) characters. Everything here is optional.")
        }
    }

    private func details(_ a: AboutData) -> some View {
        Section {
            if let hours = a.hours {
                let open = hours.filter { $0.opens != nil }.map { AboutLook.day($0.day) }.joined(separator: ", ")
                row(label: "Opening hours", value: open, symbol: "hours") { editing = .hours }
            }
            ForEach(a.details) { d in
                row(label: d.label, value: d.value, symbol: d.key) { editing = .detail(d.key) }
            }
            if !a.links.isEmpty {
                let names = a.links.map { $0.name ?? $0.url.replacingOccurrences(of: "https://", with: "") }.joined(separator: ", ")
                row(label: "Links", value: names, symbol: "links") { editing = .links }
            }
            add("Add a detail") { editing = .chooseDetail }
        } header: {
            header("Good to know")
        }
    }

    private func more(_ a: AboutData) -> some View {
        Section {
            CountedField(label: "Anything else", text: $words, max: a.maxMore, lines: 4 ... 10, isLine: false)
                .listRowBackground(theme.surface)
            SaveRow(block: "more", saves: saves, changed: words.trimmingCharacters(in: .whitespacesAndNewlines) != a.more ?? "") {
                let new = try await AboutAPI.save(AboutPatch(more: words.trimmingCharacters(in: .whitespacesAndNewlines)), session)
                about = new
                words = new.more ?? ""
            }
        } header: {
            header(a.hasHours ? "More about us" : "More about me")
        } footer: {
            Text("In your own words.")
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
                .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel") { dismiss() } } }
                .navigationDestination(for: AboutEdit.self) { page($0) }
        }
        .tint(theme.accent)
        .presentationDetents([.large])
    }

    private func page(_ edit: AboutEdit) -> AnyView {
        switch edit {
        case .chooseQuestion: return AnyView(questions.navigationTitle("Choose a question").navigationBarTitleDisplayMode(.inline))
        case .chooseDetail: return AnyView(details.navigationTitle("Add a detail").navigationBarTitleDisplayMode(.inline))
        case .question(let key): return AnyView(AboutTextForm(about: about, key: key, isQuestion: true, done: done))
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
            if about.hasHours, about.hours == nil { choice("hours", "Opening hours", .hours) }
            ForEach(about.choices.filter { c in !about.details.contains { $0.key == c.key } }) { c in
                choice(c.key, c.label, .detail(c.key))
            }
            if about.links.isEmpty { choice("links", "Links", .links) }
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
                    if busy { ProgressView().tint(theme.actionFg) } else { Text("Save") }
                }
                .buttonStyle(.primary)
                .disabled(!ready || busy)
                if let removal {
                    Button("Remove") { Task { await send(removal) } }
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
                FilledField(isQuestion ? "Your answer" : "What to know", multiline: true) {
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
                    if !isQuestion, let choice { Text("For example: \(choice.example)") }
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
    @Environment(\.theme) private var theme
    let about: AboutData
    let done: (AboutData) -> Void
    @State private var week: [AboutData.Day]

    init(about: AboutData, done: @escaping (AboutData) -> Void) {
        self.about = about
        self.done = done
        let kept = about.hours ?? []
        _week = State(initialValue: (1 ... 7).map { day in kept.first { $0.day == day } ?? AboutData.Day(day: day, opens: nil, closes: nil) })
    }

    private var first: AboutData.Day? { week.first { $0.opens != nil && $0.closes != nil } }

    var body: some View {
        AboutForm(title: "Opening hours", ready: first != nil, removal: about.hours == nil ? nil : AboutPatch(clearsHours: true), patch: { AboutPatch(hours: week) }, done: done) {
            VStack(spacing: 0) {
                ForEach(week.indices, id: \.self) { i in
                    if i > 0 { Divider().overlay(theme.border) }
                    row(i)
                }
            }
            if let first, let opens = first.opens, let closes = first.closes {
                Button("Every day \(opens) to \(closes)") {
                    week = week.map { AboutData.Day(day: $0.day, opens: opens, closes: closes) }
                }
                .buttonStyle(.secondaryCompact)
            }
        }
    }

    private func row(_ i: Int) -> some View {
        let name: String = AboutLook.day(week[i].day)
        let isOpen: Bool = week[i].opens != nil
        return HStack(spacing: 8) {
            Toggle(name, isOn: Binding(get: { isOpen }, set: { open(i, $0) }))
                .labelsHidden()
                .tint(theme.switchOn)
            Text(String(name.prefix(3))).padding(.leading, 6).accessibilityHidden(true)
            Spacer(minLength: 4)
            if isOpen {
                time("\(name), opens at", Binding(get: { week[i].opens }, set: { week[i].opens = $0 }))
                time("\(name), closes at", Binding(get: { week[i].closes }, set: { week[i].closes = $0 }))
            } else {
                Text("Closed").foregroundStyle(theme.fgMuted)
            }
        }
        .frame(minHeight: 56)
    }

    private func open(_ i: Int, _ on: Bool) {
        let like = first
        week[i].opens = on ? like?.opens ?? "12:00" : nil
        week[i].closes = on ? like?.closes ?? "22:00" : nil
    }

    private func time(_ label: String, _ value: Binding<String?>) -> some View {
        let date = Binding<Date>(
            get: { Self.clock.date(from: value.wrappedValue ?? "12:00") ?? Date() },
            set: { value.wrappedValue = Self.clock.string(from: $0) }
        )
        return DatePicker(label, selection: date, displayedComponents: .hourAndMinute)
            .labelsHidden()
            .environment(\.locale, Locale(identifier: "en_GB"))
            .environment(\.timeZone, Self.clock.timeZone)
    }

    /// The server's "18:30", whatever the phone's own clock looks like.
    private static let clock: DateFormatter = {
        let format = DateFormatter()
        format.calendar = Calendar(identifier: .gregorian)
        format.locale = Locale(identifier: "en_US_POSIX")
        format.timeZone = TimeZone(identifier: "UTC") ?? .current
        format.dateFormat = "HH:mm"
        return format
    }()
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
        AboutForm(title: "Links", ready: !filled.isEmpty, removal: about.links.isEmpty ? nil : AboutPatch(links: []), patch: { AboutPatch(links: filled) }, done: done) {
            ForEach($links) { $row in
                VStack(spacing: 12) {
                    FilledField("Web address") {
                        TextField("", text: $row.url)
                            .keyboardType(.URL)
                            .textContentType(.URL)
                            .textInputAutocapitalization(.never)
                            .autocorrectionDisabled()
                    }
                    FilledField("Name (optional)") { TextField("", text: $row.name) }
                }
            }
            if links.count < about.maxLinks {
                Button { links.append(Row()) } label: { Label("Add a link", systemImage: "plus") }
                    .buttonStyle(.secondaryCompact)
            }
        }
    }
}
