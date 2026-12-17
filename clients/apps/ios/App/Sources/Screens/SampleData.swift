import Foundation

/// Stand-in content for the skeleton, so each screen shows its real layout.
/// Replaced by the API (`/api/v1`) screen by screen.
enum Sample {
    struct Invitation: Identifiable {
        let id: Int
        let title: String
        let brand: String
        let rewards: String
        let tag: String?
    }

    struct Thread: Identifiable {
        let id: Int
        let name: String
        let last: String
        let time: String
        let unread: Int
    }

    static let member = "Leo Marin"
    static let handle = "leomarin"
    static let cardNumber = "4821 0937"

    /// The preview's member card (`GET /me/card` in a signed-in build).
    static let card = MemberCardData(
        code: "MLEOM", number: "48210937", name: member, handle: handle, imageUrl: nil,
        memberSince: "2026-12-01T09:00:00Z", tier: "insider", badge: nil, completed: 12,
        finish: "lime", shimmer: "sheen", url: "https://example.com/MLEOM"
    )

    static let invitations: [Invitation] = [
        .init(id: 1, title: "Tasting menu for two", brand: "Old Town Wine Room", rewards: "Experience", tag: "New"),
        .init(id: 2, title: "Spa morning", brand: "Harbour Baths", rewards: "Experience + Gift card", tag: nil),
        .init(id: 3, title: "Autumn collection shoot", brand: "Linen Atelier", rewards: "Product", tag: "New"),
        .init(id: 4, title: "Chef's table", brand: "Kalnciema Kitchen", rewards: "Experience", tag: nil),
    ]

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
        BookingCounts(requests: bookings("requests").count, today: 1, upcoming: bookings("upcoming").count, delivery: bookings("delivery").count)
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
                     slot: String, anyTime: Bool = false, actions: [String], extra: String = "") -> String {
            let actionList = actions.map { "\"\($0)\"" }.joined(separator: ", ")
            return """
            {"id": \(id), "code": "\(code)", "status": "\(status)", "initiated_by": "influencer", "my_role": "influencer",
             "party_size": 2, "intro_note": null,
             "offer": {"id": \(id), "code": "E\(code.dropFirst())", "title": "\(title)", "collaboration_type": "review", "reward_types": [], "cover_url": null},
             "brand": {"id": \(id), "name": "\(brand)", "username": "\(username)", "image_url": null},
             "creator": {"id": 1, "name": "\(Sample.member)", "handle": "\(Sample.handle)", "image_url": null, "followers": 48200, "platforms": ["instagram"], "badge": null},
             "slot": {"id": \(id), "starts_at": "\(slot)", "any_time": \(anyTime)},
             "location": {"id": \(id), "address": "Kalēju iela 10, Rīga"},
             "confirmed_at": null, "checked_in_at": null, "delivered_at": null, "completed_at": null,
             "delivery": null, "content_approval": false, "changes": null,
             "rating": {"mine": null, "theirs": null, "revealed": false},
             "reschedule": null, "reschedule_options": [],
             "available_actions": [\(actionList)],
             "events": [{"type": "requested", "at": "\(at(days: -6, hour: 11, minute: 20))", "to_status": "requested", "mine": true, "starts_at": null, "any_time": false, "note": null}\(extra)],
             "created_at": "\(at(days: -6, hour: 11, minute: 20))"}
            """
        }
        let confirmedEvent = #", {"type": "confirmed", "at": "\#(at(days: -5, hour: 9, minute: 5))", "to_status": "confirmed", "mine": false, "starts_at": null, "any_time": false, "note": null}"#
        let items = [
            booking(1, "CSPAM", "confirmed", "Spa morning", "Harbour Baths", "harbour-baths",
                    slot: at(days: 0, hour: 10), actions: ["pass", "cancel"], extra: confirmedEvent),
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

    static let threads: [Thread] = [
        .init(id: 1, name: "Old Town Wine Room", last: "See you on Saturday! Ask for Anna at the bar.", time: "18:42", unread: 2),
        .init(id: 2, name: "Harbour Baths", last: "Your morning slot is confirmed.", time: "Yesterday", unread: 0),
        .init(id: 3, name: "Linen Atelier", last: "Thanks for the request, we'll reply soon.", time: "Mon", unread: 0),
    ]
}
