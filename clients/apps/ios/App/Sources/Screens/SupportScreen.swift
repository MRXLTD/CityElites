import DesignSystem
import PhotosUI
import QuickLook
import SwiftUI
import UniformTypeIdentifiers

/// Me → Support (user decision 2026-12-18): the member's requests, each a
/// conversation with the team. "New request" sits at the top once there is a
/// history, in the middle of the screen when there is none.
struct SupportScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var tickets: [SupportTicketRow]?
    @State private var failure: String?

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 20) {
                if let failure {
                    FormMessage(failure)
                } else if let tickets {
                    if tickets.isEmpty {
                        empty
                    } else {
                        newButton
                        VStack(spacing: 0) {
                            ForEach(tickets) { row in
                                NavigationLink(value: AppRoute.supportTicket(row.code)) { ticketRow(row) }
                                    .buttonStyle(.plain)
                                if row.id != tickets.last?.id { Divider().overlay(theme.border).padding(.leading, 70) }
                            }
                        }
                    }
                } else {
                    ProgressView().frame(maxWidth: .infinity).padding(.top, 60)
                }
            }
            .padding(20)
        }
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .navigationTitle("Member Support")
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
        .refreshable { await load() }
    }

    private var newButton: some View {
        NavigationLink(value: AppRoute.supportNew) {
            Text("New request").frame(maxWidth: .infinity)
        }
        .buttonStyle(.primary)
    }

    private var empty: some View {
        VStack(spacing: 14) {
            Image(systemName: "bubble.left.and.bubble.right")
                .font(.system(size: 26, weight: .medium))
                .foregroundStyle(theme.accent)
                .frame(width: 60, height: 60)
                .background(theme.accent.opacity(0.15), in: Circle())
            Text("How can we help?").displayFont(22)
            Text("Ask us anything about your membership, a booking or the app. Each request is a conversation with our team.")
                .font(.subheadline)
                .foregroundStyle(theme.fgMuted)
                .multilineTextAlignment(.center)
            newButton.padding(.top, 8)
        }
        .frame(maxWidth: .infinity)
        .containerRelativeFrame(.vertical, alignment: .center) { length, _ in length * 0.75 }
    }

    /// Laid out like an Inbox row (user decision 2026-12-19): the app's icon
    /// as the team's photo, then the subject and the last message.
    private func ticketRow(_ row: SupportTicketRow) -> some View {
        HStack(spacing: 14) {
            SupportAvatar(size: 56)
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .firstTextBaseline) {
                    Text("Member Support")
                        .font(.headline)
                        .foregroundStyle(theme.fg)
                        .lineLimit(1)
                    Spacer(minLength: 8)
                    Text(InboxText.when(row.lastAt))
                        .font(.footnote)
                        .foregroundStyle(row.unread > 0 ? theme.accent : theme.fgSubtle)
                }
                Text(row.subject)
                    .font(.subheadline)
                    .foregroundStyle(theme.fg)
                    .lineLimit(1)
                HStack(alignment: .top) {
                    Text(row.lastMessage.map { (row.lastFromSupport ? "" : "You: ") + $0 } ?? "No messages yet")
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                        .lineLimit(2)
                    Spacer(minLength: 8)
                    if row.unread > 0 {
                        Text("\(row.unread)")
                            .font(.caption.weight(.semibold))
                            .foregroundStyle(theme.actionFg)
                            .frame(minWidth: 22, minHeight: 22)
                            .background(theme.action, in: Capsule())
                            .accessibilityLabel("\(row.unread) unread")
                    } else if !row.open {
                        Pill("Closed")
                    }
                }
            }
        }
        .padding(.vertical, 12)
        .contentShape(Rectangle())
    }

    private func load() async {
        do {
            tickets = try await SupportAPI.list(session: session)
            failure = nil
        } catch {
            session.handle(error)
            if tickets == nil { failure = (error as? APIError)?.message ?? "Could not load your requests." }
        }
    }
}

/// A new Support request: what happened, optionally a photo or file. Once sent,
/// the screen becomes the request's conversation.
struct SupportNewScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var message = ""
    @State private var photoItem: PhotosPickerItem?
    @State private var attachment: APIClient.FilePart?
    @State private var sending = false
    @State private var failure: String?
    @State private var opened: String?

    private var trimmed: String { message.trimmingCharacters(in: .whitespacesAndNewlines) }
    private var email: String? { session.me?.email }

    var body: some View {
        if let opened {
            SupportThreadScreen(code: opened)
        } else {
            form
        }
    }

    private var form: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 20) {
                Text("Tell us what happened and what you were trying to do. " + (email.map { "We answer here, and let you know at \($0)." } ?? "We answer here."))
                    .foregroundStyle(theme.fgMuted)
                FilledField("How can we help?", multiline: true) {
                    TextField("", text: $message, axis: .vertical)
                        .lineLimit(6...14)
                        .padding(.vertical, 14)
                }
                if let attachment {
                    HStack {
                        Label(attachment.name, systemImage: "photo").font(.subheadline).lineLimit(1)
                        Spacer()
                        Button { self.attachment = nil } label: { Image(systemName: "xmark") }
                            .accessibilityLabel("Remove attachment")
                    }
                    .padding(12)
                    .background(theme.surface, in: TokenShape(theme.radius.md))
                } else {
                    PhotosPicker(selection: $photoItem, matching: .images) {
                        Label("Add a screenshot", systemImage: "photo")
                    }
                    .buttonStyle(.secondary)
                }
                if let failure { FormMessage(failure) }
                Button { Task { await send() } } label: {
                    Text(sending ? "Sending…" : "Send").frame(maxWidth: .infinity)
                }
                .buttonStyle(.primary)
                .disabled(sending || trimmed.count < 10)
            }
            .padding(20)
        }
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .navigationTitle("New request")
        .navigationBarTitleDisplayMode(.inline)
        .onChange(of: photoItem) {
            guard let item = photoItem else { return }
            photoItem = nil
            Task {
                if let data = try? await item.loadTransferable(type: Data.self), let jpeg = UIImage(data: data)?.jpegData(compressionQuality: 0.85) {
                    attachment = .init(field: "photo", name: "screenshot.jpg", mime: "image/jpeg", data: jpeg)
                }
            }
        }
    }

    private func send() async {
        sending = true
        defer { sending = false }
        do {
            let thread = try await SupportAPI.open(text: trimmed, file: attachment, session: session)
            failure = nil
            opened = thread.code
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}

/// One Support request as a conversation with the team (the booking chat's
/// look). Either side may close it; a closed request stays readable but takes
/// no more messages and cannot be reopened (user decision 2026-12-18).
struct SupportThreadScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let code: String

    @State private var thread: SupportThread?
    @State private var messages: [SupportMessage] = []
    @State private var failure: String?
    @State private var draft = ""
    @State private var sending = false
    @State private var sendError: String?
    @State private var picksPhoto = false
    @State private var photoItem: PhotosPickerItem?
    @State private var picksFile = false
    @State private var confirmsClose = false
    @State private var preview: URL?

    var body: some View {
        ScrollViewReader { reader in
            PageScrollView {
                LazyVStack(spacing: 10) {
                    if let failure {
                        FormMessage(failure).padding(.vertical, 20)
                    } else if thread == nil {
                        ProgressView().padding(.top, 60)
                    }
                    ForEach(Array(messages.enumerated()), id: \.element.id) { index, m in
                        bubble(m, label: m.staff && (index == 0 || !messages[index - 1].staff))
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
        .background(theme.bg)
        .safeAreaInset(edge: .bottom) { composer }
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            ToolbarItem(placement: .principal) {
                VStack(spacing: 0) {
                    Text(SupportText.team).font(.subheadline.weight(.semibold)).foregroundStyle(theme.fg).lineLimit(1)
                    Text(thread?.subject ?? "").font(.caption).foregroundStyle(theme.fgMuted).lineLimit(1)
                }
            }
            if thread?.open == true {
                ToolbarItem(placement: .topBarTrailing) {
                    Button("Close") { confirmsClose = true }
                }
            }
        }
        .confirmationDialog("Close this request?", isPresented: $confirmsClose, titleVisibility: .visible) {
            Button("Close request", role: .destructive) { Task { await close() } }
            Button("Keep it open", role: .cancel) {}
        } message: {
            Text("You can still read it, but nobody can write in it again, and it cannot be reopened.")
        }
        .task { await live() }
        .photosPicker(isPresented: $picksPhoto, selection: $photoItem, matching: .images)
        .onChange(of: photoItem) {
            guard let item = photoItem else { return }
            photoItem = nil
            Task { await sendPhoto(item) }
        }
        .fileImporter(isPresented: $picksFile, allowedContentTypes: ThreadScreen.fileTypes) { result in
            if case .success(let url) = result { Task { await sendFile(url) } }
        }
        .quickLookPreview($preview)
    }

    private var lastMineSeen: Int? {
        guard let thread else { return nil }
        return messages.last(where: { $0.mine && $0.id <= thread.staffReadUpTo })?.id
    }

    @ViewBuilder
    private func bubble(_ m: SupportMessage, label: Bool) -> some View {
        VStack(alignment: m.mine ? .trailing : .leading, spacing: 4) {
            if label {
                Text(SupportText.team).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
            }
            HStack {
                if m.mine { Spacer(minLength: 48) }
                VStack(alignment: .leading, spacing: 8) {
                    if let photo = m.photoUrl {
                        AttachmentPhoto(path: photo)
                            .frame(maxWidth: 240, maxHeight: 280)
                            .clipShape(TokenShape(theme.radius.md))
                    }
                    if let file = m.file {
                        Button { Task { await open(file) } } label: {
                            Label(file.name, systemImage: "doc").font(.subheadline).lineLimit(2)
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
                    if let body = m.body {
                        Button { UIPasteboard.general.string = body } label: { Label("Copy", systemImage: "doc.on.doc") }
                    }
                }
                if !m.mine { Spacer(minLength: 48) }
            }
            HStack(spacing: 4) {
                Text(InboxText.time(m.createdAt))
                if m.id == lastMineSeen { Text("· Seen") }
            }
            .font(.caption2)
            .foregroundStyle(theme.fgSubtle)
        }
        .frame(maxWidth: .infinity, alignment: m.mine ? .trailing : .leading)
    }

    @ViewBuilder
    private var composer: some View {
        let empty = draft.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty
        if let thread {
            VStack(spacing: 8) {
                if let sendError { FormMessage(sendError) }
                if thread.open {
                    HStack(alignment: .bottom, spacing: 4) {
                        Menu {
                            Button { picksPhoto = true } label: { Label("Photo", systemImage: "photo") }
                            Button { picksFile = true } label: { Label("File", systemImage: "doc") }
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

                        Button { Task { await sendText() } } label: {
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
                    Text(SupportText.closed(by: thread.closedBy, at: thread.closedAt))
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

    /// Load, then check for new messages every 5 seconds while the request is open.
    private func live() async {
        await refresh()
        guard session.api != nil, session.me != nil else { return }
        while !Task.isCancelled, thread?.open != false {
            try? await Task.sleep(for: .seconds(5))
            if Task.isCancelled { return }
            await refresh()
        }
    }

    private func refresh() async {
        do {
            let state = try await SupportAPI.thread(code, after: messages.last?.id ?? 0, session: session)
            merge(state)
            failure = nil
        } catch is CancellationError {
        } catch {
            session.handle(error)
            if thread == nil { failure = (error as? APIError)?.message ?? "Could not load this request." }
        }
    }

    private func merge(_ state: SupportThread) {
        thread = state
        var byId = Dictionary(uniqueKeysWithValues: messages.map { ($0.id, $0) })
        for m in state.messages { byId[m.id] = m }
        messages = byId.values.sorted { $0.id < $1.id }
    }

    private func add(_ m: SupportMessage) {
        messages.removeAll { $0.id == m.id }
        messages.append(m)
        messages.sort { $0.id < $1.id }
    }

    // MARK: - Sending

    private func run(_ work: () async throws -> SupportMessage) async {
        sending = true
        sendError = nil
        defer { sending = false }
        do {
            add(try await work())
        } catch {
            session.handle(error)
            sendError = (error as? APIError)?.message ?? error.localizedDescription
            if (error as? APIError)?.code == "ticket_closed" { await refresh() }
        }
    }

    private func sendText() async {
        let text = draft.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !text.isEmpty else { return }
        await run {
            let m = try await SupportAPI.reply(code, text: text, file: nil, session: session)
            draft = ""
            return m
        }
    }

    private func sendPhoto(_ item: PhotosPickerItem) async {
        await run {
            guard let data = try await item.loadTransferable(type: Data.self),
                  let jpeg = UIImage(data: data)?.jpegData(compressionQuality: 0.85) else {
                throw APIError(status: 0, code: "photo", message: "That photo could not be read.")
            }
            return try await SupportAPI.reply(code, text: "", file: .init(field: "photo", name: "photo.jpg", mime: "image/jpeg", data: jpeg), session: session)
        }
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
            return try await SupportAPI.reply(code, text: "", file: .init(field: "file", name: url.lastPathComponent, mime: mime, data: data), session: session)
        }
    }

    private func close() async {
        do {
            merge(try await SupportAPI.close(code, session: session))
        } catch {
            session.handle(error)
            sendError = (error as? APIError)?.message ?? error.localizedDescription
        }
    }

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
            sendError = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}

/// The team's photo in Member Support: the app's icon in its standard colours,
/// never the member's accent (user decision 2026-12-19).
struct SupportAvatar: View {
    let size: CGFloat

    var body: some View {
        Image("SupportAvatar")
            .resizable()
            .scaledToFill()
            .frame(width: size, height: size)
            .clipShape(Circle())
            .accessibilityHidden(true)
    }
}
