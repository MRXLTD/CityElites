import Foundation
import Observation

/// A text as it stands in the code. It is known by its English with `{1}`, `{2}` in place of
/// what is filled in, on the server too (`words:collect` reads every `tr("…")` from the code).
public struct Phrase: ExpressibleByStringInterpolation, Sendable {
    public let id: String
    let filled: [String]

    public init(stringLiteral value: String) {
        id = value
        filled = []
    }

    public init(stringInterpolation: StringInterpolation) {
        id = stringInterpolation.id
        filled = stringInterpolation.filled
    }

    public struct StringInterpolation: StringInterpolationProtocol, Sendable {
        var id = ""
        var filled: [String] = []

        public init(literalCapacity: Int, interpolationCount: Int) {
            id.reserveCapacity(literalCapacity + interpolationCount * 3)
        }

        public mutating func appendLiteral(_ literal: String) { id += literal }

        public mutating func appendInterpolation(_ value: String) {
            filled.append(value)
            id += "{\(filled.count)}"
        }

        public mutating func appendInterpolation(_ value: Int) { appendInterpolation(String(value)) }
        public mutating func appendInterpolation(_ value: Substring) { appendInterpolation(String(value)) }
    }
}

/// Every text the app says (user decision 2026-12-30): as an admin wrote it, in the member's
/// language, else as it stands here. `{app}` is the app's name.
public func tr(_ phrase: Phrase) -> String { Words.shared.say(phrase) }

/// A name out of the tokens (a finish, an accent), which the server knows as well.
public func tr(name: String) -> String { tr(Phrase(stringLiteral: name)) }

/// The texts written in Admin → Texts, kept on the phone: they are there at the next start,
/// with or without internet. Read from anywhere; a view that says one is drawn anew when they change.
public final class Words: Observable, @unchecked Sendable {
    public static let shared = Words()

    /// What the server sends (`GET /words/{language}`).
    public struct Edition: Codable, Sendable {
        public var language: String
        public var version: Int
        public var texts: [String: String]

        public init(language: String, version: Int, texts: [String: String]) {
            self.language = language
            self.version = version
            self.texts = texts
        }

        /// As answers name it in `X-Words`: "lv.3".
        public var stamp: String { "\(language).\(version)" }
    }

    private let registrar = ObservationRegistrar()
    private let lock = NSLock()
    private var held: Edition
    private var name = ""
    private let file: URL?

    private init() {
        let folder = try? FileManager.default.url(for: .applicationSupportDirectory, in: .userDomainMask, appropriateFor: nil, create: true)
        file = folder?.appending(path: "words.json")
        let kept = file.flatMap { try? Data(contentsOf: $0) }
        held = kept.flatMap { try? JSONDecoder().decode(Edition.self, from: $0) } ?? Edition(language: "en", version: 0, texts: [:])
    }

    public var edition: Edition {
        registrar.access(self, keyPath: \.edition)
        return lock.withLock { held }
    }

    /// The same for whoever draws nothing.
    public var kept: Edition { lock.withLock { held } }

    /// The app's name, for `{app}`: said once at the start.
    public func call(_ name: String) { lock.withLock { self.name = name } }

    public func keep(_ edition: Edition) {
        registrar.withMutation(of: self, keyPath: \.edition) { lock.withLock { held = edition } }
        if let file, let data = try? JSONEncoder().encode(edition) { try? data.write(to: file, options: .atomic) }
    }

    func say(_ phrase: Phrase) -> String {
        registrar.access(self, keyPath: \.edition)
        let (text, app) = lock.withLock { (held.texts[phrase.id] ?? phrase.id, name) }
        return Self.fill(text, phrase.filled, app: app)
    }

    /// In one go from left to right, so that what is filled in is never read as a place itself.
    static func fill(_ text: String, _ values: [String], app: String) -> String {
        guard text.utf8.contains(UInt8(ascii: "{")) else { return text }
        var out = ""
        var rest = text[...]
        while let open = rest.firstIndex(of: "{") {
            out += rest[..<open]
            guard let close = rest[open...].firstIndex(of: "}") else {
                out += rest[open...]
                return out
            }
            let place = rest[rest.index(after: open)..<close]
            if place == "app" {
                out += app
            } else if let n = Int(place), values.indices.contains(n - 1) {
                out += values[n - 1]
            } else {
                out += rest[open...close]
            }
            rest = rest[rest.index(after: close)...]
        }
        return out + rest
    }
}
