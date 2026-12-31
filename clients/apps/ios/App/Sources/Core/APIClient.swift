import DesignSystem
import Foundation

/// A refused or failed request. `code` is the API's error code
/// (`{error: {code, message}}`), or one of ours for network trouble.
struct APIError: Error, LocalizedError, Sendable, Equatable {
    let status: Int
    let code: String
    let message: String
    /// What some refusals say besides: the booking in the way, or why not yet.
    var context: Context? = nil

    struct Context: Decodable, Sendable, Equatable {
        let code: String?
        let why: String?
        /// `other_brand`: whose this is, of the brands they work for.
        var brand: String? = nil
    }

    var errorDescription: String? { message }

    /// The token is missing, expired or revoked: sign in again.
    var isUnauthenticated: Bool { status == 401 }

    /// No answer at all (offline, server down, timeout).
    var isOffline: Bool { status == 0 }

    /// Neither the server nor what stands before it can say anything just now.
    /// Our team has closed the club for a moment (Admin → Settings).
    var isClosed: Bool { code == "closed" }
    var isSilence: Bool { code == "offline" || [502, 503, 504].contains(status) }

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
        guard LastAnswers.keeps(path) else { return try await send("GET", path, body: Optional<Empty>.none, as: type) }
        // With something to show meanwhile nobody waits half a minute for a bad connection.
        let last = LastAnswers.read(path)
        do {
            let answer = try await perform(authorized(url(path), method: "GET", timeout: last == nil ? 30 : 10))
            let value = try decode(answer, as: type, from: path)
            LastAnswers.keep(answer.data, for: path)
            return value
        } catch let error as APIError where error.isSilence && !error.isClosed {
            guard let last, let value = try? Self.decoder.decode(T.self, from: last) else { throw error }
            return value
        }
    }

    /// What this page showed last, at once: My Card doesn't wait for the server.
    func last<T: Decodable & Sendable>(_ path: String, as type: T.Type = T.self) -> T? {
        LastAnswers.read(path).flatMap { try? Self.decoder.decode(T.self, from: $0) }
    }

    /// Whether the server answers: `Connection` hears it either way.
    func knock() async {
        _ = try? await perform(authorized(url("health"), method: "GET", timeout: 10))
    }

    func post<T: Decodable & Sendable>(_ path: String, _ body: some Encodable & Sendable, as type: T.Type = T.self) async throws -> T {
        try await send("POST", path, body: body, as: type)
    }

    func patch<T: Decodable & Sendable>(_ path: String, _ body: some Encodable & Sendable, as type: T.Type = T.self) async throws -> T {
        try await send("PATCH", path, body: body, as: type)
    }

    func put<T: Decodable & Sendable>(_ path: String, _ body: some Encodable & Sendable, as type: T.Type = T.self) async throws -> T {
        try await send("PUT", path, body: body, as: type)
    }

    func delete<T: Decodable & Sendable>(_ path: String, as type: T.Type = T.self) async throws -> T {
        try await send("DELETE", path, body: Optional<Empty>.none, as: type)
    }

    func send<T: Decodable & Sendable, B: Encodable & Sendable>(_ method: String, _ path: String, body: B?, as type: T.Type, timeout: TimeInterval = 30) async throws -> T {
        var request = authorized(url(path), method: method, timeout: timeout)
        if let body {
            request.setValue("application/json", forHTTPHeaderField: "Content-Type")
            request.httpBody = try Self.encoder.encode(body)
        }
        return try await decode(perform(request), as: type, from: path)
    }

    /// A file part of a multipart upload (a chat photo or document).
    struct FilePart: Sendable {
        let field: String
        let name: String
        let mime: String
        let data: Data
    }

    /// `multipart/form-data`: plain fields, a file, and what belongs to it.
    func upload<T: Decodable & Sendable>(_ path: String, fields: [String: String], file: FilePart?, more: [FilePart] = [], as type: T.Type = T.self) async throws -> T {
        let boundary = "Boundary-\(UUID().uuidString)"
        var request = authorized(url(path), method: "POST", timeout: 120)
        request.setValue("multipart/form-data; boundary=\(boundary)", forHTTPHeaderField: "Content-Type")
        var body = Data()
        func add(_ text: String) { body.append(Data(text.utf8)) }
        for (key, value) in fields.sorted(by: { $0.key < $1.key }) {
            add("--\(boundary)\r\nContent-Disposition: form-data; name=\"\(key)\"\r\n\r\n\(value)\r\n")
        }
        for file in [file].compactMap({ $0 }) + more {
            let safe = file.name.replacingOccurrences(of: "\"", with: "")
            add("--\(boundary)\r\nContent-Disposition: form-data; name=\"\(file.field)\"; filename=\"\(safe)\"\r\nContent-Type: \(file.mime)\r\n\r\n")
            body.append(file.data)
            add("\r\n")
        }
        add("--\(boundary)--\r\n")
        request.httpBody = body
        return try await decode(perform(request), as: type, from: path)
    }

    /// Raw bytes from a path on the site (`/api/v1/messages/5/attachment`):
    /// private chat photos and files, which need the bearer token.
    func data(sitePath: String) async throws -> Data {
        try await file(sitePath: sitePath).data
    }

    /// The same with the name the server gives it (the member's own data as a ZIP).
    func file(sitePath: String, timeout: TimeInterval = 60) async throws -> (data: Data, name: String?) {
        let trimmed = sitePath.hasPrefix("/") ? String(sitePath.dropFirst()) : sitePath
        let target = URL(string: trimmed, relativeTo: baseURL.absoluteString.hasSuffix("/") ? baseURL : baseURL.appending(path: ""))?.absoluteURL
            ?? baseURL.appending(path: trimmed)
        let answer = try await perform(authorized(target, method: "GET", timeout: timeout))
        return (answer.data, answer.name)
    }

    private func authorized(_ target: URL, method: String, timeout: TimeInterval) -> URLRequest {
        var request = URLRequest(url: target)
        request.httpMethod = method
        request.timeoutInterval = timeout
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        // The server tells builds apart by it (AppVersion): an older one has no page for some answers.
        request.setValue(AppConfig.version, forHTTPHeaderField: "X-App-Version")
        if let token = tokens.read() {
            request.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization")
        }
        // Until somebody is logged in, and for an account that never chose.
        request.setValue(Languages.chosen, forHTTPHeaderField: Languages.header)
        if let brand = ShownBrand.code {
            request.setValue(brand, forHTTPHeaderField: "X-Brand")
        }
        return request
    }

    private struct Answer {
        let data: Data
        let status: Int
        let name: String?
    }

    private func perform(_ request: URLRequest) async throws -> Answer {
        if LaunchOptions.loading != nil { try await Task.sleep(for: .seconds(3600)) }
        let data: Data
        let response: URLResponse
        do {
            (data, response) = try await URLSession.shared.data(for: request)
        } catch is CancellationError {
            throw CancellationError()
        } catch let error as URLError where error.code == .cancelled {
            throw CancellationError()
        } catch {
            Connection.silence()
            throw APIError.offline(tr("The server could not be reached. Check your connection and try again."))
        }
        let status = (response as? HTTPURLResponse)?.statusCode ?? 0
        if let stamp = (response as? HTTPURLResponse)?.value(forHTTPHeaderField: Languages.stampHeader) { Languages.heard(stamp, self) }
        if (200..<300).contains(status) {
            Connection.answered()
            return Answer(data: data, status: status, name: response.suggestedFilename)
        }
        let refused = Self.error(status: status, data: data)
        if refused.isClosed {
            Connection.closed()
        } else if [502, 503, 504].contains(status) {
            Connection.silence()
        } else {
            Connection.answered()
        }
        throw refused
    }

    private func decode<T: Decodable>(_ result: Answer, as type: T.Type, from path: String) throws -> T {
        do {
            return try Self.decoder.decode(T.self, from: result.data.isEmpty ? Data("{}".utf8) : result.data)
        } catch {
            ErrorReports.shared.unreadable(path.split(separator: "?").first.map(String.init), error)
            throw APIError(status: result.status, code: "bad_response", message: tr("Something went wrong. Please try again."))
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
            struct Inner: Decodable {
                let code: String?
                let message: String?
                let context: APIError.Context?

                enum CodingKeys: String, CodingKey { case code, message, context }

                /// Each part for itself: a context of another shape must not cost the message.
                init(from decoder: Decoder) throws {
                    let values = try decoder.container(keyedBy: CodingKeys.self)
                    code = try? values.decode(String.self, forKey: .code)
                    message = try? values.decode(String.self, forKey: .message)
                    context = try? values.decode(APIError.Context.self, forKey: .context)
                }
            }
            let error: Inner?
            let message: String?
        }
        let envelope = try? decoder.decode(Envelope.self, from: data)
        let code = envelope?.error?.code ?? (status == 401 ? "unauthenticated" : status == 422 ? "invalid" : "http_\(status)")
        let message = envelope?.error?.message ?? envelope?.message ?? fallbackMessage(status)
        return APIError(status: status, code: code, message: message, context: envelope?.error?.context)
    }

    private static func fallbackMessage(_ status: Int) -> String {
        switch status {
        case 401: return tr("Please log in.")
        case 403: return tr("You cannot do that.")
        case 429: return tr("Too many attempts. Wait a minute and try again.")
        default: return tr("Something went wrong. Please try again.")
        }
    }
}
