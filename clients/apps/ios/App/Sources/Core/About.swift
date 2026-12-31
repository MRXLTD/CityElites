import DesignSystem
import Foundation

/// `GET /account/about`: the line under the name and the About page, with what can be
/// chosen for it (user decision 2026-12-26). The server has the words.
struct AboutData: Decodable, Sendable {
    struct Answer: Decodable, Sendable, Identifiable {
        let key: String
        let question: String
        let answer: String
        var id: String { key }
    }

    struct Detail: Decodable, Sendable, Identifiable {
        let key: String
        let label: String
        let value: String
        var id: String { key }
    }

    /// 1 is Monday; closed without times.
    struct Day: Codable, Sendable, Hashable, Identifiable {
        let day: Int
        var opens: String?
        var closes: String?
        var id: Int { day }
    }

    struct Link: Codable, Sendable, Equatable {
        var name: String?
        var url: String
    }

    struct Question: Decodable, Sendable, Identifiable {
        let key: String
        let question: String
        var id: String { key }
    }

    struct Choice: Decodable, Sendable, Identifiable {
        let key: String
        let label: String
        let example: String
        var id: String { key }
    }

    let intro: String?
    let answers: [Answer]
    let details: [Detail]
    let hours: [Day]?
    let links: [Link]
    let more: String?
    let questions: [Question]
    let choices: [Choice]
    /// Brands have opening hours.
    let hasHours: Bool
    let maxIntro: Int
    let maxAnswers: Int
    let maxAnswer: Int
    let maxDetail: Int
    let maxLinks: Int
    let maxMore: Int
    /// Brands: what they and their staff speak, chosen from a list (user decision 2026-12-30).
    var languages: [String]? = nil
    var languageChoices: [AccountData.Language]? = nil
    var maxLanguages: Int? = nil
}

/// `PUT /account/about`: only the parts given are replaced.
struct AboutPatch: Encodable, Sendable {
    struct Answer: Encodable, Sendable { let key: String; let answer: String }
    struct Detail: Encodable, Sendable { let key: String; let value: String }

    var intro: String?
    var answers: [Answer]?
    var details: [Detail]?
    var hours: [AboutData.Day]?
    /// Takes the opening hours away: `hours: null`.
    var clearsHours = false
    var links: [AboutData.Link]?
    var more: String?
    var languages: [String]?

    private enum CodingKeys: String, CodingKey { case intro, answers, details, hours, links, more, languages }

    func encode(to encoder: Encoder) throws {
        var values = encoder.container(keyedBy: CodingKeys.self)
        try values.encodeIfPresent(intro, forKey: .intro)
        try values.encodeIfPresent(answers, forKey: .answers)
        try values.encodeIfPresent(details, forKey: .details)
        if clearsHours { try values.encodeNil(forKey: .hours) } else { try values.encodeIfPresent(hours, forKey: .hours) }
        try values.encodeIfPresent(links, forKey: .links)
        try values.encodeIfPresent(more, forKey: .more)
        try values.encodeIfPresent(languages, forKey: .languages)
    }
}

@MainActor
enum AboutAPI {
    static func load(_ session: Session) async throws -> AboutData {
        guard let api = session.api, session.me != nil else { return Sample.about }
        return try await api.get("account/about")
    }

    static func save(_ patch: AboutPatch, _ session: Session) async throws -> AboutData {
        try await AccountAPI.server(session).put("account/about", patch)
    }
}

/// What each fact on an About page looks like (the web's `aboutIcon()`).
enum AboutLook {
    static func symbol(_ key: String) -> String {
        switch key {
        case "languages": return "globe"
        case "formats", "filming": return "camera"
        case "equipment": return "slider.horizontal.3"
        case "days": return "calendar"
        case "travel": return "airplane"
        case "way": return "mappin.and.ellipse"
        case "ready", "hours": return "clock"
        case "company", "good_for": return "person.2"
        case "dress": return "tshirt"
        case "parking": return "car"
        case "prices": return "creditcard"
        case "family": return "pawprint"
        case "links": return "link"
        default: return "star"
        }
    }

    static func day(_ number: Int) -> String {
        let names = [tr("Monday"), tr("Tuesday"), tr("Wednesday"), tr("Thursday"), tr("Friday"), tr("Saturday"), tr("Sunday")]
        return names.indices.contains(number - 1) ? names[number - 1] : ""
    }
}

extension Sample {
    static var about: AboutData {
        let json = """
        {"intro": "Seafood, slow mornings and golden light.",
         "answers": [{"key": "make_best", "question": "What I make best", "answer": "Short films that smell of dinner."},
                     {"key": "ask_me", "question": "Ask me about", "answer": "The best sardines north of Lisbon."}],
         "details": [{"key": "languages", "label": "Languages", "value": "English, Latvian"}, {"key": "ready", "label": "Ready within", "value": "3 days after the visit"}],
         "hours": null, "links": [{"name": "My portfolio", "url": "https://example.com"}], "more": "Based in Rīga, often by the sea.",
         "questions": [{"key": "make_best", "question": "What I make best"}, {"key": "ask_me", "question": "Ask me about"}, {"key": "wish_list", "question": "On my wish list"}],
         "choices": [{"key": "languages", "label": "Languages", "example": "English, Latvian"}, {"key": "formats", "label": "What I make", "example": "Reels, photos, live sets"}, {"key": "ready", "label": "Ready within", "example": "3 days after the visit"}],
         "has_hours": false, "max_intro": 100, "max_answers": 3, "max_answer": 150, "max_detail": 120, "max_links": 5, "max_more": 300}
        """
        return try! APIClient.decoder.decode(AboutData.self, from: Data(json.utf8))
    }
}
