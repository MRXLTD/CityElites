import Foundation

/// A refused or failed request. `code` is the API's error code
/// (`{error: {code, message}}`), or one of ours for network trouble.
struct APIError: Error, LocalizedError, Sendable, Equatable {
    let status: Int
    let code: String
    let message: String

    var errorDescription: String? { message }

    /// The token is missing, expired or revoked: sign in again.
    var isUnauthenticated: Bool { status == 401 }

    /// No answer at all (offline, server down, timeout).
    var isOffline: Bool { status == 0 }

    static func offline(_ message: String) -> APIError {
        APIError(status: 0, code: "offline", message: message)
    }
}

/// A body-less answer such as `{status: "ok"}`.
struct Empty: Codable, Sendable {}

/// The `/api/v1` client: JSON in and out, snake_case on the wire, the bearer
/// token from the Keychain on every request.
struct APIClient: Sendable {
    let baseURL: URL
    let tokens: TokenStore

    init(baseURL: URL, tokens: TokenStore = TokenStore()) {
        self.baseURL = baseURL
        self.tokens = tokens
    }

    func get<T: Decodable & Sendable>(_ path: String, as type: T.Type = T.self) async throws -> T {
        try await send("GET", path, body: Optional<Empty>.none, as: type)
    }

    func post<T: Decodable & Sendable>(_ path: String, _ body: some Encodable & Sendable, as type: T.Type = T.self) async throws -> T {
        try await send("POST", path, body: body, as: type)
    }

    func patch<T: Decodable & Sendable>(_ path: String, _ body: some Encodable & Sendable, as type: T.Type = T.self) async throws -> T {
        try await send("PATCH", path, body: body, as: type)
    }

    func send<T: Decodable & Sendable, B: Encodable & Sendable>(_ method: String, _ path: String, body: B?, as type: T.Type) async throws -> T {
        var request = URLRequest(url: url(path))
        request.httpMethod = method
        request.timeoutInterval = 30
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        if let token = tokens.read() {
            request.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization")
        }
        if let body {
            request.setValue("application/json", forHTTPHeaderField: "Content-Type")
            request.httpBody = try Self.encoder.encode(body)
        }

        let data: Data
        let response: URLResponse
        do {
            (data, response) = try await URLSession.shared.data(for: request)
        } catch {
            throw APIError.offline("The server could not be reached. Check your connection and try again.")
        }

        let status = (response as? HTTPURLResponse)?.statusCode ?? 0
        guard (200..<300).contains(status) else {
            throw Self.error(status: status, data: data)
        }
        do {
            return try Self.decoder.decode(T.self, from: data.isEmpty ? Data("{}".utf8) : data)
        } catch {
            throw APIError(status: status, code: "bad_response", message: "Something went wrong. Please try again.")
        }
    }

    /// `path` may carry a query (`collaborations?scope=past`), kept as written.
    private func url(_ path: String) -> URL {
        let parts = path.split(separator: "?", maxSplits: 1).map(String.init)
        let route = parts.first ?? ""
        let trimmed = route.hasPrefix("/") ? String(route.dropFirst()) : route
        let base = baseURL.appending(path: "api/v1").appending(path: trimmed)
        guard parts.count == 2, var components = URLComponents(url: base, resolvingAgainstBaseURL: false) else { return base }
        components.percentEncodedQuery = parts[1]
        return components.url ?? base
    }

    // MARK: - JSON

    static let decoder: JSONDecoder = {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return decoder
    }()

    static let encoder: JSONEncoder = {
        let encoder = JSONEncoder()
        encoder.keyEncodingStrategy = .convertToSnakeCase
        return encoder
    }()

    /// `{error: {code, message}}` from the domain, or Laravel's validation
    /// answer `{message, errors}`.
    private static func error(status: Int, data: Data) -> APIError {
        struct Envelope: Decodable {
            struct Inner: Decodable { let code: String?; let message: String? }
            let error: Inner?
            let message: String?
        }
        let envelope = try? decoder.decode(Envelope.self, from: data)
        let code = envelope?.error?.code ?? (status == 401 ? "unauthenticated" : status == 422 ? "invalid" : "http_\(status)")
        let message = envelope?.error?.message ?? envelope?.message ?? fallbackMessage(status)
        return APIError(status: status, code: code, message: message)
    }

    private static func fallbackMessage(_ status: Int) -> String {
        switch status {
        case 401: return "Please log in."
        case 403: return "You cannot do that."
        case 429: return "Too many attempts. Wait a minute and try again."
        default: return "Something went wrong. Please try again."
        }
    }
}
