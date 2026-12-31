import SwiftUI

/// A page that is still loading shows its own layout in grey, with a light that
/// passes over it, and is filled in where it stands: never an empty page with a
/// spinner (user decision 2026-12-30). `Loading` holds the shapes of one page;
/// what is already known (titles, tabs, pills) stays outside it.
public struct Loading<Shapes: View>: View {
    @Environment(\.theme) private var theme
    @Environment(\.accessibilityReduceMotion) private var calm
    private let shapes: Shapes

    public init(@ViewBuilder _ shapes: () -> Shapes) {
        self.shapes = shapes()
    }

    public var body: some View {
        shapes
            .overlay { light.mask { shapes }.allowsHitTesting(false) }
            .accessibilityElement(children: .ignore)
            .accessibilityLabel(tr("Loading"))
    }

    /// One light for all of them, by the clock, so two groups on a page shine together.
    private var light: some View {
        // Apple's test tool waits for whatever moves, so in its walks nothing does.
        TimelineView(.animation(minimumInterval: 1 / 40, paused: calm || isWalkedThrough)) { time in
            let turn: Double = time.date.timeIntervalSinceReferenceDate.truncatingRemainder(dividingBy: 1.7) / 1.7
            GeometryReader { place in
                let wide: CGFloat = max(place.size.width, 1)
                LinearGradient(colors: [theme.fg.opacity(0), theme.fg.opacity(theme.isDark ? 0.1 : 0.07), theme.fg.opacity(0)], startPoint: .topLeading, endPoint: .bottomTrailing)
                    .frame(width: wide * 0.8, height: place.size.height)
                    .offset(x: wide * CGFloat(turn * 2.4 - 0.9))
            }
        }
    }
}

/// A line of words to come, or anything else with a size.
public struct Bone: View {
    @Environment(\.theme) private var theme
    private let width: CGFloat?
    private let height: CGFloat
    private let radius: CGFloat?

    /// Without a `width` it is as wide as there is room.
    public init(_ width: CGFloat? = nil, height: CGFloat = 12, radius: CGFloat? = nil) {
        self.width = width
        self.height = height
        self.radius = radius
    }

    public var body: some View {
        TokenShape(Double(radius ?? height / 2))
            .fill(theme.surfaceRaised)
            .frame(width: width, height: height)
            .frame(maxWidth: width == nil ? .infinity : nil)
    }
}

/// A card, a tile or a group of rows to come: its own surface and edge, and what stands on it.
public struct BoneCard<Content: View>: View {
    @Environment(\.theme) private var theme
    private let height: CGFloat?
    private let ratio: CGFloat?
    private let padding: CGFloat
    private let place: Alignment
    private let content: Content

    public init(height: CGFloat? = nil, ratio: CGFloat? = nil, padding: CGFloat = 16, place: Alignment = .bottomLeading, @ViewBuilder content: () -> Content) {
        self.height = height
        self.ratio = ratio
        self.padding = padding
        self.place = place
        self.content = content()
    }

    public var body: some View {
        sized
            .overlay(alignment: place) { if fixed { content.padding(padding) } }
            .clipShape(TokenShape(theme.radius.lg))
            .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
    }

    private var fixed: Bool { height != nil || ratio != nil }

    @ViewBuilder
    private var sized: some View {
        if let ratio {
            theme.surface.aspectRatio(ratio, contentMode: .fit)
        } else if let height {
            theme.surface.frame(height: height)
        } else {
            content.padding(padding).frame(maxWidth: .infinity, alignment: place).background(theme.surface)
        }
    }
}

/// Lines of different lengths, as real ones are.
private func pick(_ widths: [CGFloat], _ at: Int) -> CGFloat { widths[at % widths.count] }

// MARK: - What pages are made of

/// Invitations and bookings to come, as large cards or small ones two in a row (`PhotoCard`).
public struct LoadingCards: View {
    private let count: Int
    private let isSmall: Bool

    public init(_ count: Int = 3, small: Bool = false) {
        self.count = count
        isSmall = small
    }

    public var body: some View {
        Loading {
            LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 12), count: isSmall ? 2 : 1), spacing: isSmall ? 20 : 14) {
                ForEach(0 ..< count, id: \.self) { _ in card }
            }
        }
    }

    @ViewBuilder
    private var card: some View {
        if isSmall {
            VStack(alignment: .leading, spacing: 8) {
                BoneCard(ratio: 8 / 5) { EmptyView() }
                Bone(124, height: 15)
                Bone(84, height: 11)
            }
        } else {
            LoadingCards.large
        }
    }

    fileprivate static var large: some View {
        BoneCard(ratio: 2) {
            VStack(alignment: .leading, spacing: 10) {
                Bone(110, height: 10)
                Bone(210, height: 20)
                Bone(150, height: 12)
            }
        }
    }
}

/// Rows to come on one raised surface, or each on a card of its own (the Inbox).
public struct LoadingRows: View {
    public enum Lead { case none, round, photo }

    @Environment(\.theme) private var theme
    private let count: Int
    private let lead: Lead
    private let title: CGFloat?

    /// `title`: the width of the group's own title above it.
    public init(_ count: Int = 4, lead: Lead = .none, title: CGFloat? = nil) {
        self.count = count
        self.lead = lead
        self.title = title
    }

    public var body: some View {
        Loading {
            VStack(alignment: .leading, spacing: 12) {
                if let title { Bone(title, height: 10).padding(.leading, 16) }
                if lead == .photo {
                    ForEach(0 ..< count, id: \.self) { row in BoneCard(padding: 12) { line(row) } }
                } else {
                    BoneCard(padding: 0) {
                        VStack(spacing: 0) {
                            ForEach(0 ..< count, id: \.self) { row in
                                if row > 0 { theme.border.frame(height: 1).padding(.leading, 16) }
                                line(row).padding(16)
                            }
                        }
                    }
                }
            }
        }
    }

    private func line(_ row: Int) -> some View {
        HStack(spacing: lead == .photo ? 20 : 14) {
            switch lead {
            case .none: EmptyView()
            case .round: Bone(44, height: 44)
            case .photo: Bone(80, height: 80, radius: CGFloat(theme.radius.md))
            }
            VStack(alignment: .leading, spacing: 9) {
                Bone(pick([150, 120, 170], row), height: 14)
                Bone(pick([210, 180, 130], row), height: 11)
                if lead == .photo { Bone(pick([130, 170, 150], row), height: 11) }
            }
            Spacer(minLength: 0)
        }
    }
}

/// Lines to come inside a group that is there already (a section of a `List`).
public struct LoadingLines: View {
    private let count: Int

    public init(_ count: Int = 2) { self.count = count }

    public var body: some View {
        Loading {
            VStack(alignment: .leading, spacing: 14) {
                ForEach(0 ..< count, id: \.self) { row in Bone(pick([190, 140, 220], row), height: 13) }
            }
            .padding(.vertical, 8)
            .frame(maxWidth: .infinity, alignment: .leading)
        }
    }
}

/// A map or a photo to come, across the page.
public struct LoadingPlace: View {
    private let height: CGFloat

    public init(height: CGFloat = 220) { self.height = height }

    public var body: some View { Loading { BoneCard(height: height) { EmptyView() } } }
}

/// Fields to come: groups with their titles, a line and a field each.
public struct LoadingForm: View {
    private let groups: [Int]

    /// How many fields each group has.
    public init(_ groups: [Int] = [2, 3, 2]) { self.groups = groups }

    public var body: some View {
        Loading {
            VStack(alignment: .leading, spacing: 28) {
                ForEach(Array(groups.enumerated()), id: \.offset) { at, fields in
                    VStack(alignment: .leading, spacing: 12) {
                        Bone(pick([90, 120, 70], at), height: 10).padding(.leading, 16)
                        BoneCard {
                            VStack(alignment: .leading, spacing: 18) {
                                ForEach(0 ..< fields, id: \.self) { field in
                                    VStack(alignment: .leading, spacing: 8) {
                                        Bone(pick([70, 96, 54], field), height: 10)
                                        Bone(height: 40, radius: 20)
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

/// An invitation or a booking to come: the photo's place, the words at its foot, who
/// it is with, the four answers. `room`: how much of the photo stands above the words.
public struct LoadingDetail: View {
    private let room: CGFloat

    public init(room: CGFloat) { self.room = room }

    public var body: some View {
        Loading {
            VStack(alignment: .leading, spacing: 22) {
                VStack(alignment: .leading, spacing: 12) {
                    Bone(260, height: 32)
                    HStack {
                        Bone(150, height: 15)
                        Spacer(minLength: 0)
                        Bone(96, height: 24)
                    }
                }
                .padding(.top, room)
                HStack(spacing: 12) { Bone(48, height: 48); Bone(150, height: 16) }
                Bone(height: 50, radius: 25)
                ForEach(0 ..< 2, id: \.self) { row in
                    HStack(spacing: 12) {
                        ForEach(0 ..< 2, id: \.self) { at in
                            BoneCard(height: 104, place: .topLeading) {
                                VStack(alignment: .leading, spacing: 12) { Bone(70, height: 10); Bone(pick([96, 116, 84, 104], row * 2 + at), height: 16) }
                            }
                        }
                    }
                }
                VStack(alignment: .leading, spacing: 10) {
                    Bone(130, height: 18)
                    Bone(height: 13)
                    Bone(height: 13)
                    Bone(200, height: 13)
                }
            }
            .padding(.horizontal, 20)
            .padding(.bottom, 32)
        }
    }
}

/// Home's mosaic to come: one large tile, a tall one beside two numbers, two numbers.
/// `wide`: how many wide ones follow (a brand's requests and The Club).
public struct LoadingTiles: View {
    private let wide: Int

    public init(wide: Int = 0) { self.wide = wide }

    public var body: some View {
        Loading {
            VStack(spacing: TileHeight.gap) {
                LoadingCards.large
                HStack(alignment: .top, spacing: TileHeight.gap) {
                    slab(.tall)
                    VStack(spacing: TileHeight.gap) { slab(.number); slab(.number) }
                }
                ForEach(0 ..< wide, id: \.self) { _ in slab(.number) }
                HStack(spacing: TileHeight.gap) { slab(.number); slab(.number) }
            }
        }
    }

    /// The large one alone.
    public struct Large: View {
        public init() {}
        public var body: some View { Loading { LoadingCards.large } }
    }

    private func slab(_ height: TileHeight) -> some View {
        Slab(height: height) {
            VStack(alignment: .leading, spacing: 10) {
                Spacer(minLength: 0)
                Bone(40, height: 22)
                Bone(84, height: 12)
            }
            .padding(16)
            .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .bottomLeading)
        }
    }
}

private struct Slab<Content: View>: View {
    @Environment(\.theme) private var theme
    let height: TileHeight
    @ViewBuilder let content: Content

    var body: some View {
        content.modifier(TileFrame(height: height)).background(theme.surface).modifier(TileEdge())
    }
}

/// People to come, as the Club's square photos, two in a row.
public struct LoadingPortraits: View {
    private let count: Int

    public init(_ count: Int = 6) { self.count = count }

    public var body: some View {
        Loading {
            LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 12), count: 2), spacing: 12) {
                ForEach(0 ..< count, id: \.self) { _ in
                    BoneCard(ratio: 1, padding: 14) {
                        VStack(alignment: .leading, spacing: 8) { Bone(110, height: 15); Bone(80, height: 10) }
                    }
                }
            }
        }
    }
}

/// A profile to come: the big photo's place, the name, the numbers, the two tabs.
/// `room`: how much of the photo stands above the name.
public struct LoadingProfile: View {
    @Environment(\.theme) private var theme
    private let room: CGFloat

    public init(room: CGFloat) { self.room = room }

    public var body: some View {
        Loading {
            VStack(alignment: .leading, spacing: 22) {
                VStack(alignment: .leading, spacing: 12) {
                    Bone(84, height: 24)
                    Bone(230, height: 32)
                    Bone(160, height: 13)
                }
                .padding(.top, room)
                HStack(spacing: 10) { ForEach(0 ..< 3, id: \.self) { _ in Bone(height: 34, radius: 17) } }
                HStack(alignment: .top) {
                    ForEach(0 ..< 3, id: \.self) { column in
                        if column > 0 { Spacer(minLength: 0) }
                        VStack(alignment: .leading, spacing: 9) { Bone(72, height: 9); Bone(52, height: 18) }
                    }
                }
                Bone(height: 32)
                BoneCard(height: 132) { VStack(alignment: .leading, spacing: 10) { Bone(120, height: 10); Bone(220, height: 20) } }
                BoneCard(height: 110) { VStack(alignment: .leading, spacing: 10) { Bone(96, height: 10); Bone(190, height: 16) } }
            }
            .padding(.horizontal, 20)
            .padding(.bottom, 32)
        }
    }
}

/// A conversation to come: bubbles from both sides.
public struct LoadingBubbles: View {
    @Environment(\.theme) private var theme
    private let count: Int

    public init(_ count: Int = 6) { self.count = count }

    public var body: some View {
        Loading {
            VStack(spacing: 12) {
                ForEach(0 ..< count, id: \.self) { at in
                    Bone(pick([210, 150, 240, 190, 120, 230], at), height: pick([44, 44, 64, 44, 44, 84], at), radius: CGFloat(theme.radius.lg))
                        .frame(maxWidth: .infinity, alignment: [1, 3, 4].contains(at) ? .trailing : .leading)
                }
            }
            .padding(.vertical, 12)
        }
    }
}

/// The member's card to come: its own shape, on black whatever the theme.
public struct LoadingMemberCard: View {
    @Environment(\.theme) private var theme
    private let landscape: Bool

    public init(landscape: Bool) { self.landscape = landscape }

    public var body: some View {
        Loading {
            theme.dark.surface
                .aspectRatio(landscape ? MemberCard.ratio : 1 / MemberCard.ratio, contentMode: .fit)
                .clipShape(TokenShape(theme.radius.member))
        }
        .environment(\.theme, theme.dark)
    }
}

/// A text to come (the legal pages).
public struct LoadingText: View {
    public init() {}

    public var body: some View {
        Loading {
            VStack(alignment: .leading, spacing: 30) {
                ForEach(0 ..< 4, id: \.self) { block in
                    VStack(alignment: .leading, spacing: 11) {
                        Bone(pick([170, 220, 130, 190], block), height: 20).padding(.bottom, 5)
                        Bone(height: 12)
                        Bone(height: 12)
                        Bone(height: 12)
                        Bone(pick([240, 150, 280, 200], block), height: 12)
                    }
                }
            }
        }
    }
}

/// The app before it knows who is here: Home's layout above the tab bar's place.
public struct LoadingHome: View {
    @Environment(\.theme) private var theme

    public init() {}

    public var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 14) {
                Loading {
                    HStack(spacing: 10) {
                        Bone(170, height: 30)
                        Spacer(minLength: 0)
                        Bone(44, height: 44)
                        Bone(44, height: 44)
                    }
                    .frame(height: 56)
                }
                LoadingTiles()
            }
            .padding(.horizontal, 20)
        }
        .scrollDisabled(true)
        .safeAreaInset(edge: .bottom) {
            // The tab bar's place.
            Loading { Bone(height: 60) }.padding(.horizontal, 24)
        }
        .background(theme.bg)
    }
}

public extension View {
    /// A placeholder in the place of a `List`'s sections: it brings its own surfaces.
    func inListRow() -> some View {
        listRowBackground(Color.clear).listRowInsets(EdgeInsets()).listRowSeparator(.hidden)
    }
}
