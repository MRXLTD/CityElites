import DesignSystem
import PhotosUI
import QuickLook
import SwiftUI
import UniformTypeIdentifiers

/// A booking's conversation (the web's /inbox/CXXXX): messages with photos,
/// files and places, booking milestones between them, "Seen", and the
/// composer. An open conversation asks for news every few seconds.
struct ThreadScreen: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    @Environment(\.openURL) private var openURL
    let code: String

    @State private var thread: ThreadState?
    @State private var messages: [ThreadMessage] = []
    @State private var events: [ThreadState.Event] = []
    @State private var lastId = 0
    @State private var marker: String?
    /// What the last answer was called; the same again means nothing new.
    @State private var version: String?
    /// How many answers in a row brought nothing.
    @State private var quiet = 0
    @State private var failure: String?
    /// Scrolling up brings older messages by itself (user decision 2026-12-25).
    @State private var hasOlder = false
    @State private var loadingOlder = false

    @State private var draft = ""
    @State private var sending = false
    @State private var sendError: String?
    @State private var picksPhoto = false
    @State private var photoItem: PhotosPickerItem?
    @State private var picksFile = false
    @State private var takesPhoto = false
    @State private var editing: ThreadMessage?
    @State private var editText = ""
    @State private var preview: URL?
    @State private var locator = LocationFetcher()

    var body: some View {
        ScrollViewReader { reader in
            PageScrollView {
                LazyVStack(spacing: 10) {
                    if let failure {
                        FormMessage(failure).padding(.vertical, 20)
                    } else if thread == nil {
                        ProgressView().padding(.top, 60)
                    } else if items.isEmpty {
                        Text("No messages yet").font(.subheadline).foregroundStyle(theme.fgMuted).padding(.top, 60)
                    }
                    if hasOlder, let first = messages.first?.id {
                        ProgressView()
                            .frame(maxWidth: .infinity, minHeight: 44)
                            .accessibilityLabel("Loading older messages")
                            // A new one for every page: it appears again as long as there is more.
                            .id("older-\(first)")
                            .task { await loadOlder(before: first, reader) }
                    }
                    ForEach(items) { item in
                        switch item.kind {
                        case .message(let message): bubble(message, by: item.author)
                        case .event(let event):
                            if item.id == "e0", let invitation = thread?.invitation {
                                invitationCard(event, invitation)
                            } else {
                                eventCard(event)
                            }
                        }
                    }
                    Color.clear.frame(height: 1).id("end")
                }
                .padding(.horizontal, 16)
                .padding(.top, 12)
            }
            .defaultScrollAnchor(.bottom)
            .scrollDismissesKeyboard(.interactively)
            .onChange(of: messages.last?.id) {
                withAnimation(.easeOut(duration: 0.2)) { reader.scrollTo("end", anchor: .bottom) }
            }
        }
        .topGlass()
        .background(theme.bg)
        .safeAreaInset(edge: .bottom) { composer }
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            ToolbarItem(placement: .principal) {
                if let thread {
                    NavigationLink(value: AppRoute.profile(thread.other.username ?? "")) {
                    HStack(spacing: 8) {
                        Avatar(name: thread.other.name, imageURL: thread.other.imageUrl.url, size: 32, elite: thread.other.elite == true)
                        VStack(alignment: .leading, spacing: 0) {
                            Text(thread.other.name).font(.subheadline.weight(.semibold)).foregroundStyle(theme.fg).lineLimit(1)
                            Text(thread.title).font(.caption).foregroundStyle(theme.fgMuted).lineLimit(1)
                        }
                    }
                    .accessibilityElement(children: .combine)
                    }
                    .buttonStyle(.plain)
                    .disabled(thread.other.username == nil)
                }
            }
            ToolbarItem(placement: .topBarTrailing) {
                NavigationLink(value: AppRoute.booking(code)) {
                    Image(systemName: "calendar")
                }
                .accessibilityLabel("Open booking")
            }
        }
        .moreActions(on: other, report: "Report this conversation", about: .conversation(code: code)) { dismiss() }
        .task { await live() }
        .onAppear { Push.openThread.withLock { [code] open in open = code } }
        .onDisappear { Push.openThread.withLock { [code] open in if open == code { open = nil } } }
        .photosPicker(isPresented: $picksPhoto, selection: $photoItem, matching: .images)
        .onChange(of: photoItem) {
            guard let item = photoItem else { return }
            photoItem = nil
            Task { await sendPhoto(item) }
        }
        .fullScreenCover(isPresented: $takesPhoto) {
            CameraPicker { photo in
                takesPhoto = false
                if let photo { Task { await sendPhoto(photo) } }
            }
            .ignoresSafeArea()
        }
        .fileImporter(isPresented: $picksFile, allowedContentTypes: Self.fileTypes) { result in
            if case .success(let url) = result { Task { await sendFile(url) } }
        }
        .alert("Editing message", isPresented: Binding(get: { editing != nil }, set: { if !$0 { editing = nil } })) {
            TextField("Message", text: $editText)
            Button("Save") { Task { await saveEdit() } }
            Button("Cancel", role: .cancel) { editing = nil }
        }
        .quickLookPreview($preview)
    }

    /// The other side, whom the "…" is about; nobody once they have left.
    private var other: Member? {
        guard let other = thread?.other, let username = other.username else { return nil }
        return Member(username: username, name: other.name)
    }

    // MARK: - Timeline

    struct Item: Identifiable {
        enum Kind { case message(ThreadMessage), event(ThreadState.Event) }
        let id: String
        let date: Date
        let kind: Kind
        /// Who of the team wrote it, above the first of their messages in a row.
        var author: String? = nil
    }

    /// Messages and booking milestones in time order.
    private var items: [Item] {
        let m = messages.map { Item(id: "m\($0.id)", date: BookingText.parse($0.createdAt) ?? .distantPast, kind: .message($0)) }
        // What happened before the oldest message shown comes with the messages around it.
        let from: Date = hasOlder ? (m.first?.date ?? .distantPast) : .distantPast
        let e = events.enumerated().map { Item(id: "e\($0.offset)", date: BookingText.parse($0.element.at) ?? .distantPast, kind: .event($0.element)) }
        return named((m + e.filter { $0.date >= from }).sorted { $0.date < $1.date })
    }

    private func named(_ items: [Item]) -> [Item] {
        var items = items
        var last: String?
        for i in items.indices {
            var author: String?
            if case .message(let message) = items[i].kind { author = message.author }
            if author != last { items[i].author = author }
            last = author
        }
        return items
    }

    private var lastMineSeen: Int? {
        guard let thread else { return nil }
        return messages.last(where: { $0.mine && $0.id <= thread.otherReadUpTo })?.id
    }

    @ViewBuilder
    private func bubble(_ m: ThreadMessage, by author: String?) -> some View {
        VStack(alignment: m.mine ? .trailing : .leading, spacing: 4) {
            if let author { Text(author).controlLabel(size: 10).foregroundStyle(theme.fgMuted) }
            HStack {
                if m.mine { Spacer(minLength: 48) }
                VStack(alignment: .leading, spacing: 8) {
                    if let photo = m.photoUrl {
                        AttachmentPhoto(path: photo)
                            .frame(maxWidth: 240, maxHeight: 280)
                            .clipShape(TokenShape(theme.radius.md))
                    }
                    if let file = m.file {
                        Button {
                            Task { await open(file) }
                        } label: {
                            Label(file.name, systemImage: "doc")
                                .font(.subheadline)
                                .lineLimit(2)
                        }
                        .buttonStyle(.plain)
                    }
                    if let place = m.location {
                        Button {
                            if let url = URL(string: "https://maps.apple.com/?ll=\(place.lat),\(place.lng)&q=Shared%20location") { openURL(url) }
                        } label: {
                            Label("Shared location · Open in maps", systemImage: "mappin.and.ellipse")
                                .font(.subheadline)
                        }
                        .buttonStyle(.plain)
                    }
                    if let body = m.body, !body.isEmpty {
                        Text(body).font(.body).textSelection(.enabled)
                    }
                }
                .padding(.horizontal, 14)
                .padding(.vertical, 10)
                .foregroundStyle(m.mine ? theme.actionFg : theme.fg)
                .background(m.mine ? theme.action : theme.surfaceRaised, in: TokenShape(theme.radius.lg))
                .contextMenu {
                    if m.mine && m.changeable {
                        if m.body != nil {
                            Button { editText = m.body ?? ""; editing = m } label: { Label("Edit", systemImage: "pencil") }
                        }
                        Button(role: .destructive) { Task { await unsend(m) } } label: { DestructiveLabel("Unsend", systemImage: "arrow.uturn.backward") }
                    }
                    if let body = m.body {
                        Button { UIPasteboard.general.string = body } label: { Label("Copy", systemImage: "doc.on.doc") }
                    }
                }
                if !m.mine { Spacer(minLength: 48) }
            }
            HStack(spacing: 4) {
                Text(InboxText.time(m.createdAt))
                if m.edited { Text("· Edited") }
                if m.id == lastMineSeen { Text("· Seen") }
            }
            .font(.caption2)
            .foregroundStyle(theme.fgSubtle)
        }
        .frame(maxWidth: .infinity, alignment: m.mine ? .trailing : .leading)
    }

    /// The first notice ("Request sent") shows the invitation it is about
    /// (user decision 2026-12-23); it opens the booking like the others.
    private func invitationCard(_ e: ThreadState.Event, _ i: ThreadState.Invitation) -> some View {
        NavigationLink(value: AppRoute.booking(code)) {
            VStack(alignment: .leading, spacing: 0) {
                Group {
                    if let url = i.imageUrl.url { RemotePhoto(url: url, seed: thread?.collaborationId ?? 0) } else { PhotoPlaceholder(seed: thread?.collaborationId ?? 0) }
                }
                .aspectRatio(16 / 9, contentMode: .fit)
                .clipped()
                VStack(alignment: .leading, spacing: 4) {
                    Text(i.byBrand && e.type != "confirmed" ? "Invitation sent" : BookingText.event(e.type))
                        .controlLabel(size: 11)
                        .foregroundStyle(theme.accent)
                    Text(i.title)
                        .displayFont(18, relativeTo: .headline)
                        .foregroundStyle(theme.fg)
                        .multilineTextAlignment(.leading)
                        .lineLimit(2)
                    Text(i.startsAt.map { BookingText.slot($0, anyTime: i.anyTime) } ?? BookingText.moment(e.at))
                        .font(.footnote)
                        .foregroundStyle(theme.fgMuted)
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                .padding(14)
            }
            .background(theme.surface)
            .clipShape(TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
            .frame(maxWidth: 280)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityElement(children: .combine)
        .accessibilityIdentifier("invitation-notice")
        .frame(maxWidth: .infinity)
        .padding(.vertical, 6)
    }

    private func eventCard(_ e: ThreadState.Event) -> some View {
        NavigationLink(value: AppRoute.booking(code)) {
            VStack(spacing: 2) {
                Text(BookingText.event(e.type))
                    .controlLabel(size: 11)
                    .foregroundStyle(theme.fg)
                Text(e.startsAt.map { BookingText.slot($0, anyTime: e.anyTime) } ?? BookingText.moment(e.at))
                    .font(.caption)
                    .foregroundStyle(theme.fgMuted)
            }
            .padding(.horizontal, 16)
            .padding(.vertical, 8)
            .overlay { TokenShape(theme.radius.md).strokeBorder(theme.border, lineWidth: 1) }
        }
        .buttonStyle(.plain)
        .frame(maxWidth: .infinity)
        .padding(.vertical, 6)
    }

    // MARK: - Composer

    @ViewBuilder
    private var composer: some View {
        let empty = draft.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty
        if let thread {
            VStack(spacing: 8) {
                if let sendError {
                    FormMessage(sendError)
                }
                if thread.canSend {
                    // One pill, as in Instagram: attach on the left, Send on the
                    // right. Return adds a line; only Send sends.
                    HStack(alignment: .bottom, spacing: 4) {
                        Menu {
                            if CameraPicker.isThere {
                                Button { takesPhoto = true } label: { Label("Take a photo", systemImage: "camera") }
                            }
                            Button { picksPhoto = true } label: { Label("Photo", systemImage: "photo") }
                            Button { picksFile = true } label: { Label("File", systemImage: "doc") }
                            Button { Task { await sendPlace() } } label: { Label("Location", systemImage: "location") }
                        } label: {
                            Image(systemName: "plus")
                                .font(.system(size: 18, weight: .semibold))
                                .foregroundStyle(theme.actionFg)
                                .frame(width: 36, height: 36)
                                .background(theme.action, in: Circle())
                                .frame(width: 44, height: 44)
                        }
                        .accessibilityLabel("Attach")
                        .disabled(sending)

                        TextField("Write a message", text: $draft, axis: .vertical)
                            .lineLimit(1...6)
                            .padding(.vertical, 12)
                            .frame(minHeight: 44)

                        Button {
                            Task { await sendText() }
                        } label: {
                            Image(systemName: sending ? "ellipsis" : "arrow.up")
                                .font(.system(size: 16, weight: .bold))
                                .foregroundStyle(theme.actionFg)
                                .frame(width: 36, height: 36)
                                .background(theme.action, in: Circle())
                                .opacity(empty && !sending ? 0.4 : 1)
                                .frame(width: 44, height: 44)
                        }
                        .accessibilityLabel("Send")
                        .disabled(sending || empty)
                    }
                    .padding(4)
                    .foregroundStyle(theme.fg)
                    .tint(theme.accent)
                    .glassSurface(RoundedRectangle(cornerRadius: 26, style: .continuous))
                } else {
                    // A quiet centred line, well clear of the tab bar (user decision 2026-12-18).
                    Text(InboxText.lock(thread.lockReason))
                        .font(.footnote)
                        .foregroundStyle(theme.fgMuted)
                        .multilineTextAlignment(.center)
                        .frame(maxWidth: .infinity)
                        .padding(.horizontal, 16)
                        .padding(.bottom, 20)
                }
            }
            .padding(.horizontal, 12)
            .padding(.vertical, 8)
        }
    }

    // MARK: - Live updates

    /// Load, then hold the server's long poll open for as long as the screen is shown.
    private func live() async {
        var ok = await refresh()
        guard session.api != nil, session.me != nil else { return }
        var failed = 0
        while !Task.isCancelled {
            failed = ok ? 0 : failed + 1
            // Three seconds while two people are writing, then slower; errors wait longer and longer.
            let pause = ok ? (quiet < 40 ? 3 : quiet < 120 ? 6 : 15) : min(60, 4 << min(failed - 1, 4))
            try? await Task.sleep(for: .seconds(pause))
            if Task.isCancelled { return }
            ok = await refresh()
        }
    }

    @discardableResult
    private func refresh() async -> Bool {
        do {
            if let state = try await InboxAPI.thread(code, after: lastId, since: marker, version: version, session: session) {
                version = state.version
                quiet = 0
                merge(state)
            } else {
                quiet += 1
            }
            failure = nil
            return true
        } catch is CancellationError {
            return false
        } catch {
            session.handle(error)
            if thread == nil { failure = (error as? APIError)?.message ?? "Could not load this conversation." }
            return false
        }
    }

    /// The page before `first`; what was at the top stays in view.
    private func loadOlder(before first: Int, _ reader: ScrollViewProxy) async {
        // Only once the list has settled at its end, or it would load page after page.
        try? await Task.sleep(for: .milliseconds(400))
        guard !Task.isCancelled, !loadingOlder else { return }
        loadingOlder = true
        defer { loadingOlder = false }
        do {
            let page = try await InboxAPI.older(code, before: first, session: session)
            let known = Set(messages.map(\.id))
            messages = page.messages.filter { !known.contains($0.id) } + messages
            hasOlder = page.hasOlder
            reader.scrollTo("m\(first)", anchor: .top)
        } catch {
            session.handle(error)
        }
    }

    private func merge(_ state: ThreadState) {
        if lastId == 0 { hasOlder = state.hasOlder == true }
        thread = state
        events = state.events
        marker = state.marker
        var byId = Dictionary(uniqueKeysWithValues: messages.map { ($0.id, $0) })
        for m in state.messages { byId[m.id] = m }
        for id in state.removedIds { byId[id] = nil }
        messages = byId.values.sorted { $0.id < $1.id }
        lastId = max(lastId, state.messages.map(\.id).max() ?? 0)
    }

    private func add(_ m: ThreadMessage) {
        messages.removeAll { $0.id == m.id }
        messages.append(m)
        messages.sort { $0.id < $1.id }
    }

    // MARK: - Sending

    private func run(_ work: () async throws -> ThreadMessage?) async {
        sending = true
        sendError = nil
        defer { sending = false }
        do {
            if let m = try await work() { add(m) }
            await refresh()
        } catch {
            session.handle(error)
            sendError = error.localizedDescription
        }
    }

    private func sendText() async {
        let text = draft.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !text.isEmpty else { return }
        await run {
            let m = try await InboxAPI.send(text: text, to: code, session: session)
            draft = ""
            return m
        }
    }

    private func sendPhoto(_ item: PhotosPickerItem) async {
        await run {
            guard let data = try await item.loadTransferable(type: Data.self), let photo = UIImage(data: data) else {
                throw APIError(status: 0, code: "photo", message: PickedPhoto.unusable)
            }
            return try await upload(photo)
        }
    }

    /// One just taken with the camera (user decision 2026-12-25).
    private func sendPhoto(_ photo: UIImage) async {
        await run { try await upload(photo) }
    }

    private func upload(_ photo: UIImage) async throws -> ThreadMessage {
        guard let jpeg = photo.sized() else { throw APIError(status: 0, code: "photo", message: PickedPhoto.unusable) }
        return try await InboxAPI.send(file: .init(field: "photo", name: "photo.jpg", mime: "image/jpeg", data: jpeg), to: code, session: session)
    }

    private func sendFile(_ url: URL) async {
        await run {
            let scoped = url.startAccessingSecurityScopedResource()
            defer { if scoped { url.stopAccessingSecurityScopedResource() } }
            let data = try Data(contentsOf: url)
            guard data.count <= 10 * 1024 * 1024 else {
                throw APIError(status: 0, code: "too_big", message: "Files can be up to 10 MB.")
            }
            let mime = UTType(filenameExtension: url.pathExtension)?.preferredMIMEType ?? "application/octet-stream"
            return try await InboxAPI.send(file: .init(field: "file", name: url.lastPathComponent, mime: mime, data: data), to: code, session: session)
        }
    }

    private func sendPlace() async {
        await run {
            guard session.api != nil else { return try await InboxAPI.send(place: .init(lat: 0, lng: 0), to: code, session: session) }
            do {
                let here = try await locator.current()
                return try await InboxAPI.send(place: .init(lat: here.coordinate.latitude, lng: here.coordinate.longitude), to: code, session: session)
            } catch is LocationFetcher.Failure {
                throw APIError(status: 0, code: "location", message: "Could not get your location.")
            }
        }
    }

    private func saveEdit() async {
        guard let m = editing else { return }
        let text = editText.trimmingCharacters(in: .whitespacesAndNewlines)
        editing = nil
        guard !text.isEmpty, text != m.body else { return }
        await run { try await InboxAPI.edit(m.id, text: text, session: session) }
    }

    private func unsend(_ m: ThreadMessage) async {
        await run {
            try await InboxAPI.unsend(m.id, session: session)
            messages.removeAll { $0.id == m.id }
            return nil
        }
    }

    /// Download a file, then show it with Quick Look (share from there).
    private func open(_ file: ThreadMessage.File) async {
        do {
            let data = try await InboxAPI.attachment(file.url, session: session)
            let folder = FileManager.default.temporaryDirectory.appending(path: "attachments", directoryHint: .isDirectory)
            try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
            let target = folder.appending(path: file.name.replacingOccurrences(of: "/", with: "-"))
            try data.write(to: target, options: .atomic)
            preview = target
        } catch {
            session.handle(error)
            sendError = error.localizedDescription
        }
    }

    static let fileTypes: [UTType] = [UTType.pdf, UTType.plainText, UTType.commaSeparatedText, UTType.zip] + [
        UTType("com.microsoft.word.doc"), UTType("org.openxmlformats.wordprocessingml.document"),
        UTType("com.microsoft.excel.xls"), UTType("org.openxmlformats.spreadsheetml.sheet"),
        UTType("com.microsoft.powerpoint.ppt"), UTType("org.openxmlformats.presentationml.presentation"),
    ].compactMap { $0 }
}

/// A chat photo: private, so fetched with the token rather than AsyncImage.
struct AttachmentPhoto: View {
    @Environment(Session.self) private var session
    let path: String
    @State private var image: UIImage?

    var body: some View {
        Group {
            if let image {
                Image(uiImage: image).resizable().scaledToFit()
            } else {
                PhotoPlaceholder(seed: path.count).frame(width: 200, height: 150)
            }
        }
        .task(id: path) {
            if let data = try? await InboxAPI.attachment(path, session: session) {
                image = UIImage(data: data)
            }
        }
        .accessibilityLabel("Photo")
    }
}
