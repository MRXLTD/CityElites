import SwiftUI

/// Namespace for the generated tokens (Generated/Tokens.swift).
public enum Tokens {}

/// An sRGB colour with alpha, 0...1.
public struct RGBA: Sendable, Hashable {
    public let r: Double
    public let g: Double
    public let b: Double
    public let a: Double

    public init(_ r: Double, _ g: Double, _ b: Double, _ a: Double = 1) {
        self.r = r
        self.g = g
        self.b = b
        self.a = a
    }

    public var color: Color { Color(.sRGB, red: r, green: g, blue: b, opacity: a) }
    public var uiColor: UIColor { UIColor(red: r, green: g, blue: b, alpha: a) }
}

/// A colour that is either fixed or follows the accent (the web's color-mix with --ch-color-action).
public enum ColorRef: Sendable, Hashable {
    case fixed(RGBA)
    case action(opacity: Double)
}

public struct GradientStop: Sendable, Hashable {
    public let color: RGBA
    public let location: Double

    public init(_ color: RGBA, _ location: Double) {
        self.color = color
        self.location = location
    }
}

/// A CSS linear gradient: angle in CSS degrees (0 = to top, 90 = to right, 180 = to bottom).
public struct LinearGradientToken: Sendable, Hashable {
    public let angle: Double
    public let stops: [GradientStop]

    public init(angle: Double, stops: [GradientStop]) {
        self.angle = angle
        self.stops = stops
    }

    public var gradient: LinearGradient {
        let rad = angle * .pi / 180
        let dx = sin(rad) / 2
        let dy = -cos(rad) / 2
        return LinearGradient(
            stops: stops.map { Gradient.Stop(color: $0.color.color, location: $0.location) },
            startPoint: UnitPoint(x: 0.5 - dx, y: 0.5 - dy),
            endPoint: UnitPoint(x: 0.5 + dx, y: 0.5 + dy)
        )
    }
}

public struct ThemeColors: Sendable, Hashable {
    public var bg: RGBA
    public var surface: RGBA
    public var surfaceRaised: RGBA
    public var surfaceGlass: RGBA
    public var surfaceBar: RGBA
    public var border: RGBA
    public var borderStrong: RGBA
    public var fg: RGBA
    public var fgMuted: RGBA
    public var fgSubtle: RGBA
    public var action: RGBA
    public var actionFg: RGBA
    public var accent: RGBA
    public var accentSoft: RGBA
    public var positive: RGBA
    public var negative: RGBA
    public var warning: RGBA
    public var brand: RGBA
    public var badge: RGBA
    public var switchOn: RGBA
    public var focus: RGBA
    public var overlay: RGBA
    public var scrim: RGBA
    public var onPhoto: RGBA
    public var onMemberCard: RGBA
    public var memberCardEdge: RGBA
    public var qrInk: RGBA
    public var qrPaper: RGBA

    public init(
        bg: RGBA, surface: RGBA, surfaceRaised: RGBA, surfaceGlass: RGBA, surfaceBar: RGBA,
        border: RGBA, borderStrong: RGBA, fg: RGBA, fgMuted: RGBA, fgSubtle: RGBA,
        action: RGBA, actionFg: RGBA, accent: RGBA, accentSoft: RGBA,
        positive: RGBA, negative: RGBA, warning: RGBA, brand: RGBA, badge: RGBA, switchOn: RGBA, focus: RGBA,
        overlay: RGBA, scrim: RGBA, onPhoto: RGBA, onMemberCard: RGBA, memberCardEdge: RGBA,
        qrInk: RGBA, qrPaper: RGBA
    ) {
        self.bg = bg
        self.surface = surface
        self.surfaceRaised = surfaceRaised
        self.surfaceGlass = surfaceGlass
        self.surfaceBar = surfaceBar
        self.border = border
        self.borderStrong = borderStrong
        self.fg = fg
        self.fgMuted = fgMuted
        self.fgSubtle = fgSubtle
        self.action = action
        self.actionFg = actionFg
        self.accent = accent
        self.accentSoft = accentSoft
        self.positive = positive
        self.negative = negative
        self.warning = warning
        self.brand = brand
        self.badge = badge
        self.switchOn = switchOn
        self.focus = focus
        self.overlay = overlay
        self.scrim = scrim
        self.onPhoto = onPhoto
        self.onMemberCard = onMemberCard
        self.memberCardEdge = memberCardEdge
        self.qrInk = qrInk
        self.qrPaper = qrPaper
    }
}

/// Corner radii in points. 9999 means "fully round" (a capsule or circle).
public struct ThemeRadii: Sendable, Hashable {
    public let sm: Double
    public let md: Double
    public let lg: Double
    public let xl: Double
    public let pill: Double
    public let control: Double
    public let round: Double
    public let member: Double

    public init(sm: Double, md: Double, lg: Double, xl: Double, pill: Double, control: Double, round: Double, member: Double) {
        self.sm = sm
        self.md = md
        self.lg = lg
        self.xl = xl
        self.pill = pill
        self.control = control
        self.round = round
        self.member = member
    }
}

public struct ThemeType: Sendable, Hashable {
    public let displayWeight: Int
    public let controlUppercase: Bool
    public let controlTrackingEm: Double
    public let controlWeight: Int

    public init(displayWeight: Int, controlUppercase: Bool, controlTrackingEm: Double, controlWeight: Int) {
        self.displayWeight = displayWeight
        self.controlUppercase = controlUppercase
        self.controlTrackingEm = controlTrackingEm
        self.controlWeight = controlWeight
    }
}

public struct ShadowToken: Sendable, Hashable {
    public let x: Double
    public let y: Double
    public let blur: Double
    public let spread: Double
    public let color: ColorRef

    public init(x: Double, y: Double, blur: Double, spread: Double, color: ColorRef) {
        self.x = x
        self.y = y
        self.blur = blur
        self.spread = spread
        self.color = color
    }
}

public struct ThemeShadows: Sendable, Hashable {
    public let sm: ShadowToken
    public let md: ShadowToken
    public let lg: ShadowToken
    public let glow: ShadowToken

    public init(sm: ShadowToken, md: ShadowToken, lg: ShadowToken, glow: ShadowToken) {
        self.sm = sm
        self.md = md
        self.lg = lg
        self.glow = glow
    }
}

public struct ThemeBlur: Sendable, Hashable {
    public let sm: Double
    public let md: Double
    public let lg: Double

    public init(sm: Double, md: Double, lg: Double) {
        self.sm = sm
        self.md = md
        self.lg = lg
    }
}

/// Durations in seconds.
public struct ThemeMotion: Sendable, Hashable {
    public let fast: Double
    public let base: Double
    public let slow: Double

    public init(fast: Double, base: Double, slow: Double) {
        self.fast = fast
        self.base = base
        self.slow = slow
    }
}

public struct ThemeTokens: Sendable, Hashable {
    public let name: String
    public let label: String
    public let isDark: Bool
    public let colors: ThemeColors
    public let actionGradient: LinearGradientToken
    public let memberCard: LinearGradientToken
    /// Headings' font family; nil = the system font. Body text is always the system font on iOS.
    public let displayFamily: String?
    public let radius: ThemeRadii
    public let type: ThemeType
    public let shadow: ThemeShadows
    public let blur: ThemeBlur
    public let motion: ThemeMotion

    public init(
        name: String, label: String, isDark: Bool, colors: ThemeColors,
        actionGradient: LinearGradientToken, memberCard: LinearGradientToken, displayFamily: String?,
        radius: ThemeRadii, type: ThemeType, shadow: ThemeShadows, blur: ThemeBlur, motion: ThemeMotion
    ) {
        self.name = name
        self.label = label
        self.isDark = isDark
        self.colors = colors
        self.actionGradient = actionGradient
        self.memberCard = memberCard
        self.displayFamily = displayFamily
        self.radius = radius
        self.type = type
        self.shadow = shadow
        self.blur = blur
        self.motion = motion
    }
}

public struct AccentScheme: Sendable, Hashable {
    public let fill: RGBA
    public let onFill: RGBA
    public let text: RGBA
    public let soft: RGBA

    public init(fill: RGBA, onFill: RGBA, text: RGBA, soft: RGBA) {
        self.fill = fill
        self.onFill = onFill
        self.text = text
        self.soft = soft
    }
}

public struct AccentTokens: Sendable, Hashable, Identifiable {
    public let name: String
    public let label: String
    public let swatch: RGBA
    public let dark: AccentScheme
    public let light: AccentScheme

    public var id: String { name }

    public init(name: String, label: String, swatch: RGBA, dark: AccentScheme, light: AccentScheme) {
        self.name = name
        self.label = label
        self.swatch = swatch
        self.dark = dark
        self.light = light
    }
}

/// The colours of the light on one finish (cardFoil.ts on the web), each `0xRRGGBBAA`.
public struct CardLightTokens: Sendable, Hashable {
    /// A dark card with light ink: light on it is milder.
    public let dark: Bool
    /// One band of the Holo's light, edge to edge: softly over the card, and through its lines.
    public let wash: [UInt32]
    public let line: [UInt32]
    /// The Glitter's facets.
    public let deep: UInt32
    public let bright: UInt32

    public init(dark: Bool, wash: [UInt32], line: [UInt32], deep: UInt32, bright: UInt32) {
        self.dark = dark
        self.wash = wash
        self.line = line
        self.deep = deep
        self.bright = bright
    }
}

public struct CardFinishTokens: Sendable, Hashable, Identifiable {
    public let name: String
    public let label: String
    /** The status that unlocks it: member, insider, club or city_elite. */
    public let status: String
    public let background: LinearGradientToken
    /** A radial glow from the bottom right corner, when the finish has one. */
    public let glow: RGBA?
    public let ink: RGBA
    public let edge: RGBA
    /** What the Holo and the Glitter look like on it. */
    public let light: CardLightTokens

    public var id: String { name }

    public init(name: String, label: String, status: String, background: LinearGradientToken, glow: RGBA? = nil, ink: RGBA, edge: RGBA, light: CardLightTokens) {
        self.name = name
        self.label = label
        self.status = status
        self.background = background
        self.glow = glow
        self.ink = ink
        self.edge = edge
        self.light = light
    }
}
