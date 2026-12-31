import Observation
import SwiftUI
import UIKit

/// Glass, by iOS version (user decision 2026-12-17): Apple's Liquid Glass on
/// iOS 26 and later, frosted glass (blur material + the theme's tint) before.
/// Screens never check the iOS version themselves; they use these.
public extension View {
    /// A glass surface in the given shape, e.g. a toast, a tag over a photo, a round button.
    @ViewBuilder
    func glassSurface<S: InsettableShape>(_ shape: S, tint: Color? = nil, interactive: Bool = false) -> some View {
        if #available(iOS 26.0, *) {
            self.glassEffect(Glass.regular.tint(tint).interactive(interactive), in: shape)
        } else {
            self.modifier(FrostedGlass(shape: shape, tint: tint))
        }
    }

    /// Glass on a photo is dark in light mode too: iOS would make it pale there, and the
    /// words on it could not be read.
    @ViewBuilder
    func darkOnPhoto(_ onPhoto: Bool) -> some View {
        if onPhoto { environment(\.colorScheme, .dark) } else { self }
    }

    /// Something to choose, as glass: chosen it is in the accent, never a solid block
    /// of it (user decision 2026-12-30), as the tab bar shows its open page.
    func choiceGlass<S: InsettableShape>(_ shape: S, on: Bool) -> some View {
        modifier(ChoiceGlass(shape: shape, isOn: on))
    }

    /// A box to tick, as glass without any colour: ticked it is only a little lighter.
    func neutralGlass<S: InsettableShape>(_ shape: S, on: Bool) -> some View {
        modifier(NeutralGlass(shape: shape, isOn: on))
    }

    /// The bottom tab bar's look on iOS 17–25: always frosted, never clear.
    /// On iOS 26 and later the system's Liquid Glass bar is left as it is.
    /// Apply to each tab's content, as SwiftUI requires.
    @ViewBuilder
    func frostedTabBar() -> some View {
        if #available(iOS 26.0, *) {
            self
        } else {
            self
                .toolbarBackground(.visible, for: .tabBar)
                .toolbarBackground(.ultraThinMaterial, for: .tabBar)
        }
    }
}

private struct ChoiceGlass<S: InsettableShape>: ViewModifier {
    @Environment(\.theme) private var theme
    let shape: S
    let isOn: Bool

    func body(content: Content) -> some View {
        content
            .foregroundStyle(isOn ? theme.accent : theme.fg)
            .glassSurface(shape, tint: isOn ? theme.action.opacity(theme.isDark ? 0.16 : 0.35) : nil, interactive: true)
            .overlay { shape.strokeBorder(isOn ? theme.action.opacity(theme.isDark ? 0.55 : 1) : theme.border, lineWidth: 1).allowsHitTesting(false) }
    }
}

private struct NeutralGlass<S: InsettableShape>: ViewModifier {
    @Environment(\.theme) private var theme
    let shape: S
    let isOn: Bool

    func body(content: Content) -> some View {
        content
            .glassSurface(shape, tint: isOn ? theme.fg.opacity(0.16) : nil, interactive: true)
            .overlay { shape.strokeBorder(theme.fg.opacity(isOn ? 0.5 : 0.35), lineWidth: 1).allowsHitTesting(false) }
    }
}

// MARK: - Headers

/// What a header stands on: the page goes in sharp just below the header and is
/// blurred more and more towards the top of the screen, as it sinks into the
/// bar's colour; no edge anywhere (user decision 2026-12-24, after an example).
/// Our own on every version: iOS 26's fade takes light or dark from the photo
/// beneath it, not from the theme, and the versions before have none.
///
/// `depth`: 0 at the top of the page, where there is nothing to blur, to 1.
public struct HeaderGlass: View, Animatable {
    @Environment(\.theme) private var theme
    @Environment(\.accessibilityReduceTransparency) private var lessTransparency
    private var depth: Double

    public init(depth: Double = 1) {
        self.depth = depth
    }

    public nonisolated var animatableData: Double {
        get { depth }
        set { depth = newValue }
    }

    public var body: some View {
        // How far below the header the page begins to fade.
        let below: CGFloat = 12
        ZStack {
            if !lessTransparency, !isWalkedThrough {
                GrowingBlur(style: theme.isDark ? .dark : .light, depth: depth)
            }
            LinearGradient(stops: tint, startPoint: .bottom, endPoint: .top)
                .opacity(depth)
        }
        .padding(.bottom, -below)
        .ignoresSafeArea(.container, edges: .top)
        .allowsHitTesting(false)
        .accessibilityHidden(true)
    }

    /// The bar's colour, from nothing at the lower edge: a title stays readable
    /// over a bright photo. Apple's dark blur darkens by itself, more the higher
    /// up, so it needs less of it. Without the blur (Reduce Transparency) it is
    /// the page's own colour.
    private var tint: [Gradient.Stop] {
        let colour: Color = lessTransparency ? theme.bg.opacity(0.92) : theme.surfaceBar
        let shares: [Double] = theme.isDark && !lessTransparency ? [0, 0.3, 0.6, 0.6, 0.5] : [0, 0.4, 0.85, 1, 1]
        let places: [CGFloat] = [0, 0.16, 0.34, 0.55, 1]
        return zip(shares, places).map { share, place in Gradient.Stop(color: colour.opacity(share), location: place) }
    }
}

/// The UI tests (`-journey.calm YES`) go without the blur: Apple's test tool
/// takes a blur held on its way for an animation that has not ended, and waits
/// a minute for it before every tap. Its look is checked in the screenshots.
let isWalkedThrough = UserDefaults.standard.bool(forKey: "journey.calm")

/// Four sheets of Apple's blur over each other. Each begins higher up, is twice
/// as strong as the last and blurs what the ones before it leave (the same
/// numbers as the web's `.ch-header-glass`).
private struct GrowingBlur: UIViewRepresentable {
    let style: UIBlurEffect.Style
    let depth: Double

    func makeUIView(context _: Context) -> BlurSheets { BlurSheets() }
    func updateUIView(_ sheets: BlurSheets, context _: Context) { sheets.show(style, depth: depth) }
}

private final class BlurSheets: UIView {
    private let sheets = [
        BlurSheet(blur: 1, from: 0, to: 0.10),
        BlurSheet(blur: 2, from: 0.08, to: 0.22),
        BlurSheet(blur: 4, from: 0.18, to: 0.40),
        BlurSheet(blur: 8, from: 0.38, to: 0.80),
    ]

    init() {
        super.init(frame: .zero)
        isUserInteractionEnabled = false
        sheets.forEach(addSubview)
        NotificationCenter.default.addObserver(self, selector: #selector(again), name: UIApplication.willEnterForegroundNotification, object: nil)
        NotificationCenter.default.addObserver(self, selector: #selector(rest), name: UIApplication.didEnterBackgroundNotification, object: nil)
    }

    @available(*, unavailable)
    required init?(coder _: NSCoder) { fatalError("Made in code only") }

    override func layoutSubviews() {
        super.layoutSubviews()
        sheets.forEach { $0.frame = bounds }
    }

    func show(_ style: UIBlurEffect.Style, depth: Double) {
        sheets.forEach { $0.show(style, depth: depth) }
    }

    @objc private func again() { sheets.forEach { $0.hold() } }

    /// In the background iOS ends every change that is held on its way: the blur was whole in the
    /// picture it takes of the app, and seen for a moment when the app came back (until 0.20.0).
    @objc private func rest() { sheets.forEach { $0.letGo() } }

    /// A page that slides in is laid out in the middle of that slide: its blur is
    /// held once more when the slide is over.
    override func didMoveToWindow() {
        super.didMoveToWindow()
        guard window != nil else { return }
        Task { @MainActor [weak self] in
            guard let self, let slide = self.owner?.transitionCoordinator else { return }
            slide.animate(alongsideTransition: nil) { [weak self] _ in self?.again() }
        }
    }

    private var owner: UIViewController? {
        var next: UIResponder? = self
        while let current = next {
            if let controller = current as? UIViewController { return controller }
            next = current.next
        }
        return nil
    }
}

/// Apple's blur at part of its strength. iOS has no public way to ask for less
/// than all of it, but the change from none to all can be held on the way.
/// `blur` is in points, as in CSS. `from` and `to`: where the sheet begins and
/// where it is whole, as parts of its height from the bottom up. The mask must
/// be the sheet's own: a mask or an opacity on a view around it takes the blur
/// away (Apple's documentation).
private final class BlurSheet: UIVisualEffectView {
    private let blur: CGFloat
    private let from: CGFloat
    private let to: CGFloat
    private var style: UIBlurEffect.Style?
    private var depth: CGFloat = 0
    private var held: UIViewPropertyAnimator?
    private var heldSize: CGSize = .zero

    init(blur: CGFloat, from: CGFloat, to: CGFloat) {
        self.blur = blur
        self.from = from
        self.to = to
        super.init(effect: nil)
        isUserInteractionEnabled = false
    }

    @available(*, unavailable)
    required init?(coder _: NSCoder) { fatalError("Made in code only") }

    /// The part of the whole: all of `.dark` blurs by 20 points, all of `.light` by 30 (measured on iOS 18 and 26).
    private var part: CGFloat { blur / (style == .light ? 30 : 20) * depth }

    func show(_ style: UIBlurEffect.Style, depth: Double) {
        let same = style == self.style
        self.style = style
        self.depth = depth
        if same, depth > 0, let held { held.fractionComplete = part } else if depth > 0 || held != nil || !same { hold() }
    }

    /// Size, mask, blur, in this order: a mask given to a blur that is already
    /// held is not kept to, and the sheet ends in a hard line. iOS lets go of a
    /// held change when the view leaves the screen or the app the foreground:
    /// it is taken up anew then. While a page slides in, iOS has animations off,
    /// and a change made then is there at once and whole: an even grey sheet that
    /// ends in a hard line (App settings, until 0.11.0). So they are on in here.
    func hold() {
        letGo()
        heldSize = bounds.size
        // At the top of a page there is nothing to blur, so there is nothing to hold either.
        guard window != nil, let style, depth > 0, bounds.width > 0, bounds.height > 0 else { return }
        let animates = UIView.areAnimationsEnabled
        UIView.setAnimationsEnabled(true)
        defer { UIView.setAnimationsEnabled(animates) }
        let ramp = UIImageView(image: ramp(height: bounds.height))
        ramp.frame = bounds
        mask = ramp
        let change = UIViewPropertyAnimator(duration: 1, curve: .linear) { [weak self] in
            self?.effect = UIBlurEffect(style: style)
        }
        change.pausesOnCompletion = true
        change.fractionComplete = part
        held = change
    }

    func letGo() {
        held?.stopAnimation(true)
        held = nil
        effect = nil
    }

    override func didMoveToWindow() {
        super.didMoveToWindow()
        if window == nil { letGo() } else { hold() }
    }

    override func layoutSubviews() {
        super.layoutSubviews()
        if bounds.size != heldSize { hold() }
    }

    private func ramp(height: CGFloat) -> UIImage {
        UIGraphicsImageRenderer(size: CGSize(width: 1, height: height)).image { context in
            let colours = [UIColor.clear.cgColor, UIColor.black.cgColor] as CFArray
            guard let gradient = CGGradient(colorsSpace: nil, colors: colours, locations: [0, 1]) else { return }
            context.cgContext.drawLinearGradient(
                gradient,
                start: CGPoint(x: 0, y: height * (1 - from)),
                end: CGPoint(x: 0, y: height * (1 - to)),
                options: .drawsAfterEndLocation
            )
        }
    }
}

/// How far each page under a header has moved up behind it, up to where the
/// header has got its small size. An object of its own, read by the header
/// alone: scrolling never redraws the page.
@MainActor
@Observable
public final class ScrollDepths {
    /// Over how much scrolling a title and the tabs below it get smaller.
    nonisolated static let way: CGFloat = 56
    private var values: [AnyHashable: CGFloat] = [:]

    public init() {}

    func report(_ points: CGFloat, page: AnyHashable = 0) {
        let moved: CGFloat = min(max(points, 0), Self.way)
        if values[page] != moved { values[page] = moved }
    }

    /// 0 to 1, over the first points already: the glass comes in.
    func depth(_ page: AnyHashable = 0) -> Double { Double(min((values[page] ?? 0) / 20, 1)) }

    /// 0 to 1: from the header's large size to its small one.
    func small(_ page: AnyHashable = 0) -> CGFloat { (values[page] ?? 0) / Self.way }
}

/// The header's glass for the open page.
struct FollowingGlass: View {
    let depths: ScrollDepths
    var page: AnyHashable = 0

    var body: some View {
        HeaderGlass(depth: depths.depth(page))
            .animation(.easeOut(duration: 0.2), value: page)
    }
}

public extension View {
    /// Glass from the top of the screen down to where the page starts: behind
    /// the clock, and behind the system's bar on a page that has one. Apply it
    /// to the page's scroll view.
    func topGlass() -> some View {
        modifier(TopGlass())
    }
}

private struct TopGlass: ViewModifier {
    @State private var depths = ScrollDepths()

    func body(content: Content) -> some View {
        content
            .passesBehindHeader { depths.report($0) }
            .overlay(alignment: .top) { FollowingGlass(depths: depths).frame(height: 0) }
    }
}

extension View {
    /// For the scroll view of a page under our glass: reports how far it has
    /// moved up behind it, and leaves out the system's own (iOS 26's fade, the bar's grey before).
    func passesBehindHeader(_ report: @escaping (CGFloat) -> Void) -> some View {
        reportsScroll(report).withoutSystemFade()
    }

    @ViewBuilder
    private func reportsScroll(_ report: @escaping (CGFloat) -> Void) -> some View {
        if #available(iOS 18.0, *) {
            onScrollGeometryChange(for: CGFloat.self) { scroll in
                let moved: CGFloat = scroll.contentOffset.y + scroll.contentInsets.top
                return min(max(moved, 0), ScrollDepths.way)
            } action: { _, moved in
                report(moved)
            }
        } else {
            background { ScrollWatch(report: report) }
        }
    }

    @ViewBuilder
    private func withoutSystemFade() -> some View {
        if #available(iOS 26.0, *) {
            scrollEdgeEffectHidden(true, for: .top)
        } else {
            toolbarBackground(.hidden, for: .navigationBar)
        }
    }
}

/// iOS 17 does not tell how far a page has scrolled, but the scroll view under
/// it does. Put behind the page: the first scroll view beside it is the page's.
struct ScrollWatch: UIViewRepresentable {
    let report: (CGFloat) -> Void

    func makeUIView(context _: Context) -> Watcher { Watcher() }
    func updateUIView(_ watcher: Watcher, context _: Context) { watcher.report = report }

    final class Watcher: UIView {
        var report: ((CGFloat) -> Void)?
        private weak var page: UIScrollView?
        private var watching: NSKeyValueObservation?

        override init(frame: CGRect) {
            super.init(frame: frame)
            isUserInteractionEnabled = false
        }

        @available(*, unavailable)
        required init?(coder _: NSCoder) { fatalError("Made in code only") }

        override func didMoveToWindow() {
            super.didMoveToWindow()
            if window != nil { Task { @MainActor [weak self] in self?.find() } }
        }

        private func find() {
            if let found = Self.nearest(to: self) { watch(found) }
        }

        static func nearest(to view: UIView) -> UIScrollView? {
            var around: UIView? = view.superview
            while let view = around {
                if let found = scrollView(in: view) { return found }
                around = view.superview
            }
            return nil
        }

        private static func scrollView(in view: UIView) -> UIScrollView? {
            for child in view.subviews {
                if let found = child as? UIScrollView { return found }
                if let found = scrollView(in: child) { return found }
            }
            return nil
        }

        private func watch(_ found: UIScrollView) {
            guard found !== page else { return }
            page = found
            watching = found.observe(\.contentOffset, options: [.initial, .new]) { [weak self] scroll, _ in
                MainActor.assumeIsolated {
                    self?.report?(scroll.contentOffset.y + scroll.adjustedContentInset.top)
                }
            }
        }
    }
}

private struct FrostedGlass<S: InsettableShape>: ViewModifier {
    @Environment(\.theme) private var theme
    let shape: S
    let tint: Color?

    func body(content: Content) -> some View {
        content
            .background {
                ZStack {
                    shape.fill(.ultraThinMaterial)
                    shape.fill(tint ?? theme.surfaceGlass.opacity(0.35))
                }
            }
            .overlay {
                shape.strokeBorder(theme.border, lineWidth: 0.5)
            }
    }
}
