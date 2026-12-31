import DesignSystem
import PhotosUI
import QuickLook
import SwiftUI
import UniformTypeIdentifiers

/// Me → Member support (brands: Support), a place of its own again (user decision
/// 2026-12-30): the conversations with our team, and below them a new request,
/// which begins with what it is about.
struct SupportScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Environment(\.openRoute) private var openRoute
    @State private var list: SupportTicketList?
    @State private var topic: String?
    @State private var message = ""
    @State private var picksPhoto = false
    @State private var picksFile = false
    @State private var photoItem: PhotosPickerItem?
    @State private var held: HeldAttachment?
    @State private var sending = false
    @State private var failure: String?

    private var trimmed: String { message.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 28) {
                if let earlier = list?.data, !earlier.isEmpty { part { yours(earlier) } }
                part { form }
            }
            .padding(.horizontal, 20)
            .padding(.top, 12)
            .padding(.bottom, 32)
        }
        .scrollDismissesKeyboard(.interactively)
        .topGlass()
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .navigationTitle(SupportText.team(session.shown))
        .navigationBarTitleDisplayMode(.inline)
        .onAppear { Task { await load() } }
        .photosPicker(isPresented: $picksPhoto, selection: $photoItem, matching: .images)
        .onChange(of: photoItem) {
            guard let item = photoItem else { return }
            photoItem = nil
            Task { await hold { try await .picked(item) } }
        }
        .fileImporter(isPresented: $picksFile, allowedContentTypes: ThreadScreen.fileTypes) { result in
            if case .success(let url) = result { Task { await hold { try .read(url) } } }
        }
    }

    private func yours(_ earlier: [SupportTicketRow]) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(tr("Your requests"))
            RaisedRows(items: earlier, inset: 16) { ticket in
                NavigationLink(value: AppRoute.supportTicket(ticket.code)) { row(ticket) }.buttonStyle(.plain)
            }
        }
    }

    private func row(_ ticket: SupportTicketRow) -> some View {
        HStack(spacing: 12) {
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .firstTextBaseline, spacing: 10) {
                    Text(ticket.topic ?? ticket.subject).font(.headline).foregroundStyle(theme.fg).lineLimit(1)
                    Spacer(minLength: 0)
                    if ticket.open {
                        Text(InboxText.when(ticket.lastAt)).font(.footnote).foregroundStyle(theme.fgMuted)
                    } else {
                        StatusPill(tr("Closed"), tone: .neutral)
                    }
                }
                Text(ticket.lastMessage ?? ticket.subject).font(.subheadline).foregroundStyle(theme.fgMuted).lineLimit(1)
            }
            if ticket.unread > 0 {
                RedCount(ticket.unread, label: tr("\(ticket.unread) new"))
            } else {
                Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle).accessibilityHidden(true)
            }
        }
        .padding(16)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }

    private var form: some View {
        VStack(alignment: .leading, spacing: 18) {
            VStack(alignment: .leading, spacing: 6) {
                if list?.data.isEmpty == false { SectionTitle(tr("New request")) }
                Text(session.me?.email.isEmpty == false ? tr("We answer here, and let you know at \(session.me?.email ?? "").") : tr("We answer here."))
                    .foregroundStyle(theme.fgMuted)
            }
            if let topics = list?.topics, !topics.isEmpty { choice(topics) }
            FilledField(tr("What happened?"), multiline: true) {
                TextField("", text: $message, axis: .vertical)
                    .lineLimit(6...14)
                    .padding(.vertical, 14)
            }
            if let held {
                HeldRow(held: held) { self.held = nil }
                    .padding(6)
                    .background(theme.surface, in: TokenShape(theme.radius.lg))
            } else {
                Menu {
                    Button { picksPhoto = true } label: { Label(tr("Photo"), systemImage: "photo") }
                    Button { picksFile = true } label: { Label(tr("File"), systemImage: "doc") }
                } label: {
                    Text(tr("Add a screenshot or file"))
                }
                .buttonStyle(.secondary)
            }
            if let failure { FormMessage(failure) }
            Button { Task { await send() } } label: {
                Text(sending ? tr("Sending…") : tr("Send")).frame(maxWidth: .infinity)
            }
            .buttonStyle(.primary)
            .disabled(sending || topic == nil || trimmed.count < 10)
        }
    }

    private func choice(_ topics: [SupportTicketList.Topic]) -> some View {
        VStack(alignment: .leading, spacing: 10) {
            Text(tr("What is it about?")).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
            FlowLayout(spacing: 8) {
                ForEach(topics) { one in
                    let on: Bool = topic == one.key
                    Button { topic = one.key } label: {
                        Text(one.label)
                            .font(.subheadline)
                            .padding(.horizontal, 16)
                            .frame(minHeight: 44)
                            .choiceGlass(Capsule(), on: on)
                            .contentShape(Capsule())
                    }
                    .buttonStyle(.plain)
                    .accessibilityAddTraits(on ? .isSelected : [])
                }
            }
        }
        .sensoryFeedback(.selection, trigger: topic)
    }

    private func load() async {
        do {
            list = try await SupportAPI.list(session)
            await InboxBadge.shown?.refresh(session)
        } catch is CancellationError {
        } catch {
            session.handle(error)
            if list == nil { failure = error.localizedDescription }
        }
    }

    private func hold(_ pick: () async throws -> HeldAttachment) async {
        failure = nil
        do { held = try await pick() } catch { failure = error.localizedDescription }
    }

    private func send() async {
        guard let topic else { return }
        sending = true
        defer { sending = false }
        do {
            let thread = try await SupportAPI.open(topic: topic, text: trimmed, file: held?.part, session: session)
            failure = nil
            message = ""
            held = nil
            self.topic = nil
            openRoute(.supportTicket(thread.code))
        } catch {
            session.handle(error)
            failure = error.localizedDescription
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
    @State private var held: HeldAttachment?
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
                        LoadingBubbles()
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
        .topGlass()
        .background(theme.bg)
        .safeAreaInset(edge: .bottom) { composer }
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            ToolbarItem(placement: .principal) {
                HStack(spacing: 10) {
                    SupportAvatar(size: 32)
                    VStack(alignment: .leading, spacing: 0) {
                        Text(SupportText.name).font(.subheadline.weight(.semibold)).foregroundStyle(theme.fg).lineLimit(1)
                        Text(thread?.subject ?? "").font(.caption).foregroundStyle(theme.fgMuted).lineLimit(1)
                    }
                }
            }
            if thread?.open == true {
                ToolbarItem(placement: .topBarTrailing) {
                    Button(tr("Close")) { confirmsClose = true }
                }
            }
        }
        .confirmationDialog(tr("Close this request?"), isPresented: $confirmsClose, titleVisibility: .visible) {
            Button(tr("Close request"), role: .destructive) { Task { await close() } }
            Button(tr("Keep it open"), role: .cancel) {}
        } message: {
            Text(tr("You can still read it, but nobody can write in it again, and it cannot be reopened."))
        }
        .task { await live() }
        .photosPicker(isPresented: $picksPhoto, selection: $photoItem, matching: .images)
        .onChange(of: photoItem) {
            guard let item = photoItem else { return }
            photoItem = nil
            Task { await hold { try await .picked(item) } }
        }
        .fileImporter(isPresented: $picksFile, allowedContentTypes: ThreadScreen.fileTypes) { result in
            if case .success(let url) = result { Task { await hold { try .read(url) } } }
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
                Text(SupportText.name).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
            }
            if let photo = m.photoUrl { AttachmentPhoto(path: photo) }
            if m.hasWords {
            HStack {
                if m.mine { Spacer(minLength: 48) }
                VStack(alignment: .leading, spacing: 8) {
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
                        Button { UIPasteboard.general.string = body } label: { Label(tr("Copy"), systemImage: "doc.on.doc") }
                    }
                }
                if !m.mine { Spacer(minLength: 48) }
            }
            }
            HStack(spacing: 4) {
                Text(InboxText.time(m.createdAt))
                if m.id == lastMineSeen { Text(tr("· Seen")) }
            }
            .font(.caption2)
            .foregroundStyle(theme.fgSubtle)
        }
        .frame(maxWidth: .infinity, alignment: m.mine ? .trailing : .leading)
    }

    @ViewBuilder
    private var composer: some View {
        let empty = held == nil && draft.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty
        if let thread {
            VStack(spacing: 8) {
                if let sendError { FormMessage(sendError) }
                if thread.open {
                    VStack(spacing: 0) {
                    if let held { HeldRow(held: held) { self.held = nil } }
                    HStack(alignment: .bottom, spacing: 4) {
                        Menu {
                            Button { picksPhoto = true } label: { Label(tr("Photo"), systemImage: "photo") }
                            Button { picksFile = true } label: { Label(tr("File"), systemImage: "doc") }
                        } label: {
                            Image(systemName: "plus")
                                .font(.system(size: 18, weight: .semibold))
                                .foregroundStyle(theme.actionFg)
                                .frame(width: 36, height: 36)
                                .background(theme.action, in: Circle())
                                .frame(width: 44, height: 44)
                        }
                        .accessibilityLabel(tr("Attach"))
                        .disabled(sending)

                        TextField(tr("Write a message"), text: $draft, axis: .vertical)
                            .lineLimit(1...6)
                            .sendsOnReturn { guard !sending, !empty else { return }; Task { await send() } }
                            .padding(.vertical, 12)
                            .frame(minHeight: 44)

                        Button { Task { await send() } } label: {
                            Image(systemName: sending ? "ellipsis" : "arrow.up")
                                .font(.system(size: 16, weight: .bold))
                                .foregroundStyle(theme.actionFg)
                                .frame(width: 36, height: 36)
                                .background(theme.action, in: Circle())
                                .opacity(empty && !sending ? 0.4 : 1)
                                .frame(width: 44, height: 44)
                        }
                        .accessibilityLabel(tr("Send"))
                        .disabled(sending || empty)
                    }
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
            if thread == nil { failure = (error as? APIError)?.message ?? tr("Could not load this request.") }
        }
    }

    private func merge(_ state: SupportThread) {
        let last: Int = messages.last?.id ?? 0
        if thread != nil, session.me?.notificationSoundEnabled == true, state.messages.contains(where: { !$0.mine && $0.id > last }) { Chime.conversation.play() }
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
            sendError = error.localizedDescription
            if (error as? APIError)?.code == "ticket_closed" { await refresh() }
        }
    }

    private func send() async {
        let text = draft.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !text.isEmpty || held != nil else { return }
        await run {
            let m = try await SupportAPI.reply(code, text: text, file: held?.part, session: session)
            draft = ""
            held = nil
            return m
        }
    }

    /// Into the field; it goes out with Send (user decision 2026-12-30).
    private func hold(_ pick: () async throws -> HeldAttachment) async {
        sendError = nil
        do { held = try await pick() } catch { sendError = error.localizedDescription }
    }

    private func close() async {
        do {
            merge(try await SupportAPI.close(code, session: session))
        } catch {
            session.handle(error)
            sendError = error.localizedDescription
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
            sendError = error.localizedDescription
        }
    }
}

/// The team's photo in Member support: the app's icon in its standard colours,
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
