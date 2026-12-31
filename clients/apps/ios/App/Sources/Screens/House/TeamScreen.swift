import DesignSystem
import SwiftUI

/// Manage team (the web's /house/team, user decision 2026-12-25): who works for
/// the brand, each with a login of their own. Managers look after everything, staff after
/// invitations and bookings (user decision 2026-12-30); their locations decide which
/// visits they hear about.
struct TeamScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var team: TeamList?
    @State private var places: [HouseOptions.Location] = []
    @State private var failure: String?
    @State private var invites = false
    @State private var member: TeamList.Member?
    @State private var invited: TeamList.Invite?
    @State private var working = false

    /// With one location there is nothing to choose, nor to say.
    private var several: Bool { places.count > 1 }

    var body: some View {
        List {
            if let failure { FormMessage(failure).listRowBackground(Color.clear) }
            if let team {
                members(team.members)
                if !team.invites.isEmpty { waiting(team.invites) }
            } else if failure == nil {
                LoadingRows(3, lead: .round, title: 100).inListRow()
            }
        }
        .scrollContentBackground(.hidden)
        .topGlass()
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .navigationTitle(tr("Team"))
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            ToolbarItem(placement: .topBarTrailing) {
                Button { invites = true } label: { Image(systemName: "plus") }
                    .accessibilityLabel(tr("Invite"))
                    .disabled(team == nil)
            }
        }
        .task { await load() }
        .refreshable { await load() }
        .sheet(isPresented: $invites) { TeamInviteSheet(places: places) { team = $0 } }
        .sheet(item: $member) { member in TeamMemberSheet(member: member, places: places) { team = $0 } }
        .confirmationDialog(invited?.email ?? "", isPresented: asksInvited, titleVisibility: .visible, presenting: invited) { invite in
            Button(tr("Send again")) { Task { await run { try await TeamAPI.sendAgain(invite.id, session) } } }
            Button(tr("Withdraw"), role: .destructive) { Task { await run { try await TeamAPI.withdraw(invite.id, session) } } }
        } message: { Text(sent($0)) }
        .sensoryFeedback(.success, trigger: team?.invites.count) { old, new in old != nil && new != nil }
    }

    private var asksInvited: Binding<Bool> {
        Binding(get: { invited != nil }, set: { if !$0 { invited = nil } })
    }

    private func members(_ members: [TeamList.Member]) -> some View {
        Section {
            ForEach(members) { one in
                Button { member = one } label: {
                    HStack(spacing: 14) {
                        Avatar(name: one.name, size: 44)
                        VStack(alignment: .leading, spacing: 3) {
                            HStack(spacing: 8) {
                                Text(one.you ? tr("\(one.name) (you)") : one.name).lineLimit(1)
                                Pill(Access.label(one.access), tone: one.main ? .accent : .neutral)
                            }
                            small(one.email)
                            if several { small(place(all: one.allLocations, one.places)) }
                        }
                        Spacer(minLength: 8)
                        chevron
                    }
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
            }
            .listRowBackground(theme.surface)
        } header: {
            Text(tr("Your team · \(members.count)"))
        } footer: {
            Text(several
                ? tr("Managers look after everything, staff after invitations, bookings and conversations. Their locations decide which visits they hear about.")
                : tr("Managers look after everything, staff after invitations, bookings and conversations."))
        }
    }

    private func waiting(_ invites: [TeamList.Invite]) -> some View {
        Section {
            ForEach(invites) { invite in
                Button { invited = invite } label: {
                    HStack(spacing: 14) {
                        Image(systemName: "envelope").foregroundStyle(theme.accent).frame(width: 44).accessibilityHidden(true)
                        VStack(alignment: .leading, spacing: 3) {
                            Text(invite.email).lineLimit(1)
                            small("\(Access.label(invite.access)) · \(sent(invite))")
                            if several { small(place(all: invite.allLocations, invite.places)) }
                        }
                        Spacer(minLength: 8)
                        chevron
                    }
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .disabled(working)
            }
            .listRowBackground(theme.surface)
        } header: {
            Text(tr("Invited · \(invites.count)"))
        }
    }

    private func small(_ text: String) -> some View {
        Text(text).font(.footnote).foregroundStyle(theme.fgMuted)
    }

    private var chevron: some View {
        Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
    }

    private func place(all: Bool, _ places: [String]) -> String { all ? tr("All locations") : places.joined(separator: ", ") }

    private func sent(_ invite: TeamList.Invite) -> String {
        invite.expired ? tr("The link has expired") : tr("Invited \(BookingText.ago(invite.sentAt))")
    }

    private func load() async {
        await run {
            places = try await HouseAPI.options(session).locations
            return try await TeamAPI.load(session)
        }
    }

    private func run(_ call: () async throws -> TeamList) async {
        working = true
        defer { working = false }
        do {
            team = try await call()
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// What somebody may do for the brand; staff until it is said otherwise.
private enum Access {
    static let choices = ["staff", "manager"]

    static func label(_ access: String) -> String {
        switch access {
        case "owner": return tr("Owner")
        case "manager": return tr("Manager")
        default: return tr("Staff")
        }
    }

    static func hint(_ access: String) -> String {
        access == "manager"
            ? tr("Everything, also the profile, the team, the locations and the plan.")
            : tr("Home, bookings, scanning, the inbox, The Club and everything with invitations.")
    }
}

private struct AccessPicker: View {
    @Environment(\.theme) private var theme
    @Binding var access: String

    var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            Text(tr("Access")).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
            HStack(spacing: 8) {
                ForEach(Access.choices, id: \.self) { one in ChoicePill(Access.label(one), on: access == one) { access = one } }
            }
            Text(Access.hint(access)).font(.footnote).foregroundStyle(theme.fgMuted)
        }
    }
}

/// Where somebody works: nothing to choose with one location.
private struct WhereTheyWork: View {
    @Environment(\.theme) private var theme
    let places: [HouseOptions.Location]
    @Binding var chosen: ChosenPlaces
    var isMe = false

    var body: some View {
        if places.count > 1 {
            VStack(alignment: .leading, spacing: 12) {
                Text(isMe ? tr("Where you work") : tr("Where they work")).controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                PlacePicker(locations: places, chosen: $chosen)
                Text((isMe ? tr("You hear about visits at these locations, and see everything else too.") : tr("They hear about visits at these locations, and see everything else too.")))
                    .font(.footnote)
                    .foregroundStyle(theme.fgMuted)
            }
        }
    }
}

/// By email: they get a link and log in with an address of their own.
private struct TeamInviteSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    let places: [HouseOptions.Location]
    let changed: @MainActor (TeamList) -> Void
    @State private var email = ""
    @State private var access = "staff"
    @State private var chosen = ChosenPlaces()
    @State private var sending = false
    @State private var failure: String?

    private var address: String { email.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 24) {
                    Text(tr("They get an email with a link and log in with their own email address."))
                        .foregroundStyle(theme.fgMuted)
                    FilledField(tr("Email")) {
                        TextField("", text: $email)
                            .keyboardType(.emailAddress)
                            .textInputAutocapitalization(.never)
                            .autocorrectionDisabled()
                            .accessibilityLabel(tr("Email"))
                    }
                    AccessPicker(access: $access)
                    WhereTheyWork(places: places, chosen: $chosen)
                    if let failure { FormMessage(failure) }
                    Button { Task { await send() } } label: {
                        if sending { ProgressView().tint(theme.actionFg) } else { Text(tr("Send invitation")) }
                    }
                    .buttonStyle(.primary)
                    .disabled(sending || !address.contains("@"))
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(tr("Invite to your team"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Cancel")) { dismiss() } } }
        }
        .presentationDetents([.medium, .large])
    }

    private func send() async {
        sending = true
        failure = nil
        defer { sending = false }
        do {
            changed(try await TeamAPI.invite(address, access, chosen, session))
            dismiss()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// One of the team: what they may do, where they work, and out again. The owner stays, and can
/// hand the brand on; you leave by yourself.
private struct TeamMemberSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(\.openRoute) private var openRoute
    @Environment(Session.self) private var session
    let member: TeamList.Member
    let places: [HouseOptions.Location]
    let changed: @MainActor (TeamList) -> Void
    @State private var chosen: ChosenPlaces
    @State private var access: String
    @State private var handing = false
    @State private var working = false
    @State private var asks = false
    @State private var failure: String?

    init(member: TeamList.Member, places: [HouseOptions.Location], changed: @escaping @MainActor (TeamList) -> Void) {
        self.member = member
        self.places = places
        self.changed = changed
        _chosen = State(initialValue: ChosenPlaces(of: member))
        _access = State(initialValue: member.access == "staff" ? "staff" : "manager")
    }

    private var brand: String { session.shown?.displayName ?? "" }
    /// Nobody changes their own access, nor the owner's.
    private var canChange: Bool { !member.you && !member.main }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 24) {
                    VStack(alignment: .leading, spacing: 4) {
                        Text(member.email)
                        if let last = member.lastActiveAt { Text(tr("Last here \(BookingText.ago(last))")).font(.footnote) }
                    }
                    .foregroundStyle(theme.fgMuted)
                    if canChange { AccessPicker(access: $access) }
                    WhereTheyWork(places: places, chosen: $chosen, isMe: member.you)
                    if let failure { FormMessage(failure) }
                    buttons
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationDestination(isPresented: $handing) { HandOver(member: member) { dismiss() } }
            .navigationTitle(member.name)
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Close")) { dismiss() } } }
        }
        .presentationDetents([.medium, .large])
        .confirmationDialog(tr("Remove \(member.name)?"), isPresented: $asks, titleVisibility: .visible) {
            Button(tr("Remove"), role: .destructive) { Task { await run { try await TeamAPI.remove(member.id, session) } } }
            Button(tr("Keep"), role: .cancel) {}
        } message: {
            Text(tr("They no longer get into \(brand). What they did stays in your bookings and conversations."))
        }
    }

    private var buttons: some View {
        VStack(spacing: 12) {
            if canChange || places.count > 1 {
                Button(tr("Save")) { Task { await run { try await TeamAPI.assign(member.id, access: canChange ? access : nil, chosen, session) } } }
                    .buttonStyle(.primary)
            }
            if !member.main {
                Button(member.you ? tr("Leave the team") : tr("Remove from the team")) {
                    if member.you {
                        dismiss()
                        openRoute(.leave)
                    } else {
                        asks = true
                    }
                }
                .buttonStyle(.secondary)
            }
            if session.me?.main == true, !member.main {
                Button { handing = true } label: { QuietLabel(tr("Make owner")) }.buttonStyle(.plain)
            }
        }
        .disabled(working)
    }

    private func run(_ call: () async throws -> TeamList) async {
        working = true
        failure = nil
        defer { working = false }
        do {
            changed(try await call())
            dismiss()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// Only the owner sees this. Asks for the password, or for an emailed code where there is none.
private struct HandOver: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let member: TeamList.Member
    let done: () -> Void
    @State private var hasPassword: Bool?
    @State private var password = ""
    @State private var code = ""
    @State private var codeSent = false
    @State private var shakes = 0
    @State private var working = false
    @State private var failure: String?

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 20) {
                Text(tr("\(member.name) can then pause, cancel or hand on \(session.shown?.displayName ?? ""), and you can’t any more. You stay in the team as a manager and may have to log in again."))
                    .foregroundStyle(theme.fgMuted)
                if hasPassword == true { part { byPassword } } else if hasPassword == false { part { byCode } }
                if let failure { FormMessage(failure) }
            }
            .disabled(working)
            .padding(20)
        }
        .topGlass()
        .background(theme.bg)
        .navigationTitle(tr("Make \(member.name) the owner?"))
        .navigationBarTitleDisplayMode(.inline)
        .task { hasPassword = (try? await AccountAPI.load(session))?.hasPassword ?? true }
    }

    private var byPassword: some View {
        VStack(spacing: 20) {
            FilledField(tr("Password")) {
                SecureField("", text: $password).textContentType(.password).autocorrectionDisabled().textInputAutocapitalization(.never).accessibilityLabel(tr("Password"))
            }
            Button(tr("Hand the brand on")) { Task { await hand(password: password, code: nil) } }.buttonStyle(.primary).disabled(password.isEmpty)
        }
    }

    @ViewBuilder
    private var byCode: some View {
        if codeSent {
            Text(tr("We sent a code to \(session.me?.email ?? tr("your email")).")).foregroundStyle(theme.fgMuted)
            CodeField(code: $code, shakes: shakes, disabled: working) { typed in Task { await hand(password: nil, code: typed) } }
        } else {
            Button(tr("Email me a code to confirm")) { Task { await send() } }.buttonStyle(.primary)
        }
    }

    private func send() async {
        working = true
        defer { working = false }
        do {
            try await AccountAPI.sendCode(.handover, session)
            codeSent = true
            failure = nil
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func hand(password: String?, code: String?) async {
        working = true
        defer { working = false }
        do {
            let answer = try await TeamAPI.handOver(to: member.id, password: password, code: code, session)
            if answer.signedIn { await session.reloadMe() } else { await session.logOut() }
            done()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
            shakes += 1
            self.code = ""
        }
    }
}
