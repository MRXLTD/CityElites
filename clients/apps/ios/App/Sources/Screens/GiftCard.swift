import DesignSystem
import SwiftUI

/// On its way to the creator, step by step: the address, the parcel, its arrival; or the
/// code or the pick-up at once (user decision 2026-12-30; the web's `GiftParts`).
struct GiftCard: View {
    @Environment(\.theme) private var theme
    let booking: Booking
    let gift: Booking.Gift
    let working: Bool
    /// "Add your address"
    let address: () -> Void
    /// The call, its body, and what to say when it worked.
    let send: @MainActor (String, NoteBody, String) async -> Void
    @State private var note = ""
    @State private var isCopied = false

    struct NoteBody: Encodable, Sendable { var note: String? }

    private var name: String { booking.otherName }
    private var isBrand: Bool { booking.isBrandSide }

    var body: some View {
        Card {
            VStack(alignment: .leading, spacing: 14) {
                if gift.by == "post" { part { post } } else if let details = gift.details, !details.isEmpty { part { given(details) } }
                if booking.can("received") {
                    Button { act("gift/received", tr("Enjoy it!")) } label: {
                        Label(gift.by == "post" ? tr("It has arrived") : gift.by == "code" ? tr("I have it") : tr("Collected"), systemImage: "checkmark")
                    }
                    .buttonStyle(.primary)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
        .disabled(working)
    }

    @ViewBuilder
    private var post: some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(isBrand || gift.address != nil ? tr("Send it to") : tr("Where should \(name) send it?")).displayFont(18, relativeTo: .headline).foregroundStyle(theme.fg)
            if let to = gift.address {
                Text(to.lines.joined(separator: "\n")).foregroundStyle(theme.fgMuted).textSelection(.enabled)
            } else {
                quiet(isBrand ? tr("\(name) hasn’t told you where to send it yet. We’ve asked them.") : tr("Only \(name) sees your address, and it is deleted 30 days after your gift has arrived."))
            }
        }
        if let sent = gift.sentAt {
            VStack(alignment: .leading, spacing: 4) {
                Label(tr("On its way since \(BookingText.day(sent))"), systemImage: "paperplane").font(.headline).foregroundStyle(theme.fg)
                if let words = gift.note, !words.isEmpty { quiet(words).textSelection(.enabled) }
                if isBrand, booking.status == "confirmed" { quiet(tr("\(name) tells you when it has arrived.")) }
            }
        } else if gift.address != nil, !isBrand {
            quiet(tr("\(name) has your address and sends it soon."))
        }
        if booking.can("give_address") {
            if gift.address == nil {
                Button(tr("Add your address"), action: address).buttonStyle(.primary)
            } else {
                Button(tr("Change address"), action: address).buttonStyle(.secondary)
            }
        }
        if booking.can("gift_sent") {
            FilledField(tr("A word with it, or a tracking link (optional)")) { TextField("", text: $note) }
            Button { act("gift/sent", tr("Marked as sent")) } label: { Label(tr("Mark as sent"), systemImage: "paperplane") }.buttonStyle(.primary)
        }
    }

    private func given(_ details: String) -> some View {
        VStack(alignment: .leading, spacing: 10) {
            Text(gift.by == "pickup" ? tr("Picking it up") : isBrand ? tr("The code or link they see") : tr("Your code or link")).displayFont(18, relativeTo: .headline).foregroundStyle(theme.fg)
            Text(details).foregroundStyle(theme.fg).textSelection(.enabled)
            if gift.by == "code", !isBrand {
                Button {
                    UIPasteboard.general.string = details
                    isCopied = true
                } label: {
                    Label(isCopied ? tr("Copied") : tr("Copy"), systemImage: isCopied ? "checkmark" : "doc.on.doc")
                }
                .buttonStyle(.secondaryCompact)
            }
        }
    }

    private func quiet(_ text: String) -> Text { Text(text).font(.subheadline).foregroundStyle(theme.fgMuted) }

    private func act(_ action: String, _ done: String) {
        let words = note.trimmingCharacters(in: .whitespacesAndNewlines)
        Task { await send(action, NoteBody(note: words.isEmpty ? nil : String(words.prefix(300))), done) }
    }
}

/// Where a gift goes: only the brand sees it.
struct GiftAddressSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    let booking: Booking
    /// What went wrong, or nil.
    let save: @MainActor (GiftAddressBody) async -> String?
    @State private var body_: GiftAddressBody
    @State private var second: String
    @State private var working = false
    @State private var failure: String?

    init(booking: Booking, save: @escaping @MainActor (GiftAddressBody) async -> String?) {
        self.booking = booking
        self.save = save
        let had = booking.gift?.address
        _body_ = State(initialValue: GiftAddressBody(name: had?.name ?? booking.creatorName, line1: had?.line1 ?? "", line2: had?.line2, postalCode: had?.postalCode ?? "", city: had?.city ?? "", country: had?.country ?? ""))
        _second = State(initialValue: had?.line2 ?? "")
    }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 16) {
                    Text(tr("Only \(booking.brand.name) sees your address, and it is deleted 30 days after your gift has arrived.")).font(.subheadline).foregroundStyle(theme.fgMuted)
                    field(tr("Name"), $body_.name, .name)
                    field(tr("Street and number"), $body_.line1, .streetAddressLine1)
                    field(tr("Apartment, floor (optional)"), $second, .streetAddressLine2)
                    field(tr("Postal code"), $body_.postalCode, .postalCode)
                    field(tr("City"), $body_.city, .addressCity)
                    field(tr("Country"), $body_.country, .countryName)
                    if let failure { FormMessage(failure) }
                    Button(tr("Send address")) { Task { await send() } }.buttonStyle(.primary).disabled(working || !body_.isWhole)
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(tr("Your address"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(tr("Cancel")) { dismiss() } } }
        }
    }

    private func field(_ label: String, _ text: Binding<String>, _ kind: UITextContentType) -> some View {
        FilledField(label) { TextField("", text: text).textContentType(kind).accessibilityLabel(label) }
    }

    private func send() async {
        working = true
        defer { working = false }
        body_.line2 = second.isEmpty ? nil : second
        failure = await save(body_)
    }
}
