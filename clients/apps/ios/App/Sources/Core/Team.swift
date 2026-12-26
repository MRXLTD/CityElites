import Foundation

/// `GET /house/team`: who works for the brand (user decision 2026-12-25), and
/// who was invited and has not come yet. Every change answers with it too.
struct TeamList: Decodable, Sendable {
    struct Member: Decodable, Sendable, Identifiable, Equatable {
        let id: Int
        let name: String
        let email: String
        /// Whoever opened the brand; can't be taken out.
        let main: Bool
        let you: Bool
        let allLocations: Bool
        let locationIds: [Int]
        /// Where they work, as street and city.
        let places: [String]
        let lastActiveAt: String?
    }

    struct Invite: Decodable, Sendable, Identifiable, Equatable {
        let id: Int
        let email: String
        let allLocations: Bool
        let places: [String]
        let sentAt: String
        let expired: Bool
    }

    let members: [Member]
    let invites: [Invite]
}

/// Settings → Manage team. The invited one joins on the web, by the emailed link.
@MainActor
enum TeamAPI {
    private struct InviteBody: Encodable, Sendable { let email: String; let locationIds: [Int]? }

    /// `null` stands for every location, and must be sent.
    private struct PlacesBody: Encodable, Sendable {
        let locationIds: [Int]?

        enum CodingKeys: String, CodingKey { case locationIds }

        func encode(to encoder: Encoder) throws {
            var values = encoder.container(keyedBy: CodingKeys.self)
            try values.encode(locationIds, forKey: .locationIds)
        }
    }

    private static func server(_ session: Session) throws -> APIClient {
        guard let api = session.api, session.me != nil else {
            throw APIError(status: 0, code: "preview", message: "This preview build has no server.")
        }
        return api
    }

    static func load(_ s: Session) async throws -> TeamList { try await server(s).get("house/team") }

    static func invite(_ email: String, _ places: ChosenPlaces, _ s: Session) async throws -> TeamList {
        try await server(s).post("house/team/invites", InviteBody(email: email, locationIds: places.asked))
    }

    static func sendAgain(_ invite: Int, _ s: Session) async throws -> TeamList {
        try await server(s).post("house/team/invites/\(invite)/resend", Empty())
    }

    static func withdraw(_ invite: Int, _ s: Session) async throws -> TeamList {
        try await server(s).delete("house/team/invites/\(invite)")
    }

    static func assign(_ member: Int, _ places: ChosenPlaces, _ s: Session) async throws -> TeamList {
        try await server(s).patch("house/team/\(member)", PlacesBody(locationIds: places.asked))
    }

    static func remove(_ member: Int, _ s: Session) async throws -> TeamList {
        try await server(s).delete("house/team/\(member)")
    }
}

extension ChosenPlaces {
    /// What the server takes: nothing stands for every location.
    var asked: [Int]? { all ? nil : ids.sorted() }

    init(of member: TeamList.Member) {
        self.init(all: member.allLocations, ids: Set(member.locationIds))
    }
}
