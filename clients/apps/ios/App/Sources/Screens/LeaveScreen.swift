import DesignSystem
import SwiftUI

/// Leaving: the team of a brand somebody else opened, or the membership itself.
struct LeaveScreen: View {
    @Environment(Session.self) private var session

    var body: some View {
        if session.shown?.isInTeam == true { LeaveTeam() } else { LeaveMembership() }
    }
}

/// Everybody in a brand's team but whoever opened it (user decision 2026-12-25).
private struct LeaveTeam: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var busy = false
    @State private var failure: String?

    private var brand: String { session.shown?.displayName ?? "" }
    private var isLast: Bool { (session.shown?.brands?.count ?? 0) < 2 }

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 14) {
                Text(tr("You no longer get into \(brand). What you did stays in its bookings and conversations."))
                if isLast { Text(tr("It’s the only brand you work for, so your login is deleted too.")) }
                if let failure { FormMessage(failure) }
                Button(tr("Leave the team")) { Task { await leave() } }
                    .buttonStyle(.primary)
                    .disabled(busy)
                    .padding(.top, 6)
            }
            .foregroundStyle(theme.fgMuted)
            .padding(20)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(theme.surface, in: TokenShape(theme.radius.lg))
            .padding(20)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle(tr("Leave the team"))
        .navigationBarTitleDisplayMode(.inline)
    }

    private func leave() async {
        busy = true
        failure = nil
        defer { busy = false }
        do {
            try await session.leaveTeam()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// Leave (user decision 2026-12-18): Pause membership (the accent choice:
/// logging in again reactivates; after a year paused the card is cancelled,
/// with an email a week before) or, muted, Cancel my card (password or an
/// emailed code, optional reason). Both sign out.
private struct LeaveMembership: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var hasPassword = true
    @State private var cancelling = false
    @State private var password = ""
    @State private var code = ""
    @State private var codeSent = false
    @State private var shakes = 0
    @State private var reason = ""
    @State private var busy = false
    @State private var failure: String?
    /// Bookings to settle before pausing (user decision 2026-12-25); nil until known.
    @State private var open: [OpenBooking]?

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 20) {
                // Pause is open by default; opening one collapses the other
                // into a button (user decision 2026-12-18), sliding up and
                // down like drawers, never fading (user decision 2026-12-19).
                VStack(alignment: .leading, spacing: 0) {
                    Collapsible(open: !cancelling) { pauseBlock }
                    Collapsible(open: cancelling) {
                        Button { withAnimation(.snappy(duration: 0.35)) { cancelling = false } } label: {
                            Text(tr("Pause membership")).frame(maxWidth: .infinity)
                        }
                        .buttonStyle(.primary)
                    }
                }
                VStack(alignment: .leading, spacing: 0) {
                    Collapsible(open: cancelling) { cancelBlock }
                    Collapsible(open: !cancelling) {
                        Button { withAnimation(.snappy(duration: 0.35)) { cancelling = true } } label: {
                            Text(cancelLabel).frame(maxWidth: .infinity)
                        }
                        .buttonStyle(.secondary)
                    }
                }
            }
            .padding(20)
        }
        .topGlass()
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .navigationTitle(tr("Leave {app}"))
        .navigationBarTitleDisplayMode(.inline)
        .task {
            if let account = try? await AccountAPI.load(session) { hasPassword = account.hasPassword ?? true }
        }
        .onAppear {
            // Again on the way back from a booking just cancelled.
            Task { open = try? await AccountAPI.openBookings(session) }
        }
    }

    /// Brands have no card, so theirs says membership.
    private var isBrand: Bool { session.me?.isBrand == true }
    private var cancelLabel: String { isBrand ? tr("Cancel my membership") : tr("Cancel my card") }

    private var pauseBlock: some View {
        VStack(alignment: .leading, spacing: 14) {
            Text(tr("Pause membership")).displayFont(22)
            VStack(alignment: .leading, spacing: 8) {
                bullet(tr("You are signed out and receive nothing from us while paused."))
                bullet((isBrand ? tr("Log in again whenever you like: your membership and invitations come back at once.") : tr("Log in again whenever you like: your membership and card come back at once.")))
                bullet((isBrand ? tr("After a year without logging in, your membership is cancelled. We email you a week before.") : tr("After a year without logging in, your card is cancelled. We email you a week before.")))
            }
            if let open, !open.isEmpty { settle(open) }
            if !cancelling, let failure { FormMessage(failure) }
            Button { Task { await pause() } } label: {
                Text(tr("Pause membership")).frame(maxWidth: .infinity)
            }
            .buttonStyle(.primary)
            .disabled(busy || open?.isEmpty == false)
        }
        .padding(20)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
    }

    private func settle(_ open: [OpenBooking]) -> some View {
        VStack(alignment: .leading, spacing: 10) {
            Text(tr("Settle these first")).displayFont(17, relativeTo: .headline)
            Text(tr("You can pause once these bookings are over or cancelled. Requests nobody has answered yet are withdrawn."))
                .font(.subheadline)
                .foregroundStyle(theme.fgMuted)
            ForEach(open) { booking in
                NavigationLink(value: AppRoute.booking(booking.code)) {
                    HStack(spacing: 12) {
                        VStack(alignment: .leading, spacing: 2) {
                            Text(booking.title).displayFont(17, relativeTo: .body).foregroundStyle(theme.fg)
                            Text([booking.other, booking.when].compactMap { $0 }.joined(separator: " · ")).font(.footnote).foregroundStyle(theme.fgMuted)
                        }
                        Spacer(minLength: 8)
                        Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
                    }
                    .frame(minHeight: 44)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
            }
        }
    }

    private var cancelBlock: some View {
        VStack(alignment: .leading, spacing: 14) {
            Text(cancelLabel).displayFont(22)
            Text(isBrand
                ? tr("Your profile, invitations, bookings and messages are closed for good. Open bookings are cancelled and the creators are told.")
                : tr("Your card, profile, bookings and messages are closed for good, and the card number is never used again. If you apply again later, your application is reviewed at our discretion and may not be eligible."))
                .foregroundStyle(theme.fgMuted)
            FilledField(tr("Why are you leaving? (optional)"), multiline: true) {
                TextField("", text: $reason, axis: .vertical)
                    .lineLimit(3...8)
                    .padding(.vertical, 14)
            }
            if hasPassword {
                FilledField(tr("Password")) {
                    SecureField("", text: $password)
                        .textContentType(.password)
                        .autocorrectionDisabled()
                        .textInputAutocapitalization(.never)
                }
                if let failure { FormMessage(failure) }
                Button { Task { await cancel() } } label: {
                    Text(cancelLabel).frame(maxWidth: .infinity)
                }
                .buttonStyle(.secondary)
                .disabled(busy || password.isEmpty)
            } else if codeSent {
                Text((isBrand ? tr("We sent a code to \(session.me?.email ?? tr("your email")). Enter it to cancel your membership.") : tr("We sent a code to \(session.me?.email ?? tr("your email")). Enter it to cancel your card.")))
                    .foregroundStyle(theme.fgMuted)
                CodeField(code: $code, shakes: shakes, disabled: busy) { typed in Task { await cancel(code: typed) } }
                if let failure { FormMessage(failure) }
            } else {
                if let failure { FormMessage(failure) }
                Button { Task { await sendCode() } } label: {
                    Text(tr("Email me a code to confirm")).frame(maxWidth: .infinity)
                }
                .buttonStyle(.secondary)
                .disabled(busy)
            }
        }
        .padding(20)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(theme.surface, in: TokenShape(theme.radius.lg))
    }

    private func bullet(_ text: String) -> some View {
        HStack(alignment: .firstTextBaseline, spacing: 10) {
            Circle().fill(theme.fgMuted).frame(width: 5, height: 5)
            Text(text).foregroundStyle(theme.fgMuted)
        }
    }

    private func pause() async {
        busy = true
        defer { busy = false }
        do {
            try await AccountAPI.pause(session)
            await signedOut()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func sendCode() async {
        busy = true
        defer { busy = false }
        do {
            try await AccountAPI.sendCode(.leave, session)
            failure = nil
            codeSent = true
        } catch {
            failure = error.localizedDescription
        }
    }

    private func cancel(code typed: String? = nil) async {
        busy = true
        defer { busy = false }
        do {
            let staysIn = try await AccountAPI.cancelCard(password: hasPassword ? password : nil, code: hasPassword ? nil : typed, reason: reason, session)
            await session.wentAway(staysIn: staysIn)
        } catch {
            password = ""
            code = ""
            shakes += 1
            failure = error.localizedDescription
        }
    }

    /// The server already ended every session; forget the token here.
    private func signedOut() async {
        await session.logOut()
    }
}

/// A block that rolls open and shut by its height (a drawer), with no fade.
private struct Collapsible<Content: View>: View {
    let open: Bool
    @ViewBuilder let content: () -> Content
    @State private var height: CGFloat = 0

    var body: some View {
        content()
            .fixedSize(horizontal: false, vertical: true)
            .background {
                GeometryReader { g in
                    Color.clear
                        .onAppear { height = g.size.height }
                        .onChange(of: g.size.height) { _, h in height = h }
                }
            }
            .frame(height: open ? (height > 0 ? height : nil) : 0, alignment: .top)
            .clipped()
            .allowsHitTesting(open)
            .accessibilityHidden(!open)
    }
}
