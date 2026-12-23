import DesignSystem
import PhotosUI
import SwiftUI

// The pieces of the brand's forms: pills to choose from, niches, rewards,
// the photos with their 16:9 cropper, and a date.

/// A pill to choose, filled in the accent when chosen.
struct ChoicePill: View {
    @Environment(\.theme) private var theme
    let text: String
    let on: Bool
    let action: () -> Void

    init(_ text: String, on: Bool, action: @escaping () -> Void) {
        self.text = text
        self.on = on
        self.action = action
    }

    var body: some View {
        Button(action: action) {
            Text(text)
                .controlLabel(size: 11)
                .padding(.horizontal, 14)
                .frame(height: 36)
                .foregroundStyle(on ? theme.actionFg : theme.fg)
                .background(on ? theme.action : Color.clear, in: TokenShape(theme.radius.control))
                .overlay { if !on { TokenShape(theme.radius.control).strokeBorder(theme.borderStrong, lineWidth: 1) } }
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(on ? .isSelected : [])
    }
}

/// The chosen niches as removable pills in a field, the rest below, dimmed
/// once the limit is reached (user decision 2026-12-19): Account and the builder.
struct NichePicker: View {
    struct Item: Identifiable, Hashable { let id: Int; let name: String }

    @Environment(\.theme) private var theme
    let niches: [Item]
    let max: Int
    @Binding var chosen: [Int]

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            FlowLayout(spacing: 8) {
                if chosen.isEmpty {
                    Text("Choose from the list below.")
                        .font(.subheadline)
                        .foregroundStyle(theme.fgMuted)
                        .padding(.vertical, 6)
                }
                ForEach(chosen, id: \.self) { id in
                    if let niche = niches.first(where: { $0.id == id }) {
                        HStack(spacing: 4) {
                            Text(niche.name).controlLabel(size: 11)
                            Button {
                                chosen.removeAll { $0 == id }
                            } label: {
                                Image(systemName: "xmark").font(.caption2.weight(.bold))
                                    .frame(width: 22, height: 22)
                                    .contentShape(Rectangle())
                            }
                            .buttonStyle(.plain)
                            .accessibilityLabel("Remove \(niche.name)")
                        }
                        .padding(.leading, 12)
                        .padding(.trailing, 6)
                        .padding(.vertical, 5)
                        .foregroundStyle(theme.actionFg)
                        .background(theme.action, in: TokenShape(theme.radius.pill))
                    }
                }
            }
            .padding(10)
            .frame(maxWidth: .infinity, minHeight: 52, alignment: .leading)
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.borderStrong, lineWidth: 1) }

            let full = chosen.count >= max
            FlowLayout(spacing: 8) {
                ForEach(niches.filter { !chosen.contains($0.id) }) { niche in
                    ChoicePill(niche.name, on: false) { chosen.append(niche.id) }
                        .disabled(full)
                        .opacity(full ? 0.4 : 1)
                }
            }
        }
    }
}

/// What the creator receives: tick one or more, each with the brand's words.
struct RewardsEditor: View {
    static let types = ["experience", "product", "gift_card", "custom"]

    @Environment(\.theme) private var theme
    /// Type → words; a type that is missing is not offered.
    @Binding var rewards: [String: String]

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            FlowLayout(spacing: 8) {
                ForEach(Self.types, id: \.self) { type in
                    ChoicePill(InvitationText.reward(type), on: rewards[type] != nil) {
                        rewards[type] = rewards[type] == nil ? "" : nil
                    }
                }
            }
            ForEach(Self.types.filter { rewards[$0] != nil }, id: \.self) { type in
                VStack(alignment: .leading, spacing: 6) {
                    LongField(InvitationText.reward(type), hint: Self.hint(type), text: Binding(
                        get: { rewards[type] ?? "" }, set: { rewards[type] = $0 }
                    ), limit: 1000)
                    if let note = Self.note(type) {
                        Text(note).font(.footnote).foregroundStyle(theme.fgMuted)
                    }
                }
            }
        }
    }

    static func bodies(_ rewards: [String: String]) -> [RewardBody] {
        types.compactMap { type in rewards[type].map { RewardBody(type: type, details: $0.trimmingCharacters(in: .whitespacesAndNewlines)) } }
    }

    private static func hint(_ type: String) -> String {
        switch type {
        case "experience": return "What they enjoy with you, and for how many."
        case "product": return "Which products, and how they get them."
        case "gift_card": return "The value, where it can be used and until when."
        default: return "What you and the creator agree on."
        }
    }

    private static func note(_ type: String) -> String? {
        switch type {
        case "custom": return "Agreed directly between you and the creator. \(AppConfig.displayName) is not part of any payment."
        case "gift_card": return "Issued and honoured by you."
        default: return nil
        }
    }
}

/// A text that grows over several lines, held to its longest length.
struct LongField: View {
    let label: String
    let hint: String
    @Binding var text: String
    let limit: Int

    init(_ label: String, hint: String = "", text: Binding<String>, limit: Int) {
        self.label = label
        self.hint = hint
        _text = text
        self.limit = limit
    }

    var body: some View {
        FilledField(label, multiline: true) {
            TextField(hint, text: $text, axis: .vertical)
                .lineLimit(3 ... 10)
                .padding(.vertical, 12)
                .onChange(of: text) { if text.count > limit { text = String(text.prefix(limit)) } }
                .accessibilityLabel(label)
        }
    }
}

/// A heading over a group of the form.
struct FormGroup<Content: View>: View {
    @Environment(\.theme) private var theme
    let title: String
    let hint: String?
    let content: Content

    init(_ title: String, hint: String? = nil, @ViewBuilder content: () -> Content) {
        self.title = title
        self.hint = hint
        self.content = content()
    }

    var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            VStack(alignment: .leading, spacing: 4) {
                Text(title).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg).accessibilityAddTraits(.isHeader)
                if let hint { Text(hint).font(.footnote).foregroundStyle(theme.fgMuted) }
            }
            content
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }
}

// MARK: - Photos

/// An invitation's one to five photos, the first the cover. Adding one opens
/// the 16:9 cropper; tapping one offers to make it the cover or remove it.
struct GalleryEditor: View {
    static let limit = 5

    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    let photos: [HouseInvitation.Photo]
    /// The whole new order.
    let change: ([HouseInvitation.Photo]) -> Void

    private struct Picked: Identifiable { let id = UUID(); let image: UIImage }

    @State private var item: PhotosPickerItem?
    @State private var picked: Picked?
    @State private var uploading = false
    @State private var failure: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 10) {
            LazyVGrid(columns: ProfileScreen.grid, spacing: 12) {
                ForEach(Array(photos.enumerated()), id: \.element.id) { index, photo in
                    Menu {
                        if index > 0 {
                            Button("Make this the cover", systemImage: "star") {
                                change([photo] + photos.filter { $0.id != photo.id })
                            }
                        }
                        if photos.count > 1 {
                            Button("Remove this photo", systemImage: "trash", role: .destructive) {
                                change(photos.filter { $0.id != photo.id })
                            }
                        }
                    } label: {
                        thumb(photo, isCover: index == 0)
                    }
                    .accessibilityLabel(index == 0 ? "Photo 1, the cover" : "Photo \(index + 1)")
                }
                if photos.count < Self.limit { add }
            }
            Text("\(photos.count) of \(Self.limit). The first is the cover; members swipe through the rest.")
                .font(.footnote)
                .foregroundStyle(theme.fgMuted)
            if let failure { FormMessage(failure) }
        }
        .onChange(of: item) { Task { await open() } }
        .fullScreenCover(item: $picked) { photo in
            PhotoCropper(image: photo.image) {
                picked = nil
            } use: { jpeg in
                picked = nil
                Task { await upload(jpeg) }
            }
        }
    }

    private func thumb(_ photo: HouseInvitation.Photo, isCover: Bool) -> some View {
        Group {
            if let url = URL(string: photo.url) { RemotePhoto(url: url) } else { PhotoPlaceholder(seed: 0) }
        }
        .aspectRatio(16 / 9, contentMode: .fit)
        .overlay(alignment: .topLeading) { if isCover { PhotoTag("Cover").padding(6) } }
        .overlay(alignment: .topTrailing) {
            if photos.count > 1 {
                Image(systemName: "ellipsis")
                    .font(.footnote.weight(.bold))
                    .foregroundStyle(theme.onPhoto)
                    .frame(width: 28, height: 28)
                    .background(.black.opacity(0.45), in: Circle())
                    .padding(6)
            }
        }
        .clipShape(TokenShape(theme.radius.md))
        .contentShape(TokenShape(theme.radius.md))
    }

    @ViewBuilder
    private var add: some View {
        let label = VStack(spacing: 6) {
            if uploading { ProgressView() } else { Image(systemName: "plus").font(.title3) }
            Text(uploading ? "Uploading" : photos.isEmpty ? "Add a cover" : "Add a photo").controlLabel(size: 10)
        }
        .foregroundStyle(theme.fg)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .aspectRatio(16 / 9, contentMode: .fit)
        .background(theme.surface, in: TokenShape(theme.radius.md))
        .overlay { TokenShape(theme.radius.md).strokeBorder(theme.borderStrong, style: StrokeStyle(lineWidth: 1, dash: [5, 4])) }

        if let sample = LaunchOptions.samplePhoto {
            // The CI journey: the system's photo picker cannot be driven reliably.
            Button { picked = Picked(image: sample) } label: { label }.buttonStyle(.plain).disabled(uploading)
        } else {
            PhotosPicker(selection: $item, matching: .images) { label }.buttonStyle(.plain).disabled(uploading)
        }
    }

    private func open() async {
        guard let item else { return }
        self.item = nil
        failure = nil
        guard let data = try? await item.loadTransferable(type: Data.self), let image = UIImage(data: data) else {
            failure = "That photo could not be used. Try another one."
            return
        }
        picked = Picked(image: image)
    }

    private func upload(_ jpeg: Data) async {
        uploading = true
        failure = nil
        defer { uploading = false }
        do {
            let photo = try await HouseAPI.upload(jpeg, session)
            change(photos + [photo])
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }
}

/// Frames a photo in 16:9: drag to place it, pinch to zoom. Always covers the frame.
struct PhotoCropper: View {
    @Environment(\.theme) private var theme
    let image: UIImage
    let cancel: () -> Void
    let use: (Data) -> Void

    @State private var zoom: CGFloat = 1
    @State private var zoomStart: CGFloat = 1
    @State private var offset: CGSize = .zero
    @State private var offsetStart: CGSize = .zero

    var body: some View {
        NavigationStack {
            GeometryReader { geo in
                let frame = CGSize(width: geo.size.width, height: geo.size.width * 9 / 16)
                VStack(spacing: 20) {
                    Spacer()
                    Color.black
                        .frame(width: frame.width, height: frame.height)
                        .overlay {
                            let size = shown(in: frame)
                            Image(uiImage: image)
                                .resizable()
                                .frame(width: size.width, height: size.height)
                                .offset(offset)
                        }
                        .clipped()
                        .overlay { Rectangle().strokeBorder(theme.accent, lineWidth: 1) }
                        .contentShape(Rectangle())
                        .gesture(
                            DragGesture()
                                .onChanged { offset = held(CGSize(width: offsetStart.width + $0.translation.width, height: offsetStart.height + $0.translation.height), in: frame) }
                                .onEnded { _ in offsetStart = offset }
                                .simultaneously(with: MagnifyGesture()
                                    .onChanged {
                                        zoom = min(max(zoomStart * $0.magnification, 1), 5)
                                        offset = held(offset, in: frame)
                                    }
                                    .onEnded { _ in
                                        zoomStart = zoom
                                        offsetStart = offset
                                    })
                        )
                        .accessibilityLabel("Photo framing")
                    Text("Drag to position, pinch to zoom.")
                        .font(.subheadline)
                        .foregroundStyle(.white.opacity(0.7))
                    Spacer()
                    Button("Use this photo") {
                        if let jpeg = render(frame) { use(jpeg) }
                    }
                    .buttonStyle(.primary)
                    .padding(20)
                }
            }
            .background(Color.black.ignoresSafeArea())
            .navigationTitle("Frame your photo")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Cancel", action: cancel) } }
        }
        .environment(\.colorScheme, .dark)
    }

    /// The photo's size on screen: it fills the frame, times the zoom.
    private func shown(in frame: CGSize) -> CGSize {
        let w = max(image.size.width, 1), h = max(image.size.height, 1)
        let fill = max(frame.width / w, frame.height / h) * zoom
        return CGSize(width: w * fill, height: h * fill)
    }

    /// Never past the photo's edge.
    private func held(_ value: CGSize, in frame: CGSize) -> CGSize {
        let size = shown(in: frame)
        let x = max(0, (size.width - frame.width) / 2), y = max(0, (size.height - frame.height) / 2)
        return CGSize(width: min(max(value.width, -x), x), height: min(max(value.height, -y), y))
    }

    private func render(_ frame: CGSize) -> Data? {
        guard frame.width > 0 else { return nil }
        let out = CGSize(width: 1600, height: 900)
        let k = out.width / frame.width
        let size = shown(in: frame)
        let rect = CGRect(x: ((frame.width - size.width) / 2 + offset.width) * k, y: ((frame.height - size.height) / 2 + offset.height) * k,
                          width: size.width * k, height: size.height * k)
        let format = UIGraphicsImageRendererFormat()
        format.scale = 1
        format.opaque = true
        return UIGraphicsImageRenderer(size: out, format: format).jpegData(withCompressionQuality: 0.88) { _ in image.draw(in: rect) }
    }
}

// MARK: - Dates

/// One date in a form.
struct SlotDraft: Identifiable, Equatable {
    var id = UUID()
    var date: Date
    var anyTime = false
    var capacity = 2
    var instantBook = false

    /// Tomorrow evening.
    static var fresh: SlotDraft {
        let calendar = Calendar.current
        let day = calendar.date(byAdding: .day, value: 1, to: Date()) ?? Date()
        return SlotDraft(date: calendar.date(bySettingHour: 19, minute: 0, second: 0, of: day) ?? day)
    }

    init(id: UUID = UUID(), date: Date) {
        self.id = id
        self.date = date
    }

    init(_ slot: HouseInvitation.Slot) {
        date = BookingText.parse(slot.startsAt) ?? Date()
        anyTime = slot.anyTime
        capacity = slot.capacity
        instantBook = slot.instantBook
        // An any-time day is that calendar day, wherever this phone is.
        if slot.anyTime {
            let parts = slot.startsAt.prefix(10).split(separator: "-").compactMap { Int($0) }
            if parts.count == 3, let day = Calendar.current.date(from: DateComponents(year: parts[0], month: parts[1], day: parts[2], hour: 19)) { date = day }
        }
    }

    func body(party: Int) -> SlotBody {
        SlotBody(startsAt: SlotBody.moment(date, anyTime: anyTime), anyTime: anyTime, capacity: capacity, partySizeMax: party, instantBook: instantBook)
    }
}

/// Date, an optional time, places and Instant Book.
struct SlotFields: View {
    @Environment(\.theme) private var theme
    @Binding var draft: SlotDraft
    /// Someone is booked or waiting: the day and time stay.
    var dateFixed = false
    var minPlaces = 1

    var body: some View {
        VStack(spacing: 0) {
            DatePicker("Date", selection: $draft.date, in: Calendar.current.startOfDay(for: Date())..., displayedComponents: .date)
                .disabled(dateFixed)
                .padding(.vertical, 8)
            line
            Toggle("Any time", isOn: $draft.anyTime).disabled(dateFixed).padding(.vertical, 10)
            line
            if !draft.anyTime {
                DatePicker("Time", selection: $draft.date, displayedComponents: .hourAndMinute)
                    .disabled(dateFixed)
                    .padding(.vertical, 8)
                line
            }
            Stepper("Places: \(draft.capacity)", value: $draft.capacity, in: max(1, minPlaces) ... 500).padding(.vertical, 8)
            line
            Toggle("Instant Book", isOn: $draft.instantBook).padding(.vertical, 10)
        }
        .font(.subheadline)
        .foregroundStyle(theme.fg)
        .tint(theme.accent)
        .environment(\.locale, Locale(identifier: "en_GB"))
    }

    private var line: some View { Divider().overlay(theme.border) }
}
