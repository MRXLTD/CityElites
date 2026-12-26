import DesignSystem
import SwiftUI

/// Manage team (the web's /house/team, user decision 2026-12-25): who works for
/// the brand, each with a login of their own and the same access. Their
/// locations decide which visits they hear about.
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
                ProgressView().frame(maxWidth: .infinity).listRowBackground(Color.clear)
            }
        }
        .scrollContentBackground(.hidden)
        .topGlass()
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .navigationTitle("Team")
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            ToolbarItem(placement: .topBarTrailing) {
                Button { invites = true } label: { Image(systemName: "plus") }
                    .accessibilityLabel("Invite")
                    .disabled(team == nil)
            }
        }
        .task { await load() }
        .refreshable { await load() }
        .sheet(isPresented: $invites) { TeamInviteSheet(places: places) { team = $0 } }
        .sheet(item: $member) { member in TeamMemberSheet(member: member, places: places) { team = $0 } }
        .confirmationDialog(invited?.email ?? "", isPresented: asksInvited, titleVisibility: .visible, presenting: invited) { invite in
            Button("Send again") { Task { await run { try await TeamAPI.sendAgain(invite.id, session) } } }
            Button("Withdraw", role: .destructive) { Task { await run { try await TeamAPI.withdraw(invite.id, session) } } }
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
                                Text(one.name).lineLimit(1)
                                if one.you { Pill("You", tone: .accent) } else if one.main { Pill("Main account") }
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
            Text("Your team · \(members.count)")
        } footer: {
            Text(several
                ? "Everyone in your team has the same access. Their locations decide which visits they hear about."
                : "Everyone in your team has the same access.")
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
                            small(sent(invite))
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
            Text("Invited · \(invites.count)")
        }
    }

    private func small(_ text: String) -> some View {
        Text(text).font(.footnote).foregroundStyle(theme.fgMuted)
    }

    private var chevron: some View {
        Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
    }

    private func place(all: Bool, _ places: [String]) -> String { all ? "All locations" : places.joined(separator: ", ") }

    private func sent(_ invite: TeamList.Invite) -> String {
        invite.expired ? "The link has expired" : "Invited \(BookingText.ago(invite.sentAt))"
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

/// Where somebody works: nothing to choose with one location.
private struct WhereTheyWork: View {
    @Environment(\.theme) private var theme
    let places: [HouseOptions.Location]
    @Binding var chosen: ChosenPlaces
    var isMe = false

    var body: some View {
        if places.count > 1 {
            VStack(alignment: .leading, spacing: 12) {
                Text(isMe ? "Where you work" : "Where they work").controlLabel(size: 11).foregroundStyle(theme.fgMuted)
                PlacePicker(locations: places, chosen: $chosen)
                Text("\(isMe ? "You" : "They") hear about visits at these locations, and see everything else too.")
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
    @State private var chosen = ChosenPlaces()
    @State private var sending = false
    @State private var failure: String?

    private var address: String { email.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 24) {
                    Text("They get an email with a link and log in with their own email address.")
                        .foregroundStyle(theme.fgMuted)
                    FilledField("Email") {
                        TextField("", text: $email)
                            .keyboardType(.emailAddress)
                            .textInputAutocapitalization(.never)
                            .autocorrectionDisabled()
                            .accessibilityLabel("Email")
                    }
                    WhereTheyWork(places: places, chosen: $chosen)
                    if let failure { FormMessage(failure) }
                    Button { Task { await send() } } label: {
                        if sending { ProgressView().tint(theme.actionFg) } else { Text("Send invitation") }
                    }
                    .buttonStyle(.primary)
                    .disabled(sending || !address.contains("@"))
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle("Invite to your team")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel") { dismiss() } } }
        }
        .presentationDetents([.medium, .large])
    }

    private func send() async {
        sending = true
        failure = nil
        defer { sending = false }
        do {
            changed(try await TeamAPI.invite(address, chosen, session))
            dismiss()
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}

/// One of the team: where they work, and out again. Whoever opened the brand
/// stays; you leave by yourself.
private struct TeamMemberSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(\.openRoute) private var openRoute
    @Environment(Session.self) private var session
    let member: TeamList.Member
    let places: [HouseOptions.Location]
    let changed: @MainActor (TeamList) -> Void
    @State private var chosen: ChosenPlaces
    @State private var working = false
    @State private var asks = false
    @State private var failure: String?

    init(member: TeamList.Member, places: [HouseOptions.Location], changed: @escaping @MainActor (TeamList) -> Void) {
        self.member = member
        self.places = places
        self.changed = changed
        _chosen = State(initialValue: ChosenPlaces(of: member))
    }

    private var brand: String { session.shown?.displayName ?? "" }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 24) {
                    VStack(alignment: .leading, spacing: 4) {
                        Text(member.email)
                        if let last = member.lastActiveAt { Text("Last here \(BookingText.ago(last))").font(.footnote) }
                    }
                    .foregroundStyle(theme.fgMuted)
                    WhereTheyWork(places: places, chosen: $chosen, isMe: member.you)
                    if let failure { FormMessage(failure) }
                    buttons
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .navigationTitle(member.name)
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Close") { dismiss() } } }
        }
        .presentationDetents([.medium, .large])
        .confirmationDialog("Remove \(member.name)?", isPresented: $asks, titleVisibility: .visible) {
            Button("Remove", role: .destructive) { Task { await run { try await TeamAPI.remove(member.id, session) } } }
            Button("Keep", role: .cancel) {}
        } message: {
            Text("They no longer get into \(brand). What they did stays in your bookings and conversations.")
        }
    }

    private var buttons: some View {
        VStack(spacing: 12) {
            if places.count > 1 {
                Button("Save") { Task { await run { try await TeamAPI.assign(member.id, chosen, session) } } }
                    .buttonStyle(.primary)
            }
            if !member.main {
                Button(member.you ? "Leave the team" : "Remove from the team") {
                    if member.you {
                        dismiss()
                        openRoute(.leave)
                    } else {
                        asks = true
                    }
                }
                .buttonStyle(.secondary)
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
