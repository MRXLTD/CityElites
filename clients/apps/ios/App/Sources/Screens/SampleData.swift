import DesignSystem
import Foundation

/// Stand-in content for the skeleton, so each screen shows its real layout.
/// Replaced by the API (`/api/v1`) screen by screen.
enum Sample {
    static let member = "Leo Marin"
    static let handle = "leomarin"
    static let cardNumber = "7272 3364"

    /// The preview's member card (`GET /me/card` in a signed-in build), at
    /// the status `-screenshot.status` names (Insider by default).
    static var card: MemberCardData {
        let status = LaunchOptions.sampleStatus
        let rank = Tokens.cardStatuses.firstIndex(of: status) ?? 0
        let open = Tokens.cardStatuses.prefix(rank + 1)
        let finishes = Tokens.cardFinishes.filter { open.contains($0.status) }.map(\.name)
        let shimmers = Array(Tokens.cardShimmers.prefix(rank + 1))
        let picks = ["member": ("standard", "matte"), "insider": ("glacier", "sheen"), "club": ("sapphire", "holo"), "city_elite": ("black", "sheen")]
        let pick = picks[status] ?? ("standard", "matte")
        let label = ["member": "Member", "insider": "Insider", "club": "Club", "city_elite": "Elite"][status] ?? "Member"
        let badgeLabel = ["insider": "Insider", "club": "Club", "city_elite": "City Elite"][status]
        return MemberCardData(
            code: "MLEOM", number: "72723364", name: member, handle: handle, imageUrl: nil,
            memberSince: "2026-12-01T09:00:00Z", tier: status, tierLabel: label,
            badge: badgeLabel.map { .init(tier: status, label: $0) }, completed: 12,
            finish: LaunchOptions.sampleFinish ?? pick.0, shimmer: LaunchOptions.sampleShimmer ?? pick.1, unlocked: .init(finishes: finishes, shimmers: shimmers),
            url: "https://example.com/MLEOM",
            earlyAccess: [.init(status: "insider", label: "Insider", hours: 6), .init(status: "club", label: "Club", hours: 12),
                          .init(status: "city_elite", label: "City Elite", hours: 24)]
        )
    }

    /// Two trips ahead: one within a month, one that crosses into the next.
    static let trips: [Trip] = {
        func day(_ days: Int) -> String {
            let date = Calendar.current.date(byAdding: .day, value: days, to: Date()) ?? Date()
            let parts = Calendar.current.dateComponents([.year, .month, .day], from: date)
            return String(format: "%04d-%02d-%02d", parts.year ?? 2027, parts.month ?? 1, parts.day ?? 1)
        }
        return [
            Trip(id: 1, cityId: 3, city: "Lisbon", country: "Portugal", lat: 38.7223, lng: -9.1393, startsOn: day(20), endsOn: day(24)),
            Trip(id: 2, cityId: 4, city: "Copenhagen", country: "Denmark", lat: 55.6761, lng: 12.5683, startsOn: day(58), endsOn: day(61)),
        ]
    }()

    // MARK: - Bookings (the same JSON the API sends, so previews use the real screens)

    static func bookings(_ scope: String) -> [Booking] {
        switch scope {
        case "upcoming": return allBookings.filter { ["confirmed"].contains($0.status) }
        case "requests": return allBookings.filter { ["requested", "waitlisted"].contains($0.status) }
        case "delivery": return allBookings.filter { ["checked_in", "delivered"].contains($0.status) }
        case "past": return allBookings.filter { ["completed", "declined", "cancelled", "expired", "no_show"].contains($0.status) }
        default: return allBookings
        }
    }

    static var bookingCounts: BookingCounts {
        BookingCounts(requests: bookings("requests").count, today: 1, upcoming: bookings("upcoming").count, delivery: bookings("delivery").count, toApprove: nil)
    }

    static let allBookings: [Booking] = {
        let now = Date()
        func at(days: Int, hour: Int, minute: Int = 0) -> String {
            var calendar = Calendar.current
            calendar.timeZone = .current
            let day = calendar.date(byAdding: .day, value: days, to: now) ?? now
            let date = calendar.date(bySettingHour: hour, minute: minute, second: 0, of: day) ?? day
            return date.formatted(.iso8601)
        }
        func booking(_ id: Int, _ code: String, _ status: String, _ title: String, _ brand: String, _ username: String,
                     slot: String, anyTime: Bool = false, actions: [String], extra: String = "", calendar: String = "null") -> String {
            let actionList = actions.map { "\"\($0)\"" }.joined(separator: ", ")
            return """
            {"id": \(id), "code": "\(code)", "status": "\(status)", "initiated_by": "influencer", "my_role": "influencer",
             "party_size": 2, "intro_note": null,
             "offer": {"id": \(id), "code": "E\(code.dropFirst())", "title": "\(title)", "collaboration_type": "review", "reward_types": ["experience"], "cover_url": null,
                       "images": [], "description": "An evening at \(brand) with the team, for you and a guest.", "brief": null,
                       "rewards": [{"type": "experience", "details": "\(title) for two, with drinks."}],
                       "deliver_days": 14, "content_reuse": "own"},
             "brand": {"id": \(id), "name": "\(brand)", "username": "\(username)", "image_url": null},
             "creator": {"id": 1, "name": "\(Sample.member)", "handle": "\(Sample.handle)", "image_url": null, "followers": 48200, "platforms": ["instagram"], "badge": null},
             "slot": {"id": \(id), "starts_at": "\(slot)", "any_time": \(anyTime)},
             "location": {"id": \(id), "address": "Kalēju iela 10, Rīga", "lat": 56.9469, "lng": 24.1059},
             "confirmed_at": null, "checked_in_at": null, "delivered_at": null, "completed_at": null,
             "delivery": null, "content_approval": false, "changes": null,
             "rating": {"mine": null, "theirs": null, "revealed": false, "closes_at": "\(at(days: 9, hour: 12))"},
             "reschedule": null, "reschedule_options": [],
             "available_actions": [\(actionList)],
             "calendar": \(calendar),
             "events": [{"type": "requested", "at": "\(at(days: -6, hour: 11, minute: 20))", "to_status": "requested", "mine": true, "starts_at": null, "any_time": false, "note": null}\(extra)],
             "created_at": "\(at(days: -6, hour: 11, minute: 20))"}
            """
        }
        let confirmedEvent = #", {"type": "confirmed", "at": "\#(at(days: -5, hour: 9, minute: 5))", "to_status": "confirmed", "mine": false, "starts_at": null, "any_time": false, "note": null}"#
        let items = [
            booking(1, "CSPAM", "confirmed", "Spa morning", "Harbour Baths", "harbour-baths",
                    slot: at(days: 0, hour: 10), actions: ["pass", "cancel"], extra: confirmedEvent,
                    calendar: #"{"title": "Spa morning", "starts_at": "\#(at(days: 0, hour: 10))", "ends_at": "\#(at(days: 0, hour: 12))", "all_day": false, "place": "Kalēju iela 10, Rīga", "note": "", "url": "https://example.com", "file": "https://example.com", "google": "https://example.com", "outlook": "https://example.com"}"#),
            booking(2, "CWINE", "confirmed", "Tasting menu for two", "Old Town Wine Room", "old-town-wine-room",
                    slot: at(days: 2, hour: 19, minute: 30), actions: ["reschedule", "cancel"], extra: confirmedEvent),
            booking(3, "CCHEF", "requested", "Chef’s table", "Kalnciema Kitchen", "kalnciema-kitchen",
                    slot: at(days: 22, hour: 20), actions: ["cancel"]),
            booking(4, "CLINE", "checked_in", "Autumn collection shoot", "Linen Atelier", "linen-atelier",
                    slot: at(days: -1, hour: 14), actions: ["deliver"], extra: confirmedEvent),
            booking(5, "CBRUN", "completed", "Sunday brunch", "Harbour Kitchen", "harbour-kitchen",
                    slot: at(days: -12, hour: 11), actions: ["rate"], extra: confirmedEvent),
        ]
        let json = "[" + items.joined(separator: ",") + "]"
        return (try? APIClient.decoder.decode([Booking].self, from: Data(json.utf8))) ?? []
    }()


    // MARK: - Invitations (API-shaped JSON, like the bookings)

    static let allInvitations: [Invitation] = {
        let now = Date()
        func at(days: Int, hour: Int) -> String {
            let day = Calendar.current.date(byAdding: .day, value: days, to: now) ?? now
            return (Calendar.current.date(bySettingHour: hour, minute: 0, second: 0, of: day) ?? day).formatted(.iso8601)
        }
        func item(_ id: Int, _ code: String, _ title: String, _ brand: String, _ username: String, rewards: String,
                  lat: Double, lng: Double, city: String, niches: [String], created: Int, eligible: Bool = true,
                  minFollowers: Int = 2000, guests: Int = 1, more: String = "") -> String {
            let reasons = eligible
                ? #"{"followers": {"ok": true, "need": \#(minFollowers), "have": 48200}, "niche": {"ok": true}, "platform": {"ok": true, "need": []}}"#
                : #"{"followers": {"ok": false, "need": \#(minFollowers), "have": 48200}, "niche": {"ok": true}, "platform": {"ok": true, "need": []}}"#
            return """
            {"id": \(id), "code": "\(code)", "title": "\(title)",
             "description": "An evening at \(brand), hosted by the team, for members who love to share good places.",
             "brief": null, "collaboration_type": "review", "cover_url": null, "images": [],
             "brand": {"id": \(id), "name": "\(brand)", "username": "\(username)", "badge": null, "image_url": null},
             "rewards": \(rewards), "min_followers": \(minFollowers), "platforms": ["instagram"],
             "window_start": null, "window_end": null, "guests_allowed": \(guests),
             "locations": [{"id": \(id), "address": "Kaļķu iela \(id), \(city)", "city": "\(city)", "lat": \(lat), "lng": \(lng)}],
             "niches": [\(niches.map { "\"\($0)\"" }.joined(separator: ", "))],
             "created_at": "\(at(days: -created, hour: 9))",
             "slots": [
               {"id": \(id * 10 + 1), "starts_at": "\(at(days: 3, hour: 19))", "any_time": false, "capacity": 4, "remaining": 2, "party_size_max": \(guests + 1), "instant_book": false},
               {"id": \(id * 10 + 2), "starts_at": "\(at(days: 6, hour: 23))", "any_time": true, "capacity": 4, "remaining": 0, "party_size_max": \(guests + 1), "instant_book": false},
               {"id": \(id * 10 + 3), "starts_at": "\(at(days: 10, hour: 12))", "any_time": false, "capacity": 6, "remaining": 6, "party_size_max": \(guests + 1), "instant_book": true}
             ],
             "eligibility": {"eligible": \(eligible), "may_request": \(eligible), "reasons": \(reasons)},
             "my_collaboration": null\(more)}
            """
        }
        let experience = #"[{"type": "experience", "details": "A tasting menu for two with wine pairing."}]"#
        let withGift = #"[{"type": "experience", "details": "A morning in the baths with breakfast."}, {"type": "gift_card", "details": "A 50 EUR gift card for a return visit."}]"#
        let product = #"[{"type": "product", "details": "Two pieces from the autumn collection."}]"#
        let items = [
            item(1, "ETAST", "Tasting menu for two", "Old Town Wine Room", "old-town-wine-room", rewards: experience,
                 lat: 56.9475, lng: 24.1069, city: "Rīga", niches: ["Food & Drink"], created: 2,
                 more: #", "min_status": {"status": "insider", "label": "Insider and up"}, "early": true, "extra": {"status": "club", "label": "Club and up", "guests": 1, "details": "A welcome drink at the bar.", "yours": true}"#),
            item(2, "ESPAM", "Spa morning", "Harbour Baths", "harbour-baths", rewards: withGift,
                 lat: 56.9611, lng: 24.1220, city: "Rīga", niches: ["Wellness"], created: 12),
            item(3, "ESHOT", "Autumn collection shoot", "Linen Atelier", "linen-atelier", rewards: product,
                 lat: 56.9532, lng: 24.1180, city: "Rīga", niches: ["Fashion", "Lifestyle"], created: 1),
            item(4, "ECHEF", "Chef’s table", "Kalnciema Kitchen", "kalnciema-kitchen", rewards: experience,
                 lat: 56.9440, lng: 24.0700, city: "Rīga", niches: ["Food & Drink"], created: 20, eligible: false, minFollowers: 100_000),
        ]
        let json = "[" + items.joined(separator: ",") + "]"
        do {
            return try APIClient.decoder.decode([Invitation].self, from: Data(json.utf8))
        } catch {
            print("Sample invitations:", error)
            return []
        }
    }()

    /// A preview's saved city (Discover's Near me without a server).
    static let home = Me.Home(city: "Rīga", lat: 56.9496, lng: 24.1052)

    // MARK: - Inbox (API-shaped JSON)

    static let inbox: [InboxRow] = {
        let now = Date()
        func ago(_ minutes: Int) -> String { now.addingTimeInterval(Double(-minutes * 60)).formatted(.iso8601) }
        let earlier = [
            ("Linen Atelier", "Autumn collection shoot", "The pieces are packed, thank you for the photos."),
            ("Harbour Kitchen", "Sunday brunch", "Thank you for coming, it was a pleasure."),
            ("Mežaparks Tennis", "A morning on court", "Rackets are on us. Bring shoes for clay."),
            ("Studio Nord", "Portrait session", "The light is best before eleven."),
            ("Jūrmala Dunes Hotel", "A night by the sea", "Your room looks over the pines."),
            ("Baltic Roasters", "Coffee cupping", "We start at nine sharp."),
            ("Old Mill Bakery", "Sourdough evening", "Aprons are ready."),
            ("Riga Sail Club", "Sunset sail", "Bring something warm for the way back."),
        ].enumerated().map { i, row in
            """
            , {"collaboration_id": \(10 + i), "code": "CMOR\(["A", "B", "C", "D", "E", "F", "G", "H"][i])", "status": "completed", "title": "\(row.1)",
              "other": {"name": "\(row.0)", "image_url": null}, "last_message": "\(row.2)", "last_at": "\(ago(60 * 24 * (6 + 4 * i)))", "unread": 0}
            """
        }.joined()
        let json = """
        {"data": [
         {"collaboration_id": 1, "code": "CSPAM", "status": "confirmed", "title": "Spa morning",
          "other": {"name": "Harbour Baths", "image_url": null}, "last_message": "See you this morning! Ask for Anna at the desk.", "last_at": "\(ago(18))", "unread": 2},
         {"collaboration_id": 2, "code": "CWINE", "status": "confirmed", "title": "Tasting menu for two",
          "other": {"name": "Old Town Wine Room", "image_url": null}, "last_message": "Your table by the window is set.", "last_at": "\(ago(60 * 26))", "unread": 0},
         {"collaboration_id": 3, "code": "CCHEF", "status": "requested", "title": "Chef’s table",
          "other": {"name": "Kalnciema Kitchen", "image_url": null}, "last_message": null, "last_at": "\(ago(60 * 24 * 4))", "unread": 0}
         \(earlier)
        ]}
        """
        return (try? APIClient.decoder.decode(InboxList.self, from: Data(json.utf8)).data) ?? []
    }()

    static func thread(_ code: String) -> ThreadState? {
        guard let row = inbox.first(where: { $0.code == code }) else { return nil }
        let now = Date()
        func ago(_ minutes: Int) -> String { now.addingTimeInterval(Double(-minutes * 60)).formatted(.iso8601) }
        let messages = code == "CSPAM" ? """
          {"id": 11, "mine": true, "body": "Hello! Looking forward to the morning. Is there parking nearby?", "photo_url": null, "file": null, "location": null, "edited": false, "created_at": "\(ago(60 * 30))", "changeable": false},
          {"id": 12, "mine": false, "body": "Hi Leo, welcome! There is a car park on the corner, two minutes away.", "photo_url": null, "file": null, "location": {"lat": 56.9611, "lng": 24.1220}, "edited": false, "created_at": "\(ago(60 * 29))", "changeable": false},
          {"id": 13, "mine": false, "body": null, "photo_url": null, "file": {"url": "/x", "name": "Spa menu.pdf", "mime": "application/pdf"}, "location": null, "edited": false, "created_at": "\(ago(60 * 29 - 2))", "changeable": false},
          {"id": 14, "mine": true, "body": "Perfect, thank you.", "photo_url": null, "file": null, "location": null, "edited": true, "created_at": "\(ago(60 * 28))", "changeable": false},
          {"id": 15, "mine": false, "body": "See you this morning! Ask for Anna at the desk.", "photo_url": null, "file": null, "location": null, "edited": false, "created_at": "\(ago(18))", "changeable": false}
        """ : ""
        let json = """
        {"collaboration_id": \(row.collaborationId), "code": "\(code)", "status": "\(row.status)", "title": "\(row.title)",
         "other": {"name": "\(row.other.name)", "image_url": null, "username": "brand"},
         "invitation": {"title": "\(row.title)", "image_url": null, "starts_at": null, "any_time": false, "by_brand": false},
         "can_send": \(row.status != "requested"), "lock_reason": \(row.status == "requested" ? "\"not_started\"" : "null"),
         "messages": [\(messages)], "removed_ids": [], "other_read_up_to": 14, "marker": "0",
         "events": [{"type": "requested", "at": "\(ago(60 * 24 * 6))", "mine": true, "starts_at": null, "any_time": false},
                    {"type": "confirmed", "at": "\(ago(60 * 24 * 5))", "mine": false, "starts_at": null, "any_time": false}]}
        """
        do {
            return try APIClient.decoder.decode(ThreadState.self, from: Data(json.utf8))
        } catch {
            print("Sample thread:", error)
            return nil
        }
    }

    // MARK: - Profiles

    static func profile(_ username: String) -> Profile? {
        if username == handle {
            let json = """
            {"type": "influencer", "username": "\(handle)", "code": "MLEOM", "name": "\(member)", "image_url": null,
             "bio": "Food and travel around the Baltics, one tasting menu at a time.", "place": "Rīga",
             "niches": ["Food & Drink", "Travel"],
             "socials": [{"platform": "instagram", "username": "leomarin", "followers": 48200, "proven": true}, {"platform": "tiktok", "username": "leo.marin", "followers": 12100}],
             "audience": 60300, "locations": null, "open_invitations": null,
             "standing": {"completed": 12, "label": "Member", "badge": null},
             "reply_time": "", "reply_minutes": 300, "items": [], "is_me": true, "can_invite": false}
            """
            var mine = try? APIClient.decoder.decode(Profile.self, from: Data(json.utf8))
            mine?.trips = trips
            return mine
        }
        guard let brand = allInvitations.first(where: { $0.brand.username == username })?.brand else { return nil }
        let items = allInvitations.filter { $0.brand.username == username }
            .map { #"{"id": \#($0.id), "code": "\#($0.code)", "title": "\#($0.title)", "subtitle": "\#(brand.name)", "cover_url": null, "date": ""}"# }
            .joined(separator: ",")
        let json = """
        {"type": "brand", "username": "\(username)", "code": "BXXXX", "name": "\(brand.name)", "image_url": null, "bio": null,
         "place": "Rīga", "niches": ["Food & Drink"], "socials": [], "audience": null,
         "locations": {"count": 1, "cities": ["Rīga"]}, "open_invitations": 1,
         "standing": {"completed": 7, "label": null, "badge": null},
         "reply_time": "", "reply_minutes": 42, "items": [\(items)], "is_me": false, "can_invite": false}
        """
        return try? APIClient.decoder.decode(Profile.self, from: Data(json.utf8))
    }

    // MARK: - Account

    static var account: AccountData {
        let json = """
        {"user": \(meJSON),
         "known_as": "Leo", "bio": null, "business_name": null, "contact_name": "Rui Matos", "contact_phone": "+351912345678",
         "socials": [{"platform": "instagram", "username": "leomarin", "following_count": 48200, "crawled": true, "verified_at": "2026-12-17T03:00:00Z", "proven": true, "proof": null},
                     {"platform": "tiktok", "username": "leo.marin", "following_count": 12100, "crawled": true, "verified_at": null, "proven": false, "proof": "missing"}],
         "platforms": ["instagram", "tiktok", "youtube", "facebook", "x"],
         "cities": [{"id": 1, "name": "Rīga", "country": "LV"}, {"id": 3, "name": "Lisbon", "country": "PT"}], "max_cities": 3,
         "niches": [{"id": 1, "name": "Food & Drink"}, {"id": 2, "name": "Travel"}, {"id": 3, "name": "Fashion"}, {"id": 4, "name": "Wellness"}, {"id": 5, "name": "Lifestyle"}, {"id": 6, "name": "Culture"}],
         "niche_ids": [1, 2], "max_niches": 8, "pending_email": null,
         "phone": "+37120001234", "born_on": "1996-04-12", "proof_code": "XYVAJMR", "guests_see_profile": true, "has_password": true}
        """
        return try! APIClient.decoder.decode(AccountData.self, from: Data(json.utf8))
    }

    static var me: Me { try! APIClient.decoder.decode(Me.self, from: Data(meJSON.utf8)) }

    private static var brandMe: Me {
        let json = meJSON.replacingOccurrences(of: "\"account_type\": \"influencer\"", with: "\"account_type\": \"brand\"")
        return try! APIClient.decoder.decode(Me.self, from: Data(json.utf8))
    }

    static var declined: Me {
        var me = brandMe
        me.declined = "We only take places that are open to guests."
        return me
    }

    /// Somebody still setting up, at the step the picture asks for (`-screenshot.doorStep`; `logo`: a brand's photo).
    static var newcomer: Me {
        let wanted = LaunchOptions.doorStep
        let isBrand = ["logo", "location", "contact"].contains(wanted)
        let step = SetupStep(rawValue: wanted) ?? .photo
        var me = isBrand ? brandMe : Sample.me
        me.setup = SetupStep.all(brand: isBrand).drop { $0 != step }.map(\.rawValue)
        return me
    }

    static let meJSON = """
    {"id": 1, "code": "MLEOM", "name": "\(member)", "display_name": "\(member)", "username": "\(handle)", "email": "leo@example.com",
     "account_type": "influencer", "approved": true, "theme_mode": "dark", "accent_color": "lime", "card_finish": "lime",
     "card_shimmer": "sheen", "image_url": null, "home": {"city": "Rīga", "lat": 56.9496, "lng": 24.1052},
     "notifications": [
       {"kind": "requests", "label": "Requests and answers", "hint": "A brand answers your request or invites you.", "email": true, "push": true},
       {"kind": "bookings", "label": "Changes and cancellations", "hint": "A new date, new terms, a cancellation, content and ratings.", "email": true, "push": true},
       {"kind": "reminders", "label": "Reminders", "hint": "The day before a visit, and before your content is due.", "email": true, "push": true},
       {"kind": "messages", "label": "Messages", "hint": "The email comes once, when a message has waited for an hour.", "email": false, "push": true},
       {"kind": "invitations", "label": "New invitations", "hint": "Push at most twice a day, and one email a week.", "email": true, "push": false}
     ]}
    """

    // MARK: - Activity

    static var activity: ActivityList {
        let json = """
        {"unread": 2, "data": [
          {"id": 3, "type": "v2_reschedule", "category": "New Date", "title": "Harbour Baths proposed a new date", "body": "Spa morning",
           "url": "/bookings/CSPAM", "image_url": null, "subject": {"name": "Harbour Baths", "username": "harbour-baths"}, "read": false, "created_at": "2026-12-18T08:40:00Z"},
          {"id": 2, "type": "v2_reminder", "category": "Reminder", "title": "Spa morning is tomorrow", "body": "Show your card when you arrive.",
           "url": "/bookings/CSPAM", "image_url": null, "subject": null, "read": false, "created_at": "2026-12-17T09:00:00Z"},
          {"id": 1, "type": "v2_confirmed", "category": "Accepted", "title": "Old Town Wine Room confirmed your request", "body": "Wine pairing night",
           "url": "/bookings/CWINE", "image_url": null, "subject": {"name": "Old Town Wine Room", "username": "old-town-wine-room"}, "read": true, "created_at": "2026-12-12T16:05:00Z"}
        ]}
        """
        return try! APIClient.decoder.decode(ActivityList.self, from: Data(json.utf8))
    }
}
