import DesignSystem
import Foundation

/// Asking to join (user decisions 2026-12-30 and 31): a short form, much the same for creators and
/// brands, an emailed code confirms the address and opens the account, under review until our team has answered.
struct JoinOptions: Decodable, Sendable {
    struct Country: Decodable, Sendable, Identifiable {
        let code: String
        let name: String
        var id: String { code }
    }

    struct Niche: Decodable, Sendable {
        let id: Int
        let name: String
    }

    let countries: [Country]
    let languages: [AccountData.Language]
    let maxLanguages: Int
    let niches: [Niche]
    let maxNiches: Int
    let platforms: [String]
    let minPlatforms: Int
    let minPlatformsBrand: Int
}

struct JoinSocial: Codable, Sendable {
    let platform: String
    let username: String
}

/// What a creator tells us; `email` only the first time.
struct CreatorRequest: Encodable, Sendable {
    let name: String
    var email: String?
    let cityId: Int
    let bornOn: String
    let socials: [JoinSocial]
    let nicheIds: [Int]
    let languages: [String]
}

/// What a brand tells us; `email` only the first time.
struct BrandRequest: Encodable, Sendable {
    let businessName: String
    let name: String
    var email: String?
    let cityId: Int
    let socials: [JoinSocial]
}

/// `GET /me/request`: what they said the last time.
struct LastRequest: Decodable, Sendable {
    struct City: Decodable, Sendable {
        let id: Int
        let name: String
        let countryCode: String?
    }

    let name: String
    let businessName: String?
    let bornOn: String?
    let city: City?
    let socials: [JoinSocial]
    let languages: [String]
    let nicheIds: [Int]
}

@MainActor
enum JoinAPI {
    static func options(_ s: Session) async throws -> JoinOptions {
        s.api == nil ? sample : try await server(s).get("join/options")
    }

    /// Without a server the form stands there all the same, for its pictures.
    private static let sample = JoinOptions(
        countries: [JoinOptions.Country(code: "LV", name: "Latvia"), JoinOptions.Country(code: "EE", name: "Estonia")],
        languages: [], maxLanguages: 5,
        niches: ["Fashion", "Food & Drink", "Travel", "Lifestyle"].enumerated().map { JoinOptions.Niche(id: $0.offset + 1, name: $0.element) },
        maxNiches: 4, platforms: ["instagram", "tiktok", "youtube", "facebook", "x"], minPlatforms: 2, minPlatformsBrand: 1
    )

    /// The largest cities of a country, or those that begin like that.
    static func cities(_ country: String, _ q: String, _ s: Session) async -> [AccountData.City] {
        var query = URLComponents()
        query.queryItems = [URLQueryItem(name: "country", value: country), URLQueryItem(name: "q", value: q)]
        return (try? await server(s).get("join/cities?\(query.percentEncodedQuery ?? "")", as: CityResults.self).data) ?? []
    }

    static func ask(_ form: CreatorRequest, _ s: Session) async throws { _ = try await server(s).post("join", form, as: Empty.self) }
    static func ask(_ form: BrandRequest, _ s: Session) async throws { _ = try await server(s).post("join/brand", form, as: Empty.self) }
    static func last(_ s: Session) async throws -> LastRequest { try await server(s).get("me/request") }
    static func askAgain(_ form: some Encodable & Sendable, _ s: Session) async throws -> Me { try await server(s).post("me/request", form) }

    private static func server(_ s: Session) throws -> APIClient {
        guard let api = s.api else { throw APIError(status: 0, code: "preview", message: tr("This build has no server.")) }
        return api
    }
}
