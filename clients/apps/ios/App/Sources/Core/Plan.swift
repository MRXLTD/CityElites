import DesignSystem
import Foundation

/// `GET /house/plan`: what the brand is on (user decision 2026-12-25). Plans are
/// chosen and paid on the website only, so the app names no price and offers
/// nothing to buy.
struct HousePlan: Decodable, Sendable {
    struct Feature: Decodable, Sendable, Identifiable {
        let key: String
        let text: String
        let included: Bool
        var id: String { key }
    }

    struct Usage: Decodable, Sendable, Identifiable {
        let key: String
        let label: String
        let used: Int
        let limit: Int
        var id: String { key }
    }

    struct Current: Decodable, Sendable {
        let slug: String
        let name: String
        /// When this plan is over by itself: free time, or what is paid already.
        let until: String?
        let features: [Feature]
        /// Only what the plan counts.
        let usage: [Usage]
    }

    struct Subscription: Decodable, Sendable {
        let plan: String
        let slug: String
        let status: String
        let renewsAt: String?
        let endsAt: String?
        /// `month` or `year`.
        var period: String? = nil
        /// What a paid year goes on with, by the month.
        var next: Next? = nil
        var card: String? = nil

        struct Next: Decodable, Sendable { let plan: String }
    }

    struct Invoice: Decodable, Sendable, Identifiable {
        let number: String?
        let issuedAt: String
        let totalCents: Int
        let currency: String
        let url: String?
        var id: String { (number ?? "") + issuedAt }

        /// "€69.00"
        var total: String { (Double(totalCents) / 100).formatted(.currency(code: currency.uppercased()).locale(Locale(identifier: "en_GB"))) }
    }

    struct Choice: Decodable, Sendable {
        let name: String
        let priceCents: Int
    }

    struct Referral: Decodable, Sendable {
        let url: String
        let months: Int
        let brought: Int
    }

    let current: Current
    let subscription: Subscription?
    let plans: [Choice]
    let referral: Referral?
    var invoices: [Invoice]? = nil
}

/// The same sentences as the web's page, without a price.
extension HousePlan {
    /// Payments that didn't come: tried again for some days.
    var isOwed: Bool { ["past_due", "unpaid", "paused"].contains(subscription?.status ?? "") }
    var isEnding: Bool { subscription?.endsAt != nil }
    var isFreeForNow: Bool { subscription == nil && current.until != nil }

    /// The plan without a price: where a brand is that pays for none.
    private var freeName: String? { plans.first { $0.priceCents == 0 }?.name }

    /// Every plan may have a price: then nothing comes after this one.
    private var after: String { freeName.map { tr("After that you’re on \($0).") } ?? tr("After that you’re without a plan.") }

    var standing: String {
        let until = current.until.map { BookingText.day($0) } ?? ""
        guard let subscription else {
            if current.slug == "none" { return tr("You’re without a plan right now. Everything you have stays; new invitations and bookings need a plan.") }
            return until.isEmpty ? tr("You pay nothing, for as long as you like.") : tr("Free until \(until). \(after)")
        }
        if isOwed { return tr("Your last payment didn’t go through. We try again over the next days.") }
        if let ends = subscription.endsAt { return tr("Until \(until.isEmpty ? BookingText.day(ends) : until). \(after)") }
        if current.slug != subscription.slug, !until.isEmpty { return tr("Until \(until). Then \(subscription.plan).") }
        guard let next = subscription.renewsAt.map({ BookingText.day($0) }) else { return "" }
        if let then = subscription.next { return tr("Paid until \(next). From then on it’s \(then.plan), paid monthly.") }
        return subscription.status == "trialing" ? tr("Nothing to pay until \(next).") : tr("The next payment is on \(next).")
    }
}

@MainActor
enum PlanAPI {
    static func load(_ session: Session) async throws -> HousePlan {
        guard let api = session.api, session.me != nil else {
            throw APIError(status: 0, code: "preview", message: tr("This preview build has no server."))
        }
        return try await api.get("house/plan")
    }

    /// The plan page of our website, already signed in, once and for two minutes (user decision
    /// 2026-12-30: choosing and paying are there, and it leads back here).
    static func website(_ session: Session) async throws -> URL {
        struct Body: Encodable, Sendable { let appScheme: String? }
        struct Answer: Decodable, Sendable { let url: String }
        guard let api = session.api, session.me != nil else {
            throw APIError(status: 0, code: "preview", message: tr("This preview build has no server."))
        }
        let answer: Answer = try await api.post("house/plan/website", Body(appScheme: AppConfig.urlScheme))
        guard let url = URL(string: answer.url) else { throw APIError(status: 0, code: "unknown", message: tr("Something went wrong. Please try again.")) }
        return url
    }
}
