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
            await show(WebTab(url), appearance)
        }
        return .handled
    }

    /// Your plan: the website's page, already logged in (user decision 2026-12-31). Choosing and paying are there.
    static func openPlan(_ session: Session) {
        let page = AppConfig.page("settings/plan") ?? URL(string: "https://example.com/settings/plan")!
        let tab = WebTab(page, door: { try await PlanAPI.website(session) }, paid: { _ = try? await PlanAPI.refresh(session, checkout: $0) })
        Task { await show(tab, session.appearance) }
    }

    private static func isWay(_ url: URL) -> Bool {
        url.host() == "waze.com" || (url.host() == "www.google.com" && url.path().hasPrefix("/maps"))
    }

    private static func show(_ tab: WebTab, _ appearance: AppearanceStore) async {
        // The question it was chosen in may still be on its way out.
        for _ in 0 ..< 20 {
            if let page = front() { return present(tab, on: page, appearance) }
            try? await Task.sleep(for: .milliseconds(100))
        }
    }

    /// Over whatever is open, a sheet as well: SwiftUI's own `.sheet` could not do that from one place.
    private static func present(_ tab: WebTab, on page: UIViewController, _ appearance: AppearanceStore) {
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
    /// A plan was paid on Stripe's page.
    static let planPaid = Notification.Name("planPaid")
}

extension View {
    /// What the plan leaves out opens as soon as it is paid.
    func afterPayment(_ again: @escaping @MainActor () async -> Void) -> some View {
        onReceive(NotificationCenter.default.publisher(for: .planPaid)) { _ in Task { await again() } }
    }
}

/// One page in the drawer.
@MainActor
@Observable
final class WebTab: NSObject, WKNavigationDelegate, WKUIDelegate {
    private(set) var url: URL
    private(set) var progress = 0.0
    private(set) var isLoading = true
    /// Why there is no page.
    private(set) var failure: String?
    /// Our own page is still logging in: its own layout in grey until then.
    private(set) var isEntering: Bool
    /// Stripe has taken the payment: its own number, empty for a change of plan.
    private(set) var paid: String?
    @ObservationIgnored let web: WKWebView
    @ObservationIgnored private var watching: [NSKeyValueObservation] = []
    /// Asks for the address that logs in, once and for two minutes.
    @ObservationIgnored private let door: (@MainActor () async throws -> URL)?
    /// Tells our server about a payment, for a webhook may take its time.
    @ObservationIgnored let tellPaid: (@MainActor (String?) async -> Void)?

    init(_ url: URL, door: (@MainActor () async throws -> URL)? = nil, paid: (@MainActor (String?) async -> Void)? = nil) {
        self.url = url
        self.door = door
        tellPaid = paid
        isEntering = door != nil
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
                MainActor.assumeIsolated { self?.moved(to: web.url) }
            },
        ]
        begin()
    }

    private func begin() {
        guard let door else { return start(url) }
        Task {
            do { start(try await door()) } catch { failure = error.localizedDescription }
        }
        Task {
            // Whatever it shows by then is better than nothing.
            try? await Task.sleep(for: .seconds(12))
            isEntering = false
        }
    }

    private func start(_ url: URL) { web.load(URLRequest(url: url)) }

    private func moved(to now: URL?) {
        guard let now else { return }
        url = now
        if !now.path().hasPrefix("/login/link") { isEntering = false }
    }

    /// "burzma.lv"
    var address: String {
        let host = url.host() ?? ""
        return host.hasPrefix("www.") ? String(host.dropFirst(4)) : host
    }

    var isSafe: Bool { url.scheme?.lowercased() == "https" }

    func again() {
        failure = nil
        if web.url == nil { begin() } else { web.reload() }
    }

    func openOutside() { UIApplication.shared.open(url) }

    /// Stripe leads back to our plan page (`Billing::page()`): paid, or changed to a dearer plan and paid.
    private func payment(at url: URL) -> String? {
        let ours = AppConfig.apiBaseURL?.host() ?? "example.com"
        guard url.host() == ours, url.path() == "/settings/plan" else { return nil }
        let words = URLComponents(url: url, resolvingAgainstBaseURL: false)?.queryItems ?? []
        if let checkout = words.first(where: { $0.name == "paid" })?.value { return checkout }
        return words.contains { $0.name == "changed" && $0.value == "plan" } ? "" : nil
    }

    // MARK: WebKit

    func webView(_: WKWebView, decidePolicyFor action: WKNavigationAction) async -> WKNavigationActionPolicy {
        guard let url = action.request.url else { return .cancel }
        let isPage = action.targetFrame?.isMainFrame ?? true
        if isPage, let checkout = payment(at: url) {
            paid = checkout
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
        failure = nil
    }

    func webView(_: WKWebView, didFailProvisionalNavigation _: WKNavigation!, withError error: any Error) {
        let error = error as NSError
        // Stopped by another page or by us is no failure.
        if error.domain == NSURLErrorDomain, error.code != NSURLErrorCancelled { failure = tr("This page can’t be opened right now.") }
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
        .sensoryFeedback(.success, trigger: tab.paid)
        .task(id: tab.paid) { await finish() }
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
        .opacity(tab.isLoading && tab.failure == nil && tab.paid == nil ? 1 : 0)
        .animation(.easeOut(duration: 0.2), value: tab.progress)
        .accessibilityHidden(true)
    }

    @ViewBuilder
    private var page: some View {
        if tab.paid != nil {
            message(tr("Your plan is confirmed"), symbol: "checkmark.circle.fill")
        } else if let failure = tab.failure {
            VStack(spacing: 20) {
                message(failure, symbol: nil)
                Button(tr("Try again")) { tab.again() }.buttonStyle(.secondaryCompact)
                Spacer()
            }
        } else {
            WebFrame(web: tab.web)
                .ignoresSafeArea(edges: .bottom)
                .overlay {
                    if tab.isEntering {
                        VStack(alignment: .leading, spacing: 28) { LoadingRows(1, title: 110); LoadingRows(6, title: 130); Spacer() }
                            .padding(20)
                            .background(theme.bg)
                    }
                }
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
        guard let checkout = tab.paid else { return }
        let tell = tab.tellPaid
        Task {
            await tell?(checkout.isEmpty ? nil : checkout)
            NotificationCenter.default.post(name: .planPaid, object: nil)
        }
        try? await Task.sleep(for: .seconds(LaunchOptions.openLink == nil ? 2 : 30))
        guard !Task.isCancelled else { return }
        close()
    }
}

private struct WebFrame: UIViewRepresentable {
    let web: WKWebView

    func makeUIView(context _: Context) -> WKWebView { web }
    func updateUIView(_: WKWebView, context _: Context) {}
}
