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
public func tr(_ phrase: Phrase) -> String { Words.shared.say(phrase, number: nil) }

/// Words that stand beside a number of their own: "3" and "Upcoming". Many languages say them
/// otherwise with 1 than with 3 (user decision 2026-12-31).
public func tr(_ phrase: Phrase, count: Int) -> String { Words.shared.say(phrase, number: count) }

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
        /// The form each number from 0 to 199 takes, one letter each; nil from an older server.
        public var plural: String?

        public init(language: String, version: Int, texts: [String: String], plural: String? = nil) {
            self.language = language
            self.version = version
            self.texts = texts
            self.plural = plural
        }

        /// As the admin wrote it, in the form the number needs; nil for the text of the code.
        func text(_ id: String, number: Int?) -> String? {
            if let number, let form = form(number), let own = texts["~\(form)~\(id)"] { return own }
            return texts[id]
        }

        private func form(_ number: Int) -> String? {
            guard number >= 0, let letters = plural?.utf8, letters.count == 200 else { return nil }
            let at: Int = number < 200 ? number : 100 + number % 100
            switch letters[letters.index(letters.startIndex, offsetBy: at)] {
            case UInt8(ascii: "z"): return "zero"
            case UInt8(ascii: "o"): return "one"
            case UInt8(ascii: "t"): return "two"
            case UInt8(ascii: "f"): return "few"
            case UInt8(ascii: "m"): return "many"
            default: return nil
            }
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

    func say(_ phrase: Phrase, number: Int?) -> String {
        registrar.access(self, keyPath: \.edition)
        let decides: Int? = number ?? phrase.filled.lazy.compactMap(Self.whole).first
        let (text, app) = lock.withLock { (held.text(phrase.id, number: decides) ?? phrase.id, name) }
        return Self.fill(text, phrase.filled, app: app)
    }

    /// "3" and "1,200" are whole numbers, "129K" and "4.9" are not.
    static func whole(_ value: String) -> Int? {
        let parts: [Substring] = value.split(omittingEmptySubsequences: false) { " ,.\u{00A0}\u{202F}".contains($0) }
        guard let first = parts.first, !first.isEmpty, first.count <= (parts.count == 1 ? 9 : 3), parts.count <= 3 else { return nil }
        guard parts.dropFirst().allSatisfy({ $0.count == 3 }), parts.allSatisfy({ $0.utf8.allSatisfy { (48...57).contains($0) } }) else { return nil }
        return Int(parts.joined())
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
