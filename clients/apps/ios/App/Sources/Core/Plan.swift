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
}

/// The same sentences as the web's page, without a price.
extension HousePlan {
    /// Payments that didn't come: tried again for some days.
    var isOwed: Bool { ["past_due", "unpaid", "paused"].contains(subscription?.status ?? "") }
    var isEnding: Bool { subscription?.endsAt != nil }
    var isFreeForNow: Bool { subscription == nil && current.until != nil }

    /// The plan without a price: where a brand is that pays for none.
    private var freeName: String { plans.first { $0.priceCents == 0 }?.name ?? "" }

    var standing: String {
        let until = current.until.map { BookingText.day($0) } ?? ""
        guard let subscription else {
            return until.isEmpty ? "You pay nothing, for as long as you like." : "Free until \(until). After that you’re on \(freeName)."
        }
        if isOwed { return "Your last payment didn’t go through. We try again over the next days." }
        if let ends = subscription.endsAt { return "Until \(until.isEmpty ? BookingText.day(ends) : until). After that you’re on \(freeName)." }
        if current.slug != subscription.slug, !until.isEmpty { return "Until \(until). Then \(subscription.plan)." }
        guard let next = subscription.renewsAt.map({ BookingText.day($0) }) else { return "" }
        return subscription.status == "trialing" ? "Nothing to pay until \(next)." : "The next month begins on \(next)."
    }
}

@MainActor
enum PlanAPI {
    static func load(_ session: Session) async throws -> HousePlan {
        guard let api = session.api, session.me != nil else {
            throw APIError(status: 0, code: "preview", message: "This preview build has no server.")
        }
        return try await api.get("house/plan")
    }
}
