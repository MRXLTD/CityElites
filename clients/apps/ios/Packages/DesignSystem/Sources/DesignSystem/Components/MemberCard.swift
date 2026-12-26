import CoreImage
import CoreImage.CIFilterBuiltins
import SwiftUI

/// The member card shown at the door (the web's MemberPass). Upright on an
/// upright phone: house name and tier on top, then name, handle, card number,
/// member since and the QR code centred under them. Landscape on a turned
/// phone: the same top row, the name block bottom left and the QR bottom right.
/// The QR is bare, in the card's own ink.
public struct MemberCard: View {
    /// A label and value under the name: card number, member since.
    public struct Fact: Hashable, Sendable {
        public let label: String
        public let value: String

        public init(_ label: String, _ value: String) {
            self.label = label
            self.value = value
        }
    }

    @Environment(\.theme) private var theme
    private let house: String
    private let name: String
    private let handle: String
    private let tier: String
    private let facts: [Fact]
    private let code: String
    private let finish: CardFinishTokens?
    private let shimmer: String?
    private let landscape: Bool
    private let elite: Bool

    /// `shimmer`: matte, sheen, holo or glitter (nil = none, for thumbnails).
    /// `elite`: the crown stands before the tier (user decision 2026-12-26).
    public init(house: String, name: String, handle: String, tier: String, facts: [Fact], code: String, finish: String?, shimmer: String? = nil, landscape: Bool = false, elite: Bool = false) {
        self.elite = elite
        self.shimmer = shimmer
        self.house = house
        self.name = name
        self.handle = handle
        self.tier = tier
        self.facts = facts
        self.code = code
        self.finish = Tokens.cardFinishes.first { $0.name == finish }
        self.landscape = landscape
    }

    /// Credit-card proportions, turned with the phone.
    public static let ratio: CGFloat = 1.586

    public var body: some View {
        let ink = finish?.ink.color ?? theme.onMemberCard
        let shape = TokenShape(theme.radius.member)
        VStack(alignment: .leading, spacing: 0) {
            HStack(alignment: .firstTextBaseline) {
                Text(house.uppercased())
                    .font(Typography.display(landscape ? 18 : 20, cssWeight: 500, theme: theme))
                    .tracking(-0.5)
                    .lineLimit(1)
                Spacer(minLength: 12)
                // The tier as plain text (user decision 2026-11-20).
                HStack(spacing: 6) {
                    if elite { LogoMark(crown: ink, bar: ink).frame(height: 11) }
                    Text(tier).controlLabel(size: 11)
                }
            }
            Spacer(minLength: 16)
            if landscape {
                HStack(alignment: .bottom, spacing: 20) {
                    identity
                    Spacer(minLength: 0)
                    QRCodeView(code, ink: ink)
                        .frame(width: codeSide, height: codeSide)
                }
            } else {
                VStack(alignment: .leading, spacing: 24) {
                    identity
                    QRCodeView(code, ink: ink)
                        .frame(width: codeSide, height: codeSide)
                        .frame(maxWidth: .infinity)
                }
            }
        }
        .foregroundStyle(ink)
        .padding(padding)
        .aspectRatio(landscape ? Self.ratio : 1 / Self.ratio, contentMode: .fit)
        .background {
            ZStack {
                // The shadow belongs to the card's shape only, not to its text.
                shape
                    .fill((finish?.background ?? theme.tokens.memberCard).gradient)
                    .overlay { if let finish { CardFinishGlow(finish).clipShape(shape) } }
                    .shadow(theme.tokens.shadow.lg, theme: theme)
                // The light lies under the words and the code.
                if let shimmer, let finish = finish ?? Tokens.cardFinishes.first {
                    GeometryReader { geo in
                        CardShimmer(shimmer, finish: finish, seed: handle, quiet: codeFrame(in: geo.size)).clipShape(shape)
                    }
                }
            }
        }
        .overlay { shape.strokeBorder(theme.border, lineWidth: 1) }
        .accessibilityElement(children: .combine)
    }

    private var padding: CGFloat { landscape ? 28 : 24 }
    private var codeSide: CGFloat { landscape ? 84 : 120 }

    /// Where the QR code stands: at the foot, in the middle or on the right.
    private func codeFrame(in size: CGSize) -> CGRect {
        let x = landscape ? size.width - padding - codeSide : (size.width - codeSide) / 2
        return CGRect(x: x, y: size.height - padding - codeSide, width: codeSide, height: codeSide)
    }

    private var identity: some View {
        VStack(alignment: .leading, spacing: landscape ? 12 : 20) {
            VStack(alignment: .leading, spacing: landscape ? 4 : 8) {
                Text(name)
                    .displayFont(landscape ? 28 : 30)
                    .lineLimit(1)
                    .minimumScaleFactor(0.6)
                Text("@\(handle)")
                    .font((landscape ? Font.footnote : .subheadline).weight(.semibold))
                    .opacity(0.7)
            }
            // Never cut short: on a small card (a preview, an SE) the facts shrink.
            HStack(alignment: .top, spacing: landscape ? 20 : 32) {
                ForEach(facts, id: \.self) { fact in
                    VStack(alignment: .leading, spacing: 4) {
                        Text(fact.label)
                            .controlLabel(size: 10)
                            .opacity(0.7)
                            .lineLimit(1)
                            .minimumScaleFactor(0.6)
                        Text(fact.value)
                            .font(Typography.display(16, cssWeight: 500, theme: theme, relativeTo: .body))
                            .tracking(0.5)
                            .lineLimit(1)
                            .minimumScaleFactor(0.6)
                    }
                    .fixedSize(horizontal: false, vertical: true)
                }
            }
        }
    }
}

/// A bare QR code in one colour (no quiet-zone box), like the web's
/// `QrCode bare`. Error correction L keeps it small; the text is
/// upper-cased so a URL fits the compact alphanumeric mode.
public struct QRCodeView: View {
    private let image: CGImage?
    private let ink: Color

    public init(_ text: String, ink: Color) {
        self.ink = ink
        self.image = Self.make(text.uppercased())
    }

    public var body: some View {
        if let image {
            Image(decorative: image, scale: 1)
                .resizable()
                .interpolation(.none)
                .renderingMode(.template)
                .foregroundStyle(ink)
                .aspectRatio(1, contentMode: .fit)
        } else {
            Image(systemName: "qrcode")
                .resizable()
                .foregroundStyle(ink)
        }
    }

    /// Modules opaque, background transparent, so it takes any colour.
    private static func make(_ text: String) -> CGImage? {
        let generator = CIFilter.qrCodeGenerator()
        generator.message = Data(text.utf8)
        generator.correctionLevel = "L"
        guard let output = generator.outputImage else { return nil }
        let invert = CIFilter.colorInvert()
        invert.inputImage = output
        let alpha = CIFilter.maskToAlpha()
        alpha.inputImage = invert.outputImage
        guard let masked = alpha.outputImage else { return nil }
        // The generator adds a 1-module margin on each side; drop it.
        let crop = masked.cropped(to: masked.extent.insetBy(dx: 1, dy: 1))
        return CIContext().createCGImage(crop, from: crop.extent)
    }
}
