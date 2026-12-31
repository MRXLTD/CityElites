import DesignSystem
import Foundation

/// An invitation as it is being written or changed (the web's builder and edit page).
struct InvitationDraft: Equatable {
    static let titleMin = 5
    static let titleMax = 60

    var photos: [HouseInvitation.Photo] = []
    var title = ""
    var description = ""
    var type = "review"
    var rewards: [String: String] = ["experience": ""]
    var pieces: [Piece] = []
    var brief = ""
    var languages: [String] = []
    var days = 7
    var giftBy = "post"
    var giftDetails = ""
    var slots: [SlotDraft] = []
    var places = ChosenPlaces()
    var own: OwnPlace?
    var guests = 1
    var minStatus: String?
    var niches: [Int] = []
    var atOnce = false
    var atOnceFor: String?
    var repeats = false
    var others = false

    init() {}

    /// Everything but its dates, and an address of its own.
    init(_ i: HouseInvitation) {
        photos = i.images
        title = i.title
        description = i.description ?? ""
        type = i.collaborationType ?? "review"
        rewards = Dictionary(i.rewards.map { ($0.type, $0.details) }, uniquingKeysWith: { a, _ in a })
        pieces = (i.content ?? []).map { Piece(platform: $0.platform, format: $0.format, count: $0.count) }
        brief = i.brief ?? ""
        languages = (i.languages ?? []).map(\.code)
        days = i.deliverDays ?? 7
        giftBy = i.gift?.by ?? "post"
        giftDetails = i.gift?.details ?? ""
        places = ChosenPlaces(all: i.locationMode != "specific", ids: Set(i.locations.filter { $0.own != true }.map(\.id)))
        guests = i.guestsAllowed
        minStatus = i.minStatus
        niches = i.nicheIds ?? []
        atOnce = i.gift?.firstCome ?? i.slots.contains(where: \.instantBook)
        repeats = i.repeatAllowed ?? false
        others = i.allowIneligibleToApply
    }

    var isGift: Bool { type == "gift" }
    /// Something is made for it.
    var creates: Bool { type == "review" || type == "advertisement" }
    /// Somebody comes by: a visit, or a gift to collect.
    var isSomewhere: Bool { !isGift || giftBy == "pickup" }

    static func trimmed(_ text: String) -> String { text.trimmingCharacters(in: .whitespacesAndNewlines) }
    static func orNil(_ text: String) -> String? { trimmed(text).isEmpty ? nil : trimmed(text) }

    mutating func choose(_ new: String) {
        // A gift is rarely a dinner, and has one last day in place of dates.
        if (new == "gift") != isGift {
            rewards = new == "gift" ? ["product": ""] : ["experience": ""]
            slots = []
        }
        type = new
    }

    /// Who would fit; `near`: where, for the creators to invite.
    var reach: ReachBody { ReachBody(content: creates ? pieces : [], languages: creates ? languages : [], nicheIds: niches, minStatus: minStatus) }

    var near: [Int]? { !isSomewhere || own != nil ? [] : places.all ? nil : places.ids.sorted() }

    /// The first thing a step still needs, in words.
    func missing(step: Int, _ o: HouseOptions) -> String? {
        let min: Int = o.limits.descriptionMin
        let told: Int = Self.trimmed(brief).count
        switch step {
        case 1:
            if photos.isEmpty { return tr("Add at least 1 photo.") }
            return Self.trimmed(title).count < Self.titleMin ? tr("Give it a name.") : nil
        case 2:
            if !promisesSomething { return tr("Say what they receive.") }
            if creates, pieces.isEmpty, told < min { return tr("Choose what they create, or say what to show.") }
            if creates, told > 0, told < min { return tr("What to show needs at least \(min) characters.") }
            return isGift && giftBy == "code" && Self.trimmed(giftDetails).isEmpty ? tr("Add the code or link.") : nil
        case 3:
            if slots.isEmpty { return isGift ? tr("Choose the last day to ask for it.") : tr("Add at least 1 date.") }
            let nowhere: Bool = own == nil && (!(places.all || !places.ids.isEmpty) || o.locations.isEmpty || (isGift && o.remote))
            return isSomewhere && nowhere ? tr("Choose where.") : nil
        default:
            return nil
        }
    }

    var promisesSomething: Bool { !rewards.isEmpty && rewards.values.allSatisfy { !Self.trimmed($0).isEmpty } }

    /// The brief is either left out, beside pieces, or long enough.
    func saysWhatToCreate(_ min: Int) -> Bool {
        let told: Int = Self.trimmed(brief).count
        return told >= min || (told == 0 && !pieces.isEmpty)
    }

    func body(inviting: [String]) -> PublishBody {
        let everywhere: Bool = places.all || !isSomewhere
        let place: String? = isSomewhere ? own?.placeId : nil
        return PublishBody(
            images: photos.map(\.key), title: Self.trimmed(title), description: Self.orNil(description), brief: creates ? Self.orNil(brief) : nil,
            collaborationType: type, rewards: RewardsEditor.bodies(rewards),
            content: creates ? pieces : nil, languages: creates ? languages : nil, deliverDays: creates ? days : nil,
            giftBy: isGift ? giftBy : nil, giftDetails: isGift && giftBy != "post" ? Self.orNil(giftDetails) : nil, giftFirstCome: isGift ? atOnce : nil,
            guestsAllowed: isGift ? nil : guests, repeatAllowed: isGift ? nil : repeats,
            nicheIds: niches, minStatus: minStatus, allowIneligibleToApply: others,
            locationMode: place != nil ? nil : everywhere ? "all" : "specific", locationIds: place != nil || everywhere ? nil : places.ids.sorted(), placeId: place,
            invite: inviting.isEmpty ? nil : inviting, slots: slots.map(slot)
        )
    }

    private func slot(_ s: SlotDraft) -> SlotBody {
        var s = s
        s.instantBook = atOnce
        s.instantStatus = isGift ? nil : atOnceFor
        return s.body(party: isGift ? 1 : guests + 1)
    }
}

/// What kind of collaboration it is, in the brand's words.
enum KindText {
    static let all = ["review", "advertisement", "attendance", "gift"]

    static func label(_ type: String) -> String { InvitationText.type(type) ?? type.capitalized }

    static func hint(_ type: String) -> String {
        switch type {
        case "review": return tr("They come, and share their honest opinion")
        case "advertisement": return tr("You approve the content first")
        case "attendance": return tr("They come, nothing to post")
        default: return tr("Yours to give, no strings")
        }
    }
}
