import DesignSystem
import SwiftUI
import UIKit

/// What both sides' tabs do about push: get this phone's token, keep the
/// number on the icon right, and open the page a tapped notice is about.
private struct TakesPush: ViewModifier {
    @Environment(Session.self) private var session
    @Environment(\.scenePhase) private var scenePhase
    let badge: InboxBadge
    let open: (String) -> Void
    private let push = Push.shared

    func body(content: Content) -> some View {
        content
            .task { await push.refresh(session) }
            .onChange(of: scenePhase) { _, phase in
                guard phase == .active else { return }
                Task {
                    await push.refresh(session)
                    await badge.refresh(session)
                }
            }
            .onChange(of: push.arrivals) { Task { await badge.refresh(session) } }
            .onChange(of: badge.total + badge.elsewhere) { _, total in push.showBadge(total) }
            .onChange(of: push.opening, initial: true) { _, tapped in
                guard let tapped else { return }
                if let brand = tapped.brand, session.me?.brands?.contains(where: { $0.code == brand && !$0.current }) == true {
                    changeOver(to: brand)
                } else {
                    push.opening = nil
                    open(tapped.url)
                }
            }
    }

    /// About another of their brands: its own pages open the notice.
    private func changeOver(to brand: String) {
        Task {
            do {
                session.update(try await session.choose(brand))
            } catch {
                push.opening = nil
                session.handle(error)
            }
        }
    }
}

extension View {
    func takesPush(_ badge: InboxBadge, open: @escaping (String) -> Void) -> some View {
        modifier(TakesPush(badge: badge, open: open))
    }
}

/// Home, for both sides: turn on push for this iPhone, as on the web (user decision
/// 2026-12-25). Gone once iOS has asked, or closed.
struct PushCard: View {
    @Environment(\.theme) private var theme
    @AppStorage("push.card.closed") private var isClosed = false
    @State private var isAsking = false
    private let push = Push.shared

    var body: some View {
        if push.status == .unasked, !isClosed {
            Card {
                VStack(alignment: .leading, spacing: 12) {
                    HStack(alignment: .top, spacing: 14) {
                        Image(systemName: "bell")
                            .font(.title3)
                            .foregroundStyle(theme.accent)
                            .frame(width: 44, height: 44)
                            .background(theme.accentSoft, in: Circle())
                            .accessibilityHidden(true)
                        VStack(alignment: .leading, spacing: 4) {
                            Text(tr("Turn on notifications")).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
                            Text(tr("Know at once when a request is answered, a booking changes or a message arrives."))
                                .font(.subheadline)
                                .foregroundStyle(theme.fgMuted)
                        }
                    }
                    Button(tr("Turn on")) {
                        isAsking = true
                        Task {
                            await push.turn(on: true)
                            isAsking = false
                        }
                    }
                    .buttonStyle(.primary)
                    .disabled(isAsking)
                    Button(tr("Not now")) { isClosed = true }
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                        .frame(maxWidth: .infinity, minHeight: 34)
                }
            }
        }
    }
}

/// App settings: push on this iPhone, and why it is not there when it is not.
struct PushSwitch: View {
    @Environment(\.theme) private var theme
    private let push = Push.shared

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            Toggle(isOn: Binding(get: { push.status == .on }, set: { on in Task { await push.turn(on: on) } })) {
                VStack(alignment: .leading, spacing: 2) {
                    Text(tr("Push on this iPhone"))
                    Text(hint).font(.footnote).foregroundStyle(theme.fgMuted)
                }
            }
            .tint(theme.switchOn)
            .disabled(![.on, .off, .unasked].contains(push.status))
            if push.status == .denied {
                Button(tr("Open the iPhone’s Settings")) {
                    guard let url = URL(string: UIApplication.openNotificationSettingsURLString) else { return }
                    UIApplication.shared.open(url)
                }
                .buttonStyle(.secondaryCompact)
            }
        }
    }

    private var hint: String {
        switch push.status {
        case .notYet, .refused: tr("Starts with the version from the App Store.")
        case .denied: tr("Notifications for this app are off in the iPhone’s Settings.")
        default: tr("Alerts for messages, requests and bookings, even when the app is closed.")
        }
    }
}

/// One row for each kind of notice, to tick for Email and for Push (user
/// decision 2026-12-30). The kinds and their words come from the server.
struct NoticeChoices: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let kinds: [Me.Notice]
    /// A tick shows at once, and goes back when it could not be saved.
    @State private var moving: [String: Bool] = [:]
    @State private var failure: String?

    private enum Channel: String, CaseIterable {
        case email, push

        var label: String { self == .email ? tr("Email") : tr("Push") }
    }

    private let column: CGFloat = 44

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            SettingsBlock(tr("What we tell you about")) {
                VStack(spacing: 0) {
                    ForEach(kinds) { kind in
                        row(kind)
                        if kind.id != kinds.last?.id { Divider().overlay(theme.border) }
                    }
                }
            }
            // The two columns' names stand beside the block's own, above the card (user decision 2026-12-30).
            .overlay(alignment: .topTrailing) {
                HStack(spacing: 6) {
                    ForEach(Channel.allCases, id: \.self) { channel in
                        Text(channel.label).controlLabel(size: 10).foregroundStyle(theme.fgMuted).fixedSize().frame(width: column)
                    }
                }
                .padding(.trailing, 16)
                .accessibilityHidden(true)
            }
            if let failure { FormMessage(failure) }
            Text(tr("Push goes to every device you turned it on for."))
                .font(.footnote)
                .foregroundStyle(theme.fgMuted)
                .padding(.horizontal, 16)
        }
    }

    private func row(_ kind: Me.Notice) -> some View {
        HStack(spacing: 6) {
            VStack(alignment: .leading, spacing: 2) {
                Text(kind.label)
                Text(kind.hint).font(.footnote).foregroundStyle(theme.fgMuted)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            ForEach(Channel.allCases, id: \.self) { channel in
                Checkbox("\(kind.label): \(channel.label)", isOn: isOn(kind, channel), showsLabel: false).frame(width: column)
            }
        }
        .padding(.vertical, 12)
    }

    private func isOn(_ kind: Me.Notice, _ channel: Channel) -> Binding<Bool> {
        let key = "\(kind.kind).\(channel.rawValue)"
        let saved = channel == .email ? kind.email : kind.push
        return Binding(get: { moving[key] ?? saved }, set: { on in
            moving[key] = on
            Task { await save(kind.kind, channel, on, key) }
        })
    }

    private func save(_ kind: String, _ channel: Channel, _ on: Bool, _ key: String) async {
        defer { moving[key] = nil }
        guard let api = session.api, session.me != nil else { return }
        let change = PreferencesPatch.Notice(kind: kind, email: channel == .email ? on : nil, push: channel == .push ? on : nil)
        do {
            let me: Me = try await api.patch("me/preferences", PreferencesPatch(notifications: [change]))
            session.update(me)
            failure = nil
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
