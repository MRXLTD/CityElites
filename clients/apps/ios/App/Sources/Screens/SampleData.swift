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

    // MARK: - Bookings (the same JSON the API sends, so previews use the real screens)

    static func bookings(_ scope: String) -> [Booking] {
        switch scope {
        case "upcoming": return allBookings.filter { ["confirmed"].contains($0.status) }
        case "requests": return allBookings.filter { ["requested", "waitlisted"].contains($0.status) }
        case "now": return allBookings.filter { $0.stage != nil }
        case "delivery": return allBookings.filter { ["checked_in", "delivered"].contains($0.status) }
        case "past": return allBookings.filter { ["completed", "declined", "cancelled", "expired", "no_show"].contains($0.status) }
        default: return allBookings
        }
    }

    static var bookingCounts: BookingCounts {
        BookingCounts(now: bookings("now").count, requests: bookings("requests").count, sent: 1, today: 1, upcoming: bookings("upcoming").count,
                      delivery: bookings("delivery").count, toApprove: nil, toAnswer: 0)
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
                     slot: String, stage: String? = nil, anyTime: Bool = false, actions: [String], extra: String = "", calendar: String = "null") -> String {
            let actionList = actions.map { "\"\($0)\"" }.joined(separator: ", ")
            return """
            {"id": \(id), "code": "\(code)", "status": "\(status)", "stage": \(stage.map { "\"\($0)\"" } ?? "null"), "initiated_by": "influencer", "my_role": "influencer",
             "party_size": 2, "intro_note": null,
             "offer": {"id": \(id), "code": "E\(code.dropFirst())", "title": "\(title)", "collaboration_type": "review", "reward_types": ["experience"], "cover_url": null,
                       "images": [], "description": "An evening at \(brand) with the team, for you and a guest.", "brief": null,
                       "rewards": [{"type": "experience", "details": "\(title) for two, with drinks."}],
                       "content": [{"kind": "video", "platform": "instagram", "platform_label": "Instagram", "format": "reel", "count": 1, "label": "1 Reel"}],
                       "content_summary": "1 Reel on Instagram", "languages": [{"code": "en", "name": "English"}], "deliver_days": 14},
             "brand": {"id": \(id), "name": "\(brand)", "username": "\(username)", "image_url": null},
             "creator": {"id": 1, "name": "\(Sample.member)", "handle": "\(Sample.handle)", "image_url": null, "followers": 48200, "platforms": ["instagram"], "badge": null},
             "deliver_by": "\(at(days: 13, hour: 23))", "remote": false,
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
                    slot: at(days: 0, hour: 10), stage: "happening", actions: ["pass", "cancel"], extra: confirmedEvent,
                    calendar: #"{"title": "Spa morning", "starts_at": "\#(at(days: 0, hour: 10))", "ends_at": "\#(at(days: 0, hour: 12))", "all_day": false, "place": "Kalēju iela 10, Rīga", "note": "", "url": "https://example.com", "file": "https://example.com", "google": "https://example.com", "outlook": "https://example.com"}"#),
            booking(2, "CWINE", "confirmed", "Tasting menu for two", "Old Town Wine Room", "old-town-wine-room",
                    slot: at(days: 2, hour: 19, minute: 30), actions: ["reschedule", "cancel"], extra: confirmedEvent),
            booking(3, "CCHEF", "requested", "Chef’s table", "Kalnciema Kitchen", "kalnciema-kitchen",
                    slot: at(days: 22, hour: 20), actions: ["cancel"]),
            booking(4, "CLINE", "checked_in", "Autumn collection shoot", "Linen Atelier", "linen-atelier",
                    slot: at(days: -1, hour: 14), stage: "delivery", actions: ["deliver"], extra: confirmedEvent),
            booking(5, "CBRUN", "completed", "Sunday brunch", "Harbour Kitchen", "harbour-kitchen",
                    slot: at(days: -12, hour: 11), stage: "completed", actions: ["rate"], extra: confirmedEvent),
            booking(6, "CCANC", "cancelled", "Terrace dinner", "Kalnciema Kitchen", "kalnciema-kitchen",
                    slot: at(days: -20, hour: 19), actions: []),
        ]
        let json = "[" + items.joined(separator: ",") + "]"
        return (try? APIClient.decoder.decode([Booking].self, from: Data(json.utf8))) ?? []
    }()


    // MARK: - Invitations (API-shaped JSON, like the bookings)

    static let savedBrands: [Profile.Person] = [
        Profile.Person(username: "old-town-wine-room", name: "Old Town Wine Room", imageUrl: nil, city: "Rīga", audience: nil, status: "4.9/5", elite: false),
        Profile.Person(username: "harbour-baths", name: "Harbour Baths", imageUrl: nil, city: "Rīga", audience: nil, status: "New", elite: false),
    ]

    static let allInvitations: [Invitation] = {
        let now = Date()
        func at(days: Int, hour: Int) -> String {
            let day = Calendar.current.date(byAdding: .day, value: days, to: now) ?? now
            return (Calendar.current.date(bySettingHour: hour, minute: 0, second: 0, of: day) ?? day).formatted(.iso8601)
        }
        func item(_ id: Int, _ code: String, _ title: String, _ brand: String, _ username: String, rewards: String,
                  lat: Double, lng: Double, city: String, niches: [String], created: Int, eligible: Bool = true,
                  guests: Int = 1, more: String = "") -> String {
            return """
            {"id": \(id), "code": "\(code)", "title": "\(title)",
             "description": "An evening at \(brand), hosted by the team, for members who love to share good places.",
             "brief": null, "collaboration_type": "review", "cover_url": null, "images": [],
             "brand": {"id": \(id), "name": "\(brand)", "username": "\(username)", "image_url": null},
             "rewards": \(rewards), "platforms": ["instagram"], "deliver_days": 14, "remote": false,
             "content": [{"kind": "video", "platform": "instagram", "platform_label": "Instagram", "format": "reel", "count": 1, "label": "1 Reel"}],
             "content_summary": "1 Reel on Instagram", "languages": [{"code": "en", "name": "English"}],
             "window_start": null, "window_end": null, "guests_allowed": \(guests),
             "locations": [{"id": \(id), "address": "Kaļķu iela \(id), \(city)", "city": "\(city)", "lat": \(lat), "lng": \(lng)}],
             "niches": [\(niches.map { "\"\($0)\"" }.joined(separator: ", "))],
             "created_at": "\(at(days: -created, hour: 9))",
             "slots": [
               {"id": \(id * 10 + 1), "starts_at": "\(at(days: 3, hour: 19))", "any_time": false, "capacity": 4, "remaining": 2, "party_size_max": \(guests + 1), "instant_book": false},
               {"id": \(id * 10 + 2), "starts_at": "\(at(days: 6, hour: 23))", "any_time": true, "capacity": 4, "remaining": 0, "party_size_max": \(guests + 1), "instant_book": false},
               {"id": \(id * 10 + 3), "starts_at": "\(at(days: 10, hour: 12))", "any_time": false, "capacity": 6, "remaining": 6, "party_size_max": \(guests + 1), "instant_book": true}
             ],
             "eligibility": {"eligible": \(eligible), "may_request": \(eligible)},
             "my_collaboration": null\(more)}
            """
        }
        let experience = #"[{"type": "experience", "details": "A tasting menu for two with wine pairing."}]"#
        let withGift = #"[{"type": "experience", "details": "A morning in the baths with breakfast."}, {"type": "gift_card", "details": "A 50 EUR gift card for a return visit."}]"#
        let product = #"[{"type": "product", "details": "Two pieces from the autumn collection."}]"#
        let items = [
            item(1, "ETAST", "Tasting menu for two", "Old Town Wine Room", "old-town-wine-room", rewards: experience,
                 lat: 56.9475, lng: 24.1069, city: "Rīga", niches: ["Food & Drink"], created: 2,
                 more: #", "min_status": {"status": "insider", "label": "Insider and up"}, "early": true, "early_as": "an Insider Member""#),
            item(2, "ESPAM", "Spa morning", "Harbour Baths", "harbour-baths", rewards: withGift,
                 lat: 56.9611, lng: 24.1220, city: "Rīga", niches: ["Wellness"], created: 12),
            item(3, "ESHOT", "Autumn collection shoot", "Linen Atelier", "linen-atelier", rewards: product,
                 lat: 56.9532, lng: 24.1180, city: "Rīga", niches: ["Fashion", "Lifestyle"], created: 1),
            item(4, "ECHEF", "Chef’s table", "Kalnciema Kitchen", "kalnciema-kitchen", rewards: experience,
                 lat: 56.9440, lng: 24.0700, city: "Rīga", niches: ["Food & Drink"], created: 20, eligible: false),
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
              "other": {"name": "\(row.0)", "image_url": null}, "last_message": "\(row.2)", "last_at": "\(ago(60 * 24 * (6 + 4 * i)))", "unread": 0, "group": "past", "image_url": null, "last_mine": false}
            """
        }.joined()
        let json = """
        {"data": [
         {"collaboration_id": 1, "code": "CSPAM", "status": "confirmed", "title": "Spa morning",
          "other": {"name": "Harbour Baths", "image_url": null}, "last_message": "See you this morning! Ask for Anna at the desk.", "last_at": "\(ago(18))", "unread": 2, "group": "upcoming", "image_url": null, "last_mine": false},
         {"collaboration_id": 2, "code": "CWINE", "status": "confirmed", "title": "Tasting menu for two",
          "other": {"name": "Old Town Wine Room", "image_url": null}, "last_message": "Your table by the window is set.", "last_at": "\(ago(60 * 26))", "unread": 0, "group": "upcoming", "image_url": null, "last_mine": false},
         {"collaboration_id": 3, "code": "CCHEF", "status": "requested", "title": "Chef’s table",
          "other": {"name": "Kalnciema Kitchen", "image_url": null}, "last_message": "I would love to come with my sister.", "last_at": "\(ago(60 * 24 * 4))", "unread": 0, "group": "requests", "image_url": null, "last_mine": true}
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
        {"collaboration_id": \(row.collaborationId ?? 0), "code": "\(code)", "status": "\(row.status)", "title": "\(row.title)",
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
            let photo = LaunchOptions.profilePhoto.map { "\"\($0)\"" } ?? "null"
            let photos = LaunchOptions.profilePhoto.map { "{\"image_url\": \"\($0)\", \"photo_url\": \"\($0)\"}" }.map { [$0, $0, $0].joined(separator: ", ") } ?? ""
            let json = """
            {"type": "influencer", "username": "\(handle)", "code": "MLEOM", "name": "\(member)", "real_name": "Leonardo Marin", "image_url": \(photo), "photos": [\(photos)],
             "intro": "Seafood, slow mornings and golden light.",
             "about": {"answers": [{"key": "make_best", "question": "What I make best", "answer": "Short films that smell of dinner."},
                                   {"key": "ask_me", "question": "Ask me about", "answer": "The best sardines north of Lisbon."}],
                       "details": [{"key": "languages", "label": "Languages", "value": "English, Latvian"}, {"key": "ready", "label": "Ready within", "value": "3 days after the visit"},
                                   {"key": "company", "label": "I usually bring", "value": "One friend who helps me film"}],
                       "hours": [], "links": [{"name": "My portfolio", "url": "https://example.com"}], "more": "Based in Rīga, often by the sea."},
             "collaborators": {"total": 3, "page": 1, "pages": 1, "people": [
               {"username": "old-town-wine-room", "name": "Old Town Wine Room", "image_url": null, "city": "Rīga", "audience": null, "status": "4.9/5", "elite": false},
               {"username": "harbour-baths", "name": "Harbour Baths", "image_url": null, "city": "Rīga", "audience": null, "status": "4.7/5", "elite": false},
               {"username": "linen-atelier", "name": "Linen Atelier", "image_url": null, "city": "Lisbon", "audience": null, "status": "New", "elite": false}]},
             "place": "Rīga",
             "niches": ["Food & Drink", "Travel"],
             "socials": [{"platform": "instagram", "username": "leomarin", "followers": 48200}, {"platform": "tiktok", "username": "leo.marin", "followers": 12100}],
             "audience": 60300, "locations": null, "open_invitations": null,
             "standing": {"completed": 12, "label": "Member", "badge": null},
             "reply_time": "", "reply_minutes": 300, "items": [], "is_me": true, "can_invite": false}
            """
            return try? APIClient.decoder.decode(Profile.self, from: Data(json.utf8))
        }
        guard let brand = allInvitations.first(where: { $0.brand.username == username })?.brand else { return nil }
        let items = allInvitations.filter { $0.brand.username == username }
            .map { #"{"id": \#($0.id), "code": "\#($0.code)", "title": "\#($0.title)", "subtitle": "\#(brand.name)", "cover_url": null, "date": null}"# }
            .joined(separator: ",")
        let json = """
        {"type": "brand", "username": "\(username)", "code": "BXXXX", "name": "\(brand.name)", "image_url": null, "saved": true,
         "place": "Rīga", "niches": ["Food & Drink"], "audience": null, "intro": "Wine and small plates by candlelight.",
         "socials": [{"platform": "instagram", "username": "\(username)", "followers": null}, {"platform": "facebook", "username": "\(username)", "followers": null}, {"platform": "tiktok", "username": "\(username)", "followers": null}],
         "about": {"answers": [{"key": "known_for", "question": "What we’re known for", "answer": "A cellar older than the street above it."}],
                   "details": [{"key": "filming", "label": "Filming", "value": "Tripods welcome, no flash"}, {"key": "dress", "label": "Dress code", "value": "Smart casual"}],
                   "hours": [{"days": "Tue to Fri", "time": "17:00 to 23:00"}, {"days": "Sat and Sun", "time": "12:00 to 00:00"}], "links": [], "more": null},
         "collaborators": {"total": 2, "page": 1, "pages": 1, "people": [
           {"username": "anna", "name": "Anna Berzina", "image_url": null, "city": "Rīga", "audience": 129000, "status": "City Elite", "elite": true},
           {"username": "tomas", "name": "Tomas Vale", "image_url": null, "city": "Lisbon", "audience": 24000, "status": "Insider", "elite": false}]},
         "locations": {"count": 1, "cities": ["Rīga"]}, "open_invitations": 1,
         "standing": {"completed": 7, "label": null, "badge": null},
         "reply_time": "", "reply_minutes": 42, "items": [\(items)], "is_me": false, "can_invite": false}
        """
        return try? APIClient.decoder.decode(Profile.self, from: Data(json.utf8))
    }

    // MARK: - Account

    private static var accountPhotos: String {
        guard let url = LaunchOptions.profilePhoto else { return "" }
        return [(1, true), (2, false), (3, false)].map { id, main in
            "{\"id\": \(id), \"main\": \(main), \"image_url\": \"\(url)\", \"photo_url\": \"\(url)\", \"frame\": null}"
        }.joined(separator: ", ")
    }

    static var account: AccountData {
        let json = """
        {"user": \(meJSON),
         "known_as": "Leo", "business_name": null, "contact_name": "Rui Matos", "contact_phone": "+351912345678",
         "photos": [\(accountPhotos)], "max_photos": 5,
         "socials": [{"platform": "instagram", "username": "leomarin", "following_count": 48200, "crawled": true, "verified_at": "2026-12-17T03:00:00Z"},
                     {"platform": "tiktok", "username": "leo.marin", "following_count": 12100, "crawled": true, "verified_at": null}],
         "platforms": ["instagram", "tiktok", "youtube", "facebook", "x"],
         "cities": [{"id": 1, "name": "Rīga", "country": "LV"}], "username_open": true, "guests_see_profile": true, "max_cities": 1,
         "languages": [{"code": "en", "name": "English"}, {"code": "lv", "name": "Latvian"}, {"code": "pt", "name": "Portuguese"}, {"code": "de", "name": "German"}], "language_codes": ["en", "lv"], "max_languages": 8,
         "niches": [{"id": 1, "name": "Food & Drink"}, {"id": 2, "name": "Travel"}, {"id": 3, "name": "Fashion"}, {"id": 4, "name": "Wellness"}, {"id": 5, "name": "Lifestyle"}, {"id": 6, "name": "Culture"}],
         "niche_ids": [1, 2], "max_niches": 8, "pending_email": null,
         "phone": "+37120001234", "born_on": "1996-04-12", "has_password": true}
        """
        return try! APIClient.decoder.decode(AccountData.self, from: Data(json.utf8))
    }

    static var me: Me { try! APIClient.decoder.decode(Me.self, from: Data(meJSON.utf8)) }

    static var brandMe: Me {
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
        me.setupSteps = SetupStep.all(brand: isBrand).map(\.rawValue)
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
        {"unread": 2, "waiting": [
          {"code": "CSPAM", "kind": "reschedule", "title": "Harbour Baths proposed a new date", "invitation": "Spa morning", "starts_at": "2027-01-08T08:00:00Z", "any_time": false,
           "button": "Answer", "url": "/bookings/CSPAM", "name": "Harbour Baths", "image_url": null, "elite": false, "new": true},
          {"code": "CLINE", "kind": "deliver", "title": "Send your content", "invitation": "Autumn collection shoot", "starts_at": "2026-12-20T14:00:00Z", "any_time": false,
           "button": "Send", "url": "/bookings/CLINE", "name": "Linen Atelier", "image_url": null, "elite": false, "new": false}
         ], "data": [
          {"id": 2, "type": "v2_reminder", "category": "Reminder", "title": "Spa morning is tomorrow", "body": "Show your card when you arrive.",
           "url": "/bookings/CSPAM", "image_url": null, "subject": null, "read": false, "created_at": "2026-12-17T09:00:00Z"},
          {"id": 1, "type": "v2_confirmed", "category": "Accepted", "title": "Old Town Wine Room confirmed your request", "body": "Wine pairing night",
           "url": "/bookings/CWINE", "image_url": null, "subject": {"name": "Old Town Wine Room", "username": "old-town-wine-room"}, "read": true, "created_at": "2026-12-12T16:05:00Z"}
        ]}
        """
        return try! APIClient.decoder.decode(ActivityList.self, from: Data(json.utf8))
    }

    // MARK: - A past collaboration

    static var past: PastCollaboration? {
        let json = """
        {"code": "CBRUN", "title": "Sunday brunch", "description": "A long table by the water, with everything the kitchen loves.", "images": [], "niches": ["Food & Drink"],
         "date": "2026-12-12T11:00:00Z",
         "brand": {"username": "harbour-baths", "name": "Harbour Baths", "image_url": null, "city": "Rīga", "audience": null, "status": "4.9/5", "elite": false},
         "creator": {"username": "anna", "name": "Anna Berzina", "image_url": null, "city": "Rīga", "audience": 129000, "status": "City Elite", "elite": true},
         "open_invitations": 1, "mine": false}
        """
        return try? APIClient.decoder.decode(PastCollaboration.self, from: Data(json.utf8))
    }
}
