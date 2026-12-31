import DesignSystem
import Foundation

/// The app's texts and languages from Admin → Texts (user decision 2026-12-30), without an update
/// of the app. Every answer of the server names the language it speaks with us and how often that
/// was published (`X-Words`: "lv.3"); another one than ours is fetched. The language belongs to the
/// account, and stays on this phone when they log out.
enum Languages {
    static let header = "X-Language"
    static let stampHeader = "X-Words"
    private static let key = "language"

    static var chosen: String { UserDefaults.standard.string(forKey: key) ?? "en" }

    /// Asked for already and not there yet, or it failed a moment ago.
    @MainActor private static var asked: (stamp: String, at: Date)?

    static func heard(_ stamp: String, _ api: APIClient) {
        guard stamp != Words.shared.kept.stamp else { return }
        Task { @MainActor in
            if let asked, asked.stamp == stamp, Date().timeIntervalSince(asked.at) < 60 { return }
            asked = (stamp, Date())
            let language = stamp.split(separator: ".").first.map(String.init) ?? "en"
            await fetch(language, api)
        }
    }

    /// Whenever the app comes to the front, also while nobody is logged in.
    @MainActor static func refresh(_ api: APIClient?) {
        guard let api, LaunchOptions.loading == nil else { return }
        Task { await api.knock() }
    }

    @MainActor static func fetch(_ language: String, _ api: APIClient) async {
        guard let data = try? await api.data(sitePath: "api/v1/words/\(language)"),
              let edition = try? JSONDecoder().decode(Words.Edition.self, from: data)
        else { return }
        UserDefaults.standard.set(edition.language, forKey: key)
        if edition.stamp != Words.shared.kept.stamp { Words.shared.keep(edition) }
    }
}
