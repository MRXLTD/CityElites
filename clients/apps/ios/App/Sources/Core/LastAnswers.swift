import CryptoKit
import Foundation

/// What the server answered last, page by page, for when there is no internet
/// (user decision 2026-12-25): the app reads on in it, and My Card always
/// opens. Kept in files only this app can read, never in a backup of the
/// phone, for two weeks; Log out takes everything away.
enum LastAnswers {
    private static let days: TimeInterval = 14 * 24 * 60 * 60

    private static let folder: URL? = {
        guard let base = try? FileManager.default.url(for: .applicationSupportDirectory, in: .userDomainMask, appropriateFor: nil, create: true) else { return nil }
        var folder = base.appending(path: "answers", directoryHint: .isDirectory)
        try? FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true, attributes: [.protectionKey: FileProtectionType.completeUntilFirstUserAuthentication])
        var values = URLResourceValues()
        values.isExcludedFromBackup = true
        try? folder.setResourceValues(values)
        return folder
    }()

    /// Searches, a scan and the devices are not worth it or nobody's business; of a
    /// conversation only its first page is, not the news since.
    static func keeps(_ path: String) -> Bool {
        let route = path.split(separator: "?").first.map(String.init) ?? path
        if route.contains("search") || route.contains("/scan/") || route.hasSuffix("sign-ins") || route.hasSuffix("/older") { return false }
        if route.hasSuffix("/thread") || route.hasPrefix("support/tickets/") { return path.contains("after=0&") || path.hasSuffix("after=0") }
        return true
    }

    static func keep(_ data: Data, for path: String) {
        guard let file = file(path) else { return }
        try? data.write(to: file, options: [.atomic, .completeFileProtectionUntilFirstUserAuthentication])
    }

    static func read(_ path: String) -> Data? {
        guard keeps(path), let file = file(path),
              let changed = try? file.resourceValues(forKeys: [.contentModificationDateKey]).contentModificationDate,
              Date().timeIntervalSince(changed) < days
        else { return nil }
        return try? Data(contentsOf: file)
    }

    /// Nobody is signed in here any more: nothing of theirs stays.
    static func clear() {
        guard let folder else { return }
        for file in (try? FileManager.default.contentsOfDirectory(at: folder, includingPropertiesForKeys: nil)) ?? [] {
            try? FileManager.default.removeItem(at: file)
        }
        URLCache.shared.removeAllCachedResponses()
    }

    /// On launch: what nobody has opened for two weeks.
    static func tidy() {
        guard let folder else { return }
        for file in (try? FileManager.default.contentsOfDirectory(at: folder, includingPropertiesForKeys: [.contentModificationDateKey])) ?? [] {
            let changed = (try? file.resourceValues(forKeys: [.contentModificationDateKey]).contentModificationDate) ?? .distantPast
            if Date().timeIntervalSince(changed) >= days { try? FileManager.default.removeItem(at: file) }
        }
    }

    /// One file for each page of each brand, and of each version of the app:
    /// another one may read another shape.
    private static func file(_ path: String) -> URL? {
        // A conversation's first question carries a version that says nothing then.
        let route = path.replacingOccurrences(of: "&version=", with: "")
        let key = Data("\(AppConfig.version)|\(ShownBrand.code ?? "")|\(route)".utf8)
        let name = SHA256.hash(data: key).map { String(format: "%02x", $0) }.joined()
        return folder?.appending(path: name, directoryHint: .notDirectory)
    }
}
