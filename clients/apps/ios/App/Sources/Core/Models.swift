import Foundation

extension String? {
    /// A photo or link from the API, when there is one.
    var url: URL? { flatMap(URL.init(string:)) }
}

/// `GET /me` (UserResource): the signed-in account.
struct Me: Codable, Sendable, Equatable {
    let id: Int
    let code: String
    let name: String
    let displayName: String
    let username: String
    let email: String
    let accountType: String
    let approved: Bool
    let themeMode: String
    let accentColor: String
    let cardFinish: String
    let cardShimmer: String
    /// Play a chime when a new message arrives.
    let notificationSoundEnabled: Bool?
    let imageUrl: String?
    /// The saved home city: Discover's "Near me" when location is off.
    let home: Home?
    /// A creator's niches in their order (Discover's Eligible pills).
    var niches: [String]? = nil
    /// A City Elite creator: their photo wears the crown.
    var elite: Bool? = nil
    /// The server has Apple's key: this app can offer push.
    var iphonePush: Bool? = nil
    /// What they can be told about, each with an Email and a Push switch (App settings).
    var notifications: [Notice]? = nil
    var suspended: Bool? = nil
    /// Our team has approved them, and they have not been welcomed yet (user decision 2026-12-30).
    var welcome: Bool? = nil
    /// Logging in ended their pause, and they have not been welcomed back yet.
    var welcomeBack: Bool? = nil
    /// The steps of the first setup still to do, the next one first (user decision 2026-12-25).
    var setup: [String]? = nil
    /// All of them, in order.
    var setupSteps: [String]? = nil
    /// What they said when they asked to join, not asked again: `name`, `city`, `contact_name`.
    var setupTold: [String]? = nil
    /// A new brand looks around, but publishes and invites only once our team has approved it.
    var brandWaiting: Bool? = nil
    /// Why we did not take a brand; empty without a reason.
    var declined: String? = nil
    /// The brands this login works for, the one shown marked (user decision 2026-12-25).
    var brands: [Brand]? = nil
    /// One login may hold several brands: Me offers Your brands. Off for now (user decision 2026-12-26).
    var severalBrands: Bool? = nil
    /// They opened the brand shown, so only they pause or end its membership.
    var main: Bool? = nil
    /// What they may do for the brand shown: `owner`, `manager` or `staff` (user decision 2026-12-30).
    var access: String? = nil
    /// Declined: from when they may ask again.
    var askAgainAt: String? = nil
    /// A creator who has not said yet which languages they create in.
    var languagesMissing: Bool? = nil
    /// The language they read, and those there are, English first; one alone is no choice.
    var language: String? = nil
    var languages: [Language]? = nil

    struct Language: Codable, Sendable, Equatable, Identifiable {
        let code: String
        let name: String
        var id: String { code }
    }

    /// Discover's invitations: `list` (large cards) or `grid` (two tall ones in a row).
    var discoverView: String? = nil

    struct Brand: Codable, Sendable, Equatable, Identifiable {
        let code: String
        let name: String
        let imageUrl: String?
        let current: Bool
        /// Being reviewed, as every new brand is.
        let waiting: Bool
        let paused: Bool
        var id: String { code }
    }

    struct Notice: Codable, Sendable, Equatable, Identifiable {
        let kind: String
        let label: String
        let hint: String
        let email: Bool
        let push: Bool
        var id: String { kind }
    }

    struct Home: Codable, Sendable, Equatable {
        let city: String
        let lat: Double
        let lng: Double
    }

    var isCreator: Bool { accountType == "influencer" }
    var isBrand: Bool { accountType == "brand" }
    var imageURL: URL? { imageUrl.url }
    /// Works for a brand somebody else opened.
    var isInTeam: Bool { main == false }

    /// What they see in place of the app.
    enum Door: Sendable { case suspended, pending, declined, welcome, setup, welcomeBack }
    var door: Door? {
        if suspended == true { return .suspended }
        // Before Under review: a creator we couldn't take was never approved.
        if declined != nil { return .declined }
        if !approved { return .pending }
        if welcome == true { return .welcome }
        if setup?.isEmpty == false { return .setup }
        return welcomeBack == true ? .welcomeBack : nil
    }
}

/// `POST /auth/login` with `device_name`: the account and its bearer token.
struct LoginResponse: Decodable, Sendable {
    let user: Me
    let token: String?
}

struct LoginRequest: Encodable, Sendable {
    let email: String
    let password: String
    let deviceName: String
}

/// `POST /auth/login-code`: the app's URL scheme makes the emailed link open the app.
struct LoginCodeRequest: Encodable, Sendable {
    let email: String
    let appScheme: String?
}

/// The login's first step: without a password the code is on its way already.
struct LoginStart: Decodable, Sendable {
    let password: Bool
    let resendAfter: Int?
}

struct LoginCodeSent: Decodable, Sendable {
    let resendAfter: Int?
}

struct LoginCodeVerify: Encodable, Sendable {
    let email: String
    let code: String
    let deviceName: String
}

/// `POST /auth/activate`: the welcome email's address and the card number.
struct CardActivation: Encodable, Sendable {
    let cardNumber: String
    let deviceName: String
}

/// Which of their brands this phone shows. Its code goes along with every
/// request, so that two phones of one login never mix their brands.
enum ShownBrand {
    private static let key = "brand.shown"

    static var code: String? {
        get { UserDefaults.standard.string(forKey: key) }
        set { UserDefaults.standard.set(newValue, forKey: key) }
    }
}

struct LoginLinkVerify: Encodable, Sendable {
    let token: String
    let deviceName: String
}

/// `PATCH /me/preferences`: only the fields that changed.
struct PreferencesPatch: Encodable, Sendable {
    var themeMode: String?
    var accentColor: String?
    var cardFinish: String?
    var cardShimmer: String?
    var notificationSoundEnabled: Bool?
    var discoverView: String?
    var language: String?
    var notifications: [Notice]?

    /// One kind of notice; a channel left out stays as it is.
    struct Notice: Encodable, Sendable {
        let kind: String
        var email: Bool?
        var push: Bool?
    }
}

/// `GET /me/card`: the creator's member card.
struct MemberCardData: Decodable, Sendable, Equatable {
    struct Badge: Decodable, Sendable, Equatable {
        let tier: String
        let label: String
        /// The highest status: the only one with the crown.
        var top: Bool? = nil

        var isTop: Bool { top ?? (tier == "city_elite") }
    }

    let code: String
    /// 8 digits; shown as two blocks of four.
    let number: String
    let name: String
    let handle: String
    let imageUrl: String?
    let memberSince: String
    /// The member's status: member, insider, club or city_elite.
    let tier: String
    /// What the card prints top right: Member, Insider, Club or Elite.
    let tierLabel: String
    var isElite: Bool { tier == "city_elite" }
    let badge: Badge?
    let completed: Int
    /// What the card shows: their pick while their status allows it.
    let finish: String
    let shimmer: String
    /// What their status lets them pick.
    let unlocked: Unlocked
    /// What the QR code holds: the member's public link.
    let url: String
    /// Which statuses see new invitations before everyone else, and by how many hours.
    var earlyAccess: [Early]? = nil

    struct Early: Decodable, Sendable, Equatable {
        let status: String
        let label: String
        let hours: Int
    }

    struct Unlocked: Decodable, Sendable, Equatable {
        let finishes: [String]
        let shimmers: [String]
    }

    /// "4821 0937"
    var numberInBlocks: String {
        guard number.count == 8 else { return number }
        return "\(number.prefix(4)) \(number.suffix(4))"
    }

    /// "Aug 2026"
    var memberSinceLabel: String { BookingText.since(memberSince) }
}
