import DesignSystem
import SwiftUI
import UIKit

/// One platform as a row (user decision 2026-12-18): its logo, "@", the handle and
/// a round button. Not added yet: greyed, an accent "+" (focus the field, or save
/// what was typed). Added: a muted "−" that removes it.
struct HandleRow: View {
    @Environment(\.theme) private var theme
    let platform: String
    @Binding var handle: String
    /// As it is saved; empty while it isn't added.
    let saved: String
    let busy: Bool
    /// Saves all the rows as they stand.
    let save: () -> Void
    @FocusState private var focused: Bool

    private var isSaved: Bool { !saved.isEmpty && handle == saved }
    private var isLit: Bool { !saved.isEmpty || !handle.isEmpty }

    var body: some View {
        HStack(spacing: 8) {
            Image("Platform-\(platform)")
                .renderingMode(.template)
                .resizable()
                .scaledToFit()
                .frame(width: 20, height: 20)
                .foregroundStyle(isLit ? theme.fg : theme.fgSubtle)
            Text("@").foregroundStyle(theme.fgMuted)
            TextField(Platform.name(platform), text: Binding(
                get: { handle },
                set: { handle = $0.replacingOccurrences(of: "@", with: "").trimmingCharacters(in: .whitespaces) }
            ))
            .textInputAutocapitalization(.never)
            .autocorrectionDisabled()
            .focused($focused)
            .submitLabel(.done)
            .onSubmit { if !handle.isEmpty, !isSaved { save() } }
            .accessibilityLabel("\(Platform.name(platform)) handle")
            Button(action: press) {
                Image(systemName: isSaved ? "minus" : "plus")
                    .font(.system(size: 15, weight: .semibold))
                    .foregroundStyle(isSaved ? theme.fgMuted : theme.actionFg)
                    .frame(width: 34, height: 34)
                    .background(isSaved ? theme.surfaceRaised : theme.action, in: Circle())
            }
            .buttonStyle(.plain)
            .disabled(busy)
            .accessibilityLabel(isSaved ? "Remove \(Platform.name(platform))" : "Add \(Platform.name(platform))")
        }
    }

    private func press() {
        if isSaved {
            handle = ""
            save()
        } else if handle.isEmpty {
            focused = true
        } else {
            focused = false
            save()
        }
    }
}

/// Showing that an account is one's own (user decision 2026-12-25): the member's
/// code goes into its bio, we read the public page, a tick follows.
struct ProofHead: View {
    @Environment(\.theme) private var theme
    let code: String
    /// After the first setup: for the accounts still without a tick.
    var more = false
    @State private var copied = 0

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            Text("Your code").controlLabel(size: 11).foregroundStyle(theme.fgMuted)
            HStack(spacing: 12) {
                Text(code)
                    .displayFont(28)
                    .tracking(3)
                    .foregroundStyle(theme.fg)
                    .lineLimit(1)
                    .minimumScaleFactor(0.7)
                    .textSelection(.enabled)
                Spacer(minLength: 8)
                Button {
                    UIPasteboard.general.string = code
                    copied += 1
                } label: {
                    Label(copied > 0 ? "Copied" : "Copy", systemImage: copied > 0 ? "checkmark" : "doc.on.doc")
                }
                .buttonStyle(.secondaryCompact)
            }
            Text(more
                ? "Accounts you show to be yours get a tick on your profile. Put this code in the bio, then tap Check. You can take it out again once it has worked."
                : "Put this code anywhere in the bio of one of your accounts, then tap Check. You can take it out again once it has worked.")
                .font(.footnote)
                .foregroundStyle(theme.fgMuted)
        }
        .frame(maxWidth: .infinity, alignment: .leading)
        .sensoryFeedback(.success, trigger: copied)
    }
}

/// One of the member's accounts: Check, how the last look went, or the tick.
struct ProofRow: View {
    @Environment(\.theme) private var theme
    let social: AccountData.Social
    let busy: Bool
    let check: () -> Void

    var body: some View {
        HStack(spacing: 12) {
            Image("Platform-\(social.platform)")
                .renderingMode(.template)
                .resizable()
                .scaledToFit()
                .frame(width: 20, height: 20)
                .foregroundStyle(theme.fgMuted)
            VStack(alignment: .leading, spacing: 2) {
                Text("@\(social.username)").displayFont(17, relativeTo: .headline).foregroundStyle(theme.fg).lineLimit(1)
                if isChecking {
                    Text("Looking at the bio…").font(.footnote).foregroundStyle(theme.fgMuted)
                } else if let problem {
                    Text(problem).font(.footnote).foregroundStyle(theme.negative)
                }
            }
            Spacer(minLength: 8)
            if social.isTheirs {
                HStack(spacing: 6) {
                    Image(systemName: "checkmark").font(.footnote.weight(.semibold)).accessibilityHidden(true)
                    Text("Yours").font(.subheadline)
                }
                .foregroundStyle(theme.accent)
                .accessibilityElement(children: .combine)
            } else {
                Button("Check", action: check)
                    .buttonStyle(.primaryCompact)
                    .disabled(busy || isChecking)
                    .accessibilityLabel("Check \(Platform.name(social.platform))")
            }
        }
    }

    private var isChecking: Bool { !social.isTheirs && social.proof == "checking" }

    private var problem: String? {
        guard !social.isTheirs else { return nil }
        switch social.proof {
        case "missing": return "The code isn’t in the bio yet. After a change it can take a minute until others see it."
        case "not_found": return "We can’t find a public account by this name. Check the spelling, and that it isn’t private."
        case "unavailable": return "We can’t read \(Platform.name(social.platform)) right now. Try again in a while, or write to us."
        default: return nil
        }
    }
}

extension View {
    /// While a bio is being looked at, the account is asked for again until the answer is there.
    func followsProof(_ account: Binding<AccountData?>) -> some View {
        modifier(FollowsProof(account: account))
    }
}

private struct FollowsProof: ViewModifier {
    @Environment(Session.self) private var session
    @Binding var account: AccountData?

    func body(content: Content) -> some View {
        content.task(id: account?.isChecking == true) {
            while account?.isChecking == true {
                guard (try? await Task.sleep(for: .seconds(2))) != nil else { return }
                if let now = try? await AccountAPI.load(session) { account = now }
            }
        }
    }
}
