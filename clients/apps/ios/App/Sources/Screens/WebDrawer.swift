import DesignSystem
import SwiftUI
import UIKit
import WebKit

/// Every web link opens in a drawer over the app, never in Safari (user decision 2026-12-31,
/// after Instagram's): a round X, the address, a round button to load it again and "…".
/// `MainApp` hands it to every `openURL` and `Link`; what isn't a web page stays iOS's own.
@MainActor
enum WebDrawer {
    /// Where the pages keep what they remember: in memory, for this member alone.
    private(set) static var store = WKWebsiteDataStore.nonPersistent()

    /// Somebody else may log in next.
    static func forget() { store = .nonPersistent() }

    static func open(_ url: URL, _ appearance: AppearanceStore) -> OpenURLAction.Result {
        guard ["http", "https"].contains(url.scheme?.lowercased() ?? ""), url.host() != "maps.apple.com" else { return .systemAction }
        Task {
            // The way there belongs in the app that leads the way, where it is installed.
            if isWay(url), await UIApplication.shared.open(url, options: [.universalLinksOnly: true]) { return }
            await show(url, appearance)
        }
        return .handled
    }

    private static func isWay(_ url: URL) -> Bool {
        url.host() == "waze.com" || (url.host() == "www.google.com" && url.path().hasPrefix("/maps"))
    }

    private static func show(_ url: URL, _ appearance: AppearanceStore) async {
        // The question it was chosen in may still be on its way out.
        for _ in 0 ..< 20 {
            if let page = front() { return present(url, on: page, appearance) }
            try? await Task.sleep(for: .milliseconds(100))
        }
    }

    /// Over whatever is open, a sheet as well: SwiftUI's own `.sheet` could not do that from one place.
    private static func present(_ url: URL, on page: UIViewController, _ appearance: AppearanceStore) {
        let tab = WebTab(url)
        let close: @MainActor () -> Void = { [weak page] in page?.dismiss(animated: true) }
        let drawer = UIHostingController(rootView: Themed(appearance) { WebDrawerPage(tab: tab, close: close) })
        drawer.modalPresentationStyle = .pageSheet
        drawer.overrideUserInterfaceStyle = page.traitCollection.userInterfaceStyle
        drawer.sheetPresentationController?.detents = [.large()]
        page.present(drawer, animated: true)
    }

    /// The page in front; none while one is leaving or a question is asked.
    private static func front() -> UIViewController? {
        let scenes = UIApplication.shared.connectedScenes.compactMap { $0 as? UIWindowScene }
        guard var page = scenes.first?.keyWindow?.rootViewController else { return nil }
        while let next = page.presentedViewController {
            if next.isBeingDismissed || next is UIAlertController { return nil }
            page = next
        }
        return page
    }
}

extension Notification.Name {
    /// Something was paid or changed on Stripe's pages.
    static let planPaid = Notification.Name("planPaid")
}

/// One page in the drawer.
@MainActor
@Observable
final class WebTab: NSObject, WKNavigationDelegate, WKUIDelegate {
    /// How Stripe's pages end (`Billing::page()`): paid, something changed, or neither.
    enum Ending { case paid, changed, left }

    private(set) var url: URL
    private(set) var progress = 0.0
    private(set) var isLoading = true
    private(set) var failed = false
    private(set) var ending: Ending?
    @ObservationIgnored let web: WKWebView
    @ObservationIgnored private var watching: [NSKeyValueObservation] = []

    init(_ url: URL) {
        self.url = url
        let setup = WKWebViewConfiguration()
        setup.websiteDataStore = WebDrawer.store
        setup.allowsInlineMediaPlayback = true
        // A page never stops the music somebody listens to by itself.
        setup.mediaTypesRequiringUserActionForPlayback = .all
        web = WKWebView(frame: .zero, configuration: setup)
        super.init()
        // Until there is a page the drawer's own colour shows, never a white flash.
        web.isOpaque = false
        web.allowsBackForwardNavigationGestures = true
        web.navigationDelegate = self
        web.uiDelegate = self
        watching = [
            web.observe(\.estimatedProgress) { [weak self] web, _ in
                MainActor.assumeIsolated { self?.progress = web.estimatedProgress }
            },
            web.observe(\.isLoading) { [weak self] web, _ in
                MainActor.assumeIsolated { self?.isLoading = web.isLoading }
            },
            web.observe(\.url) { [weak self] web, _ in
                MainActor.assumeIsolated { if let now = web.url { self?.url = now } }
            },
        ]
        web.load(URLRequest(url: url))
    }

    /// "burzma.lv"
    var address: String {
        let host = url.host() ?? ""
        return host.hasPrefix("www.") ? String(host.dropFirst(4)) : host
    }

    var isSafe: Bool { url.scheme?.lowercased() == "https" }

    func again() {
        failed = false
        if web.url == nil { web.load(URLRequest(url: url)) } else { web.reload() }
    }

    func openOutside() { UIApplication.shared.open(url) }

    /// Stripe leads back to our own plan page, which nobody is logged in to in here.
    private func ends(at url: URL) -> Ending? {
        let ours = AppConfig.apiBaseURL?.host() ?? "example.com"
        guard url.host() == ours, url.path() == "/settings/plan" else { return nil }
        let words = URLComponents(url: url, resolvingAgainstBaseURL: false)?.queryItems ?? []
        if words.contains(where: { $0.name == "paid" }) { return .paid }
        return words.contains { $0.name == "changed" } ? .changed : .left
    }

    // MARK: WebKit

    func webView(_: WKWebView, decidePolicyFor action: WKNavigationAction) async -> WKNavigationActionPolicy {
        guard let url = action.request.url else { return .cancel }
        let isPage = action.targetFrame?.isMainFrame ?? true
        if isPage, let end = ends(at: url) {
            ending = end
            return .cancel
        }
        if ["http", "https", "about", "blob", "data"].contains(url.scheme?.lowercased() ?? "") { return .allow }
        // A telephone number, an address to write to: only by a tap, never by the page itself.
        if action.navigationType == .linkActivated { _ = await UIApplication.shared.open(url) }
        return .cancel
    }

    /// A file it cannot show is Safari's.
    func webView(_: WKWebView, decidePolicyFor response: WKNavigationResponse) async -> WKNavigationResponsePolicy {
        if response.canShowMIMEType { return .allow }
        if response.isForMainFrame, let url = response.response.url { _ = await UIApplication.shared.open(url) }
        return .cancel
    }

    /// A link that asks for a window of its own stays in this one.
    func webView(_ web: WKWebView, createWebViewWith _: WKWebViewConfiguration, for action: WKNavigationAction, windowFeatures _: WKWindowFeatures) -> WKWebView? {
        if action.targetFrame == nil { web.load(action.request) }
        return nil
    }

    func webView(_ web: WKWebView, didCommit _: WKNavigation!) {
        web.isOpaque = true
        failed = false
    }

    func webView(_: WKWebView, didFailProvisionalNavigation _: WKNavigation!, withError error: any Error) {
        let error = error as NSError
        // Stopped by another page or by us is no failure.
        if error.domain == NSURLErrorDomain, error.code != NSURLErrorCancelled { failed = true }
    }

    func webViewWebContentProcessDidTerminate(_ web: WKWebView) { web.reload() }
}

struct WebDrawerPage: View {
    @Environment(\.theme) private var theme
    let tab: WebTab
    let close: @MainActor () -> Void

    var body: some View {
        VStack(spacing: 0) {
            header
            page
        }
        .background(theme.bg.ignoresSafeArea())
        .foregroundStyle(theme.fg)
        .sensoryFeedback(.success, trigger: tab.ending) { _, end in end == .paid || end == .changed }
        .task(id: tab.ending) { await finish() }
    }

    private var header: some View {
        ZStack {
            HStack(spacing: 6) {
                if tab.isSafe { Image(systemName: "lock.fill").font(.caption).accessibilityHidden(true) }
                Text(tab.address).font(.subheadline.weight(.medium)).lineLimit(1).truncationMode(.head)
            }
            .accessibilityElement(children: .combine)
            .accessibilityIdentifier("web-address")
            // As much room on both sides, so that it stands in the middle.
            .padding(.horizontal, 104)
            HStack(spacing: 8) {
                Button { close() } label: { round("xmark") }.accessibilityLabel(tr("Close"))
                Spacer()
                Button { tab.again() } label: { round("arrow.clockwise") }.accessibilityLabel(tr("Load again"))
                Menu {
                    Button { tab.openOutside() } label: { MenuLabel(tr("Open in external browser"), systemImage: "arrow.up.right.square") }
                } label: { round("ellipsis") }
                    .accessibilityLabel(tr("More"))
            }
        }
        .buttonStyle(.plain)
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .overlay(alignment: .bottomLeading) { line }
    }

    private func round(_ symbol: String) -> some View {
        Image(systemName: symbol)
            .font(.system(size: 17, weight: .semibold))
            .foregroundStyle(theme.fg)
            .frame(width: 44, height: 44)
            .contentShape(Circle())
            .glassSurface(Circle(), interactive: true)
    }

    /// How far it has come.
    private var line: some View {
        GeometryReader { room in
            Rectangle().fill(theme.action).frame(width: room.size.width * tab.progress)
        }
        .frame(height: 2)
        .opacity(tab.isLoading && !tab.failed && tab.ending == nil ? 1 : 0)
        .animation(.easeOut(duration: 0.2), value: tab.progress)
        .accessibilityHidden(true)
    }

    @ViewBuilder
    private var page: some View {
        if let end = tab.ending, end != .left {
            message(end == .paid ? tr("Payment completed") : tr("Your plan is updated"), symbol: "checkmark.circle.fill")
        } else if tab.failed {
            VStack(spacing: 20) {
                message(tr("This page can’t be opened right now."), symbol: nil)
                Button(tr("Try again")) { tab.again() }.buttonStyle(.secondaryCompact)
                Spacer()
            }
        } else {
            WebFrame(web: tab.web).ignoresSafeArea(edges: .bottom)
        }
    }

    private func message(_ words: String, symbol: String?) -> some View {
        VStack(spacing: 16) {
            if let symbol { Image(systemName: symbol).font(.system(size: 52)).foregroundStyle(theme.positive).accessibilityHidden(true) }
            Text(words).displayFont(22, relativeTo: .title2).multilineTextAlignment(.center)
        }
        .padding(24)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
    }

    /// The good news for a moment, then the drawer goes by itself (user decision 2026-12-31).
    private func finish() async {
        guard let end = tab.ending else { return }
        if end != .left {
            NotificationCenter.default.post(name: .planPaid, object: nil)
            try? await Task.sleep(for: .seconds(LaunchOptions.openLink == nil ? 2 : 30))
            guard !Task.isCancelled else { return }
        }
        close()
    }
}

private struct WebFrame: UIViewRepresentable {
    let web: WKWebView

    func makeUIView(context _: Context) -> WKWebView { web }
    func updateUIView(_: WKWebView, context _: Context) {}
}
