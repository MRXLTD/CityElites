import DesignSystem
import SwiftUI
import UIKit

/// Your plan (the web's /settings/plan, user decisions 2026-12-25 and 30): which one, until
/// when, what it includes and how much of it is used, the card, what was paid, and the link
/// that brings in another business. Choosing and paying are on the website, which opens
/// already signed in; the app names no price of a plan.
struct PlanScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @State private var plan: HousePlan?
    @State private var failure: String?
    @State private var copied = false
    @State private var opening = false
    @Environment(\.openURL) private var openURL
    @Environment(\.scenePhase) private var scenePhase

    var body: some View {
        List {
            if let failure { FormMessage(failure).listRowBackground(Color.clear) }
            if let plan {
                now(plan)
                if !plan.current.usage.isEmpty { used(plan.current.usage) }
                includes(plan.current.features)
                if let paid = plan.invoices, !paid.isEmpty { payments(paid) }
                if let referral = plan.referral { refer(referral) }
            } else if failure == nil {
                VStack(spacing: 28) { LoadingRows(1, title: 110); LoadingRows(3, title: 90); LoadingRows(6, title: 130) }.inListRow()
            }
        }
        .scrollContentBackground(.hidden)
        .topGlass()
        .background(theme.bg)
        .foregroundStyle(theme.fg)
        .navigationTitle(tr("Your plan"))
        .navigationBarTitleDisplayMode(.inline)
        .task { await load() }
        .refreshable { await load() }
        // Back from the website: something may be another.
        .onChange(of: scenePhase) { _, phase in if phase == .active { Task { await load() } } }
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
            if let card = plan.subscription?.card {
                LabeledContent(tr("Card"), value: card).listRowBackground(theme.surface)
            }
            Button { Task { await open() } } label: {
                if opening { ProgressView().tint(theme.actionFg) } else { Label(tr("Manage on the website"), systemImage: "arrow.up.right") }
            }
            .buttonStyle(.primary)
            .disabled(opening)
            .padding(.vertical, 6)
            .listRowBackground(theme.surface)
        } header: {
            Text(session.shown?.displayName ?? "")
        } footer: {
            Text(tr("Your plan, your card and your receipts are looked after on our website. It opens with you logged in, and leads back here."))
        }
    }

    @ViewBuilder
    private func mark(_ plan: HousePlan) -> some View {
        if plan.isOwed {
            Pill(tr("Payment failed"), tone: .negative)
        } else if plan.isEnding {
            Pill(tr("Ends soon"))
        } else if plan.isFreeForNow {
            Pill(tr("Free for now"), tone: .accent)
        }
    }

    private func used(_ usage: [HousePlan.Usage]) -> some View {
        Section(tr("Used so far")) {
            ForEach(usage) { one in
                LabeledContent(one.label, value: tr("\(one.used) of \(one.limit)"))
            }
            .listRowBackground(theme.surface)
        }
    }

    private func includes(_ features: [HousePlan.Feature]) -> some View {
        Section(tr("What it includes")) {
            ForEach(features) { feature in
                HStack(spacing: 14) {
                    Image(systemName: feature.included ? "checkmark" : "xmark")
                        .font(.subheadline.weight(.semibold))
                        .foregroundStyle(feature.included ? theme.accent : theme.fgSubtle)
                        .frame(width: 22)
                        .accessibilityLabel(feature.included ? tr("Included") : tr("Not included"))
                    Text(feature.text)
                        .foregroundStyle(feature.included ? theme.fg : theme.fgSubtle)
                        .strikethrough(!feature.included)
                }
                .accessibilityElement(children: .combine)
            }
            .listRowBackground(theme.surface)
        }
    }

    private func payments(_ invoices: [HousePlan.Invoice]) -> some View {
        Section(tr("Payments")) {
            ForEach(invoices) { one in
                HStack(spacing: 12) {
                    VStack(alignment: .leading, spacing: 3) {
                        Text(BookingText.day(one.issuedAt))
                        if let number = one.number { Text(number).font(.footnote).foregroundStyle(theme.fgMuted) }
                    }
                    Spacer(minLength: 8)
                    Text(one.total).monospacedDigit().foregroundStyle(theme.fgMuted)
                    if let url = one.url.flatMap(URL.init(string:)) {
                        Button(tr("Receipt")) { openURL(url) }.buttonStyle(.secondaryCompact)
                    }
                }
            }
            .listRowBackground(theme.surface)
        }
    }

    private func open() async {
        opening = true
        defer { opening = false }
        do {
            openURL(try await PlanAPI.website(session))
            failure = nil
        } catch {
            session.handle(error)
            failure = error.localizedDescription
        }
    }

    private func refer(_ referral: HousePlan.Referral) -> some View {
        let gift = referral.months == 1 ? tr("a free month") : tr("\(referral.months) free months")
        return Section {
            VStack(alignment: .leading, spacing: 16) {
                Text(tr("Send your link to a business you’d like to see here. Once it has paid for a plan for the first time, you both get \(gift)."))
                    .font(.subheadline)
                Text(referral.url.replacingOccurrences(of: "https://", with: ""))
                    .font(.footnote)
                    .foregroundStyle(theme.fgMuted)
                    .textSelection(.enabled)
                HStack(spacing: 10) {
                    if let url = URL(string: referral.url) {
                        ShareLink(item: url) { Text(tr("Share link")) }.buttonStyle(.primaryCompact)
                    }
                    Button(copied ? tr("Copied") : tr("Copy")) { copy(referral.url) }.buttonStyle(.secondaryCompact)
                }
            }
            .padding(.vertical, 8)
            .listRowBackground(theme.surface)
        } header: {
            Text(tr("Bring in a business"))
        } footer: {
            if referral.brought > 0 { Text((referral.brought == 1 ? tr("\(referral.brought) has joined through you.") : tr("\(referral.brought) have joined through you."))) }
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
