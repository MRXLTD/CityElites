import DesignSystem
import Observation
import SwiftUI

/// The brands this creator keeps, for the hearts on every card and Discover's
/// Saved. One list for all pages: a heart changed on one shows on the others.
@MainActor
@Observable
final class SavedBrands {
    static let shared = SavedBrands()

    /// The last one saved first; nil until it is there.
    private(set) var list: [Profile.Person]?
    private var names: Set<String> = []
    @ObservationIgnored private var login = -1

    func has(_ username: String) -> Bool { names.contains(username) }

    /// Quietly: without it the hearts are empty, nothing else.
    func load(_ session: Session) async {
        guard session.me?.isBrand != true else { return }
        // Somebody else has logged in since.
        if login != session.logins { (list, names, login) = (nil, [], session.logins) }
        guard let brands = try? await InvitationsAPI.savedBrands(session: session) else { return }
        list = brands
        names = Set(brands.map(\.username))
    }

    func changed(_ username: String, saved: Bool) {
        if saved { names.insert(username) } else { names.remove(username) }
    }
}

/// An invitation as a creator meets it, which opens its page: large in Discover,
/// small on Home and wherever several stand together. The heart keeps its brand.
struct InvitationLink: View {
    @Environment(Session.self) private var session
    let invitation: Invitation
    var km: Double?
    var shape: PhotoCard.Shape = .small

    var body: some View {
        NavigationLink(value: AppRoute.invitation(invitation.code)) {
            InvitationCard(invitation: invitation, km: km, shape: shape)
        }
        .buttonStyle(.plain)
        .overlay(alignment: .topTrailing) {
            if session.me?.isBrand != true {
                SaveButton(username: invitation.brand.username, name: invitation.brand.name, saved: SavedBrands.shared.has(invitation.brand.username), brand: true, onPhoto: true)
                    .padding(shape == .small ? 4 : 8)
            }
        }
    }
}

/// One invitation as a photo with its words on it (the web's InvitationCard).
struct InvitationCard: View {
    let invitation: Invitation
    var km: Double?
    var shape: PhotoCard.Shape = .small

    var body: some View {
        PhotoCard(
            shape,
            eyebrow: eyebrow,
            title: invitation.title,
            facts: facts,
            tag: invitation.photoTag,
            seed: invitation.id,
            image: invitation.imageURLs.first,
            muted: invitation.isIneligible
        )
    }

    /// "Harbour Baths · 1.2 km"
    private var eyebrow: String {
        let far: String
        if invitation.remote == true {
            far = tr("Remote")
        } else if let km {
            far = km < 10 ? tr("\(String(format: "%.1f", km)) km") : tr("\(Int(km.rounded())) km")
        } else {
            return invitation.brand.name
        }
        // On a narrow card a long name is cut off, never the distance.
        return shape == .small ? "\(far) · \(invitation.brand.name)" : "\(invitation.brand.name) · \(far)"
    }

    private var facts: [PhotoCard.Fact] {
        let small: Bool = shape == .small
        var out: [PhotoCard.Fact] = []
        if let dates = invitation.dates(short: small) { out.append(.init(dates, systemImage: "calendar")) }
        guard !small else { return out }
        // Only when they are about to be gone.
        if let places = invitation.placesLine { out.append(.init(places, systemImage: "person.2")) }
        out.append(.init(invitation.rewardsLine, systemImage: "gift"))
        return out
    }
}
