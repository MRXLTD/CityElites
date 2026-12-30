import DesignSystem
import SwiftUI
import UIKit

/// Your plan (the web's /settings/plan, user decision 2026-12-25): which one,
/// until when, what it includes and how much of it is used, and the link that
/// brings in another business. Choosing and paying are on the website only.
struct PlanScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var plan: HousePlan?
    @State private var failure: String?
    @State private var copied = false

    var body: some View {
        List {
            if let failure { FormMessage(failure).listRowBackground(Color.clear) }
            if let plan {
                now(plan)
                if !plan.current.usage.isEmpty { used(plan.current.usage) }
                includes(plan.current.features)
                if let referral = plan.referral { refer(referral) }
            } else if failure == nil {
                VStack(spacing: 28) { LoadingRows(1, title: 110); LoadingRows(3, title: 90); LoadingRows(6, title: 130) }.inListRow()
            }
        }
        .scrollContentBackground(.hidden)
        .topGlass()
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .navigationTitle("Your plan")
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
        .refreshable { await load() }
        .sensoryFeedback(.success, trigger: copied) { _, now in now }
    }

    private func now(_ plan: HousePlan) -> some View {
        Section {
            VStack(alignment: .leading, spacing: 10) {
                HStack(spacing: 12) {
                    Text(plan.current.name).displayFont(34).accessibilityAddTraits(.isHeader)
                    mark(plan)
                }
                Text(plan.standing)
                    .font(.subheadline)
                    .foregroundStyle(plan.isOwed ? theme.negative : theme.fgMuted)
            }
            .padding(.vertical, 8)
            .listRowBackground(theme.surface)
        } header: {
            Text(session.shown?.displayName ?? "")
        } footer: {
            Text("Your plan can’t be changed in the app.")
        }
    }

    @ViewBuilder
    private func mark(_ plan: HousePlan) -> some View {
        if plan.isOwed {
            Pill("Payment failed", tone: .negative)
        } else if plan.isEnding {
            Pill("Ends soon")
        } else if plan.isFreeForNow {
            Pill("Free for now", tone: .accent)
        }
    }

    private func used(_ usage: [HousePlan.Usage]) -> some View {
        Section("Used so far") {
            ForEach(usage) { one in
                LabeledContent(one.label, value: "\(one.used) of \(one.limit)")
            }
            .listRowBackground(theme.surface)
        }
    }

    private func includes(_ features: [HousePlan.Feature]) -> some View {
        Section("What it includes") {
            ForEach(features) { feature in
                HStack(spacing: 14) {
                    Image(systemName: feature.included ? "checkmark" : "xmark")
                        .font(.subheadline.weight(.semibold))
                        .foregroundStyle(feature.included ? theme.accent : theme.fgSubtle)
                        .frame(width: 22)
                        .accessibilityLabel(feature.included ? "Included" : "Not included")
                    Text(feature.text)
                        .foregroundStyle(feature.included ? theme.fg : theme.fgSubtle)
                        .strikethrough(!feature.included)
                }
                .accessibilityElement(children: .combine)
            }
            .listRowBackground(theme.surface)
        }
    }

    private func refer(_ referral: HousePlan.Referral) -> some View {
        let gift = referral.months == 1 ? "a free month" : "\(referral.months) free months"
        return Section {
            VStack(alignment: .leading, spacing: 16) {
                Text("Send your link to a business you’d like to see here. Once it has paid for a plan for the first time, you both get \(gift).")
                    .font(.subheadline)
                Text(referral.url.replacingOccurrences(of: "https://", with: ""))
                    .font(.footnote)
                    .foregroundStyle(theme.fgMuted)
                    .textSelection(.enabled)
                HStack(spacing: 10) {
                    if let url = URL(string: referral.url) {
                        ShareLink(item: url) { Text("Share link") }.buttonStyle(.primaryCompact)
                    }
                    Button(copied ? "Copied" : "Copy") { copy(referral.url) }.buttonStyle(.secondaryCompact)
                }
            }
            .padding(.vertical, 8)
            .listRowBackground(theme.surface)
        } header: {
            Text("Bring in a business")
        } footer: {
            if referral.brought > 0 { Text("\(referral.brought) \(referral.brought == 1 ? "has" : "have") joined through you.") }
        }
    }

    private func copy(_ url: String) {
        UIPasteboard.general.string = url
        copied = true
        Task {
            try? await Task.sleep(for: .seconds(2))
            copied = false
        }
    }

    private func load() async {
        do {
            plan = try await PlanAPI.load(session)
            failure = nil
        } catch {
            guard !(error is CancellationError) else { return }
            session.handle(error)
            failure = error.localizedDescription
        }
    }
}
