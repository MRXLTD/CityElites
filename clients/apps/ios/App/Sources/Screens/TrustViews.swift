import DesignSystem
import SwiftUI

/// What the "…" on somebody's page or in a conversation acts on.
struct Member {
    let username: String
    let name: String
    /// Only a brand and a creator can block each other: two of a kind never meet here.
    var canBeBlocked = true
}

/// What "Share profile" sends: the member's public page.
struct SharedPage {
    let url: URL
    let name: String
}

extension View {
    /// Report and Block, behind a "…" at the end of the bar (user decision
    /// 2026-12-25). `blocked`: they no longer see each other, so the page closes.
    func moreActions(on member: Member?, report: String, about subject: ReportSubject, blocked: @escaping @MainActor () -> Void) -> some View {
        modifier(MoreActions<ToolbarItem<(), EmptyView>>(member: member, report: report, subject: subject, share: nil, before: nil, blocked: blocked))
    }

    /// The same, with the page's own buttons in front of it: in one toolbar, or iOS decides which comes first.
    /// `share` stands first in the menu, on one's own page alone.
    func moreActions(on member: Member?, report: String, about subject: ReportSubject, share: SharedPage?, blocked: @escaping @MainActor () -> Void,
                     @ToolbarContentBuilder before: () -> some ToolbarContent) -> some View {
        modifier(MoreActions(member: member, report: report, subject: subject, share: share, before: before(), blocked: blocked))
    }
}

private struct MoreActions<Before: ToolbarContent>: ViewModifier {
    @Environment(\.openRoute) private var openRoute
    @Environment(Session.self) private var session
    let member: Member?
    let report: String
    let subject: ReportSubject
    let share: SharedPage?
    let before: Before?
    let blocked: @MainActor () -> Void

    @State private var reports = false
    @State private var asksBlock = false
    /// Why it did not work, and the booking in the way.
    @State private var refusal: String?
    @State private var booking: String?
    @State private var done = 0

    func body(content: Content) -> some View {
        content
            .toolbar {
                if let before { before }
                if member != nil || share != nil {
                    ToolbarItem(placement: .topBarTrailing) { menu }
                }
            }
            .sheet(isPresented: $reports) {
                if let member { ReportSheet(title: report, name: member.name, subject: subject) }
            }
            .alert(tr("Block \(name)?"), isPresented: $asksBlock) {
                Button(tr("Block"), role: .destructive) { Task { await block() } }
                Button(tr("Cancel"), role: .cancel) {}
            } message: {
                Text(tr("You won’t see each other any more, and neither of you can send the other requests, invitations or messages. \(name) isn’t told. You can undo it in Settings, under Privacy & security."))
            }
            .alert(tr("Block \(name)?"), isPresented: Binding(get: { refusal != nil }, set: { if !$0 { refusal = nil } })) {
                if let booking { Button(tr("Open the booking")) { openRoute(.booking(booking)) } }
                Button(booking == nil ? tr("OK") : tr("Cancel"), role: .cancel) {}
            } message: {
                Text(refusal ?? "")
            }
            .sensoryFeedback(.success, trigger: done)
    }

    private var name: String { member?.name ?? "" }

    private var menu: some View {
        Menu {
            if let share {
                ShareLink(item: share.url, subject: Text(share.name)) { MenuLabel(tr("Share profile"), systemImage: "square.and.arrow.up") }
            }
            if let member {
                Button { reports = true } label: { MenuLabel(report, systemImage: "flag") }
                if member.canBeBlocked {
                    Button(role: .destructive) { asksBlock = true } label: { DestructiveLabel(tr("Block \(member.name)"), systemImage: "nosign") }
                }
            }
        } label: {
            Image(systemName: "ellipsis")
        }
        .accessibilityLabel(tr("More"))
    }

    private func block() async {
        guard let member else { return }
        do {
            try await TrustAPI.block(member.username, session)
            done += 1
            blocked()
        } catch {
            session.handle(error)
            let failure = error as? APIError
            // The question has to be gone before the answer can show.
            try? await Task.sleep(for: .milliseconds(450))
            booking = failure?.code == "open_bookings" ? failure?.context?.code : nil
            refusal = booking == nil ? error.localizedDescription : tr("You have an upcoming booking with \(member.name). Cancel it first.")
        }
    }
}

/// At the end of an invitation: small, out of the way.
struct ReportLink: View {
    @Environment(\.theme) private var theme
    let title: String
    let name: String
    let subject: ReportSubject
    @State private var opens = false

    var body: some View {
        Button(title) { opens = true }
            .font(.footnote)
            .foregroundStyle(theme.fgMuted)
            .buttonStyle(.plain)
            .frame(minHeight: 44)
            .sheet(isPresented: $opens) { ReportSheet(title: title, name: name, subject: subject) }
    }
}

/// Report a profile, an invitation or a conversation: what is wrong, a few words
/// if they like, and where our answer goes.
struct ReportSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let title: String
    /// Whose it is.
    let name: String
    let subject: ReportSubject

    @State private var reason: ReportReason?
    @State private var details = ""
    @State private var sending = false
    @State private var failure: String?
    /// The address our decision goes to, once it is sent.
    @State private var sentTo: String?

    private var words: String { details.trimmingCharacters(in: .whitespacesAndNewlines) }
    private var ready: Bool { reason != nil && !(reason == .other && words.isEmpty) }

    var body: some View {
        NavigationStack {
            PageScrollView {
                Group { if let sentTo { thanks(sentTo) } else { form } }
                    .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(title)
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                if sentTo == nil {
                    ToolbarItem(placement: .cancellationAction) { Button(tr("Cancel")) { dismiss() } }
                }
            }
        }
        .presentationDetents([.large])
    }

    private var form: some View {
        VStack(alignment: .leading, spacing: 22) {
            Text(tr("A person on our team looks at every report. \(name) doesn’t hear who sent it."))
                .font(.subheadline)
                .foregroundStyle(theme.fgMuted)
            VStack(alignment: .leading, spacing: 8) {
                Text(tr("What’s wrong?")).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                VStack(spacing: 0) {
                    ForEach(ReportReason.allCases) { choice in
                        if choice != ReportReason.allCases.first { Divider().overlay(theme.border).padding(.leading, 16) }
                        row(choice)
                    }
                }
                .background(theme.surface, in: TokenShape(theme.radius.lg))
                .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
            }
            LongField(tr("Tell us more"), text: $details, limit: 2000)
            if let failure { FormMessage(failure) }
            Button { Task { await send() } } label: {
                if sending { ProgressView().tint(theme.actionFg) } else { Text(tr("Send report")) }
            }
            .buttonStyle(.primary)
            .disabled(!ready || sending)
        }
    }

    private func row(_ choice: ReportReason) -> some View {
        Button { reason = choice } label: {
            HStack {
                Text(choice.label).foregroundStyle(theme.fg)
                Spacer(minLength: 12)
                if reason == choice { Image(systemName: "checkmark").font(.body.weight(.semibold)).foregroundStyle(theme.accent) }
            }
            .padding(.horizontal, 16)
            .frame(minHeight: 48)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(reason == choice ? .isSelected : [])
    }

    private func thanks(_ email: String) -> some View {
        VStack(alignment: .leading, spacing: 28) {
            VStack(alignment: .leading, spacing: 10) {
                Text(tr("Thank you")).displayFont(28).foregroundStyle(theme.fg).accessibilityAddTraits(.isHeader)
                Text(tr("We’ll email you at \(email) once we’ve looked at it.")).foregroundStyle(theme.fgMuted)
            }
            Button(tr("Done")) { dismiss() }.buttonStyle(.primary)
        }
    }

    private func send() async {
        guard let reason else { return }
        sending = true
        failure = nil
        defer { sending = false }
        do {
            sentTo = try await TrustAPI.report(subject, reason: reason, details: details, session)
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
