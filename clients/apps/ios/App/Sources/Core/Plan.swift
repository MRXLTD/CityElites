import DesignSystem
import Foundation

/// Your plan is the website's own page, in the drawer (`WebDrawer.openPlan`, user decision
/// 2026-12-31): the app itself names no price and knows nothing about plans but what they leave out.
@MainActor
enum PlanAPI {
    /// The plan page of our website, already logged in, once and for two minutes.
    static func website(_ session: Session) async throws -> URL {
        struct Body: Encodable, Sendable { let drawer = true }
        struct Answer: Decodable, Sendable { let url: String }
        guard let api = session.api, session.me != nil else {
            throw APIError(status: 0, code: "preview", message: tr("This preview build has no server."))
        }
        let answer: Answer = try await api.post("house/plan/website", Body())
        guard let url = URL(string: answer.url) else { throw APIError(status: 0, code: "unknown", message: tr("Something went wrong. Please try again.")) }
        return url
    }

    /// Back from Stripe: our server reads there what was paid.
    static func refresh(_ session: Session, checkout: String?) async throws {
        struct Body: Encodable, Sendable { let session: String? }
        struct Answer: Decodable, Sendable {}
        let _: Answer? = try await session.api?.post("house/plan/refresh", Body(session: checkout))
    }
}
