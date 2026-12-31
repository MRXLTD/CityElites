import XCTest

/// What both journeys share: finding things the way a member would, a
/// screenshot per step, and the emailed login code.
@MainActor
class JourneyTestCase: XCTestCase {
    var app: XCUIApplication!
    private var failures = 0

    /// Logs in with the emailed code, read from the test server's mail log.
    func logIn(as address: String, hasPassword: Bool = true, until arrived: XCUIElement) throws {
        let email = app.textFields.firstMatch
        XCTAssertTrue(email.waitForExistence(timeout: 20), "The login screen should show")
        shot("01-login")
        email.tap()
        email.typeText(address)
        // The form slides up with the keyboard: a slow Mac can miss the button once.
        if hasPassword {
            tap(button("Continue"), until: button("Log in with password"), "The next step offers the password too")
            button("Receive a code").tap()
        } else {
            tap(button("Continue"), until: title("Check your email"), "Without a password the code comes at once")
        }
        XCTAssertTrue(title("Check your email").waitForExistence(timeout: 20), "The code step should show")
        XCTAssertEqual(button("Log in with password").exists, hasPassword, "A password is offered only to whoever has one")
        shot("01b-login-code")
        let code = try XCTUnwrap(emailedCode(), "The test server should have emailed a code")
        app.textFields.firstMatch.typeText(code)
        XCTAssertTrue(arrived.waitForExistence(timeout: 30), "The first screen should show")
        dismissSavePassword()
    }

    /// A later part of a journey: the app was opened again, and the member is
    /// still logged in. (If the part before never got that far, they log in now.)
    func stillIn(as address: String, until arrived: XCUIElement) throws {
        if !arrived.waitForExistence(timeout: 40) { try logIn(as: address, until: arrived) }
    }

    /// Every failure leaves a picture of the screen it happened on. A journey
    /// goes on after one where it can, and comes in parts, since a tap on
    /// something that is not there ends the part (a Mac is hard to come by, so
    /// one run should show all that is wrong).
    nonisolated override func record(_ issue: XCTIssue) {
        MainActor.assumeIsolated {
            if app != nil, failures < 12 {
                failures += 1
                // "-[Tests test2Requests]": which part it was.
                let method: Substring = name.split(separator: " ").last ?? "part"
                let part: Substring = method.prefix(while: { $0 != "]" })
                shot("99-failed-\(part)-\(failures)")
            }
        }
        super.record(issue)
    }

    // MARK: Helpers

    /// A crash ends the app: say where.
    func assertRunning(_ place: String) {
        XCTAssertEqual(app.state, .runningForeground, "The app should still be running after opening the \(place)")
    }

    func step(_ name: String, _ body: () throws -> Void) rethrows {
        try XCTContext.runActivity(named: name) { _ in try body() }
    }

    func shot(_ name: String) {
        let attachment = XCTAttachment(screenshot: XCUIScreen.main.screenshot())
        attachment.name = name
        attachment.lifetime = .keepAlways
        add(attachment)
        words(on: name)
    }

    /// Which texts stand where on that picture, for the admin's Texts (`words:places`).
    private func words(on name: String) {
        guard let whole = try? app.snapshot() else { return }
        let screen: CGRect = whole.frame
        var found: [[String: Any]] = []
        func look(_ one: XCUIElementSnapshot) {
            let frame: CGRect = one.frame
            let texts: [String] = [one.label, one.value as? String ?? "", one.placeholderValue ?? ""].filter { !$0.isEmpty }
            if !texts.isEmpty, frame.width > 0, frame.height > 0, screen.intersects(frame) {
                let box: [Double] = [frame.minX, frame.minY, frame.width, frame.height].map { Double($0) }
                found.append(["texts": texts, "type": one.elementType.rawValue, "id": one.identifier, "box": box])
            }
            one.children.forEach(look)
        }
        look(whole)
        let page: [String: Any] = ["width": Double(screen.width), "height": Double(screen.height), "words": found]
        guard let data = try? JSONSerialization.data(withJSONObject: page), let json = String(data: data, encoding: .utf8) else { return }
        let list = XCTAttachment(string: json)
        list.name = "words-\(name)"
        list.lifetime = .keepAlways
        add(list)
    }

    /// A film of what `body` does, for motion that a picture cannot show: the
    /// Mac records the simulator while a file with that name stands in FILM_DIR,
    /// and says in the folder beside it when the recording really runs.
    func film(_ name: String, _ body: () -> Void) {
        guard let folder = ProcessInfo.processInfo.environment["FILM_DIR"] else { return body() }
        let marker = "\(folder)/\(name)"
        FileManager.default.createFile(atPath: marker, contents: nil)
        let latest = Date().addingTimeInterval(30)
        while Date() < latest, !FileManager.default.fileExists(atPath: "\(folder)-running/\(name)") { usleep(200_000) }
        sleep(1)
        body()
        sleep(1)
        try? FileManager.default.removeItem(atPath: marker)
        sleep(2)
    }

    /// The page moved up under its header, and back: its title gets smaller and has its
    /// size again at the top; the tabs below it only a little smaller
    /// (user decisions 2026-12-24 and 30). A `short` page has nothing to scroll, and on
    /// Home the title scrolls away with the page: there it keeps its size.
    func shotScrolled(_ name: String, short: Bool = false) {
        let heading = app.staticTexts.matching(identifier: "page-title").firstMatch
        let tabs = app.descendants(matching: .any).matching(identifier: "tabslider").firstMatch
        let large = heading.frame.height
        let tall = tabs.exists ? tabs.frame.height : 0
        app.swipeUp(velocity: .slow)
        sleep(1)
        shot(name)
        if short {
            XCTAssertEqual(heading.frame.height, large, accuracy: 1, "The title should keep its size here")
        } else {
            XCTAssertLessThan(heading.frame.height, large * 0.8, "The title should get smaller as the page scrolls")
            if tall > 0 {
                XCTAssertEqual(tabs.frame.height, tall * 0.94, accuracy: 1, "The tabs should get a little smaller")
                XCTAssertGreaterThan(tabs.frame.minY, heading.frame.midY, "The tabs should stay below the title")
                XCTAssertTrue(tabs.isHittable, "The tabs should stay in reach")
            }
        }
        app.swipeDown(velocity: .fast)
        sleep(1)
        app.swipeDown(velocity: .fast)
        sleep(1)
        XCTAssertEqual(heading.frame.height, large, accuracy: 1, "At the top the title should have its size back")
        if tall > 0 { XCTAssertEqual(tabs.frame.height, tall, accuracy: 1, "At the top the tabs should have their size back") }
    }

    func button(_ label: String) -> XCUIElement {
        app.buttons.matching(NSPredicate(format: "label ==[c] %@", label)).firstMatch
    }

    func button(beginning label: String) -> XCUIElement {
        app.buttons.matching(NSPredicate(format: "label BEGINSWITH[c] %@", label)).firstMatch
    }

    /// Taps, and taps again if a system prompt or a slow Mac swallowed the first one.
    /// Each second try leaves a picture: the same one in every run is a fault of the app.
    func tap(_ element: XCUIElement, until result: XCUIElement, _ message: String) {
        for attempt in 0..<3 {
            if attempt > 0 { shot("98-tapped-again-" + message.lowercased().filter { $0.isLetter || $0 == " " }.replacingOccurrences(of: " ", with: "-")) }
            // iOS's own box comes late on a slow Mac and lies over the page.
            if attempt > 0 { dismissSavePassword(wait: 1) }
            if element.waitForExistence(timeout: 10) { element.tap() }
            if result.waitForExistence(timeout: 8) { return }
        }
        XCTFail(message)
    }

    /// A booking's or an invitation's card, never its button or the map pin with the same title.
    func card(_ words: String...) -> XCUIElement? {
        let all = NSCompoundPredicate(andPredicateWithSubpredicates: words.map { NSPredicate(format: "label CONTAINS[c] %@", $0) })
        return app.buttons.matching(all).allElementsBoundByIndex.first { $0.frame.height > 100 && $0.isHittable }
    }

    /// The same, once the list has loaded.
    func waitForCard(_ words: String...) -> XCUIElement? {
        for _ in 0 ..< 40 {
            let all = NSCompoundPredicate(andPredicateWithSubpredicates: words.map { NSPredicate(format: "label CONTAINS[c] %@", $0) })
            if let found = app.buttons.matching(all).allElementsBoundByIndex.first(where: { $0.frame.height > 100 && $0.isHittable }) { return found }
            usleep(500_000)
        }
        return nil
    }

    /// What the conversation shows leads there (user decision 2026-12-30): one step back is the booking.
    func backFromConversation(_ why: String) {
        XCTAssertTrue(app.textFields["Write a message"].waitForExistence(timeout: 20), why)
        sleep(1)
        back()
    }

    /// A page title, large or in the bar.
    func title(_ value: String) -> XCUIElement {
        app.staticTexts.matching(NSPredicate(format: "label ==[c] %@", value)).firstMatch
    }

    func segment(_ label: String) -> XCUIElement {
        app.descendants(matching: .any).matching(identifier: "tabslider").buttons.matching(NSPredicate(format: "label BEGINSWITH[c] %@", label)).firstMatch
    }

    /// A pill in a row of pills (Discover, the Inbox): `name` is the row's.
    func chip(_ label: String) -> XCUIElement {
        app.buttons.matching(NSPredicate(format: "label ==[c] %@", label)).firstMatch
    }

    /// Opens a tab; again if a system prompt or a page still closing took the tap.
    func openTab(_ name: String) {
        let tab = app.tabBars.buttons[name]
        XCTAssertTrue(tab.waitForExistence(timeout: 10), "The tab bar should have \(name)")
        for _ in 0 ..< 5 {
            tab.tap()
            sleep(1)
            if tab.isSelected { return }
        }
        XCTFail("The \(name) tab should open")
    }

    /// A tap the way a thumb does it: the finger moves a little.
    func thumbTap(_ element: XCUIElement) {
        let middle = element.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.5))
        middle.press(forDuration: 0.03, thenDragTo: middle.withOffset(CGVector(dx: 2, dy: 5)))
    }

    /// Bookings, Invitations and the Inbox: one tap opens a list, a swipe on it
    /// goes to the next one and back, and the slider and the title follow.
    /// `scopes` are the slider's labels with the title each one shows.
    func swipeThrough(_ pages: KeyValuePairs<String, String>, shot name: String) {
        let scopes = pages.map(\.key)
        for (scope, heading) in pages.reversed() {
            thumbTap(segment(scope))
            for _ in 0 ..< 6 where !segment(scope).isSelected { usleep(300_000) }
            XCTAssertTrue(segment(scope).isSelected, "One tap should open \(scope)")
            expectHeading(heading)
            expectInPlace(scope)
        }
        func swipe(from: Double, to: Double) {
            let start = app.coordinate(withNormalizedOffset: CGVector(dx: from, dy: 0.32))
            start.press(forDuration: 0.05, thenDragTo: app.coordinate(withNormalizedOffset: CGVector(dx: to, dy: 0.32)))
        }
        func expect(_ scope: String) {
            for _ in 0 ..< 12 where !segment(scope).isSelected { usleep(500_000) }
            XCTAssertTrue(segment(scope).isSelected, "A swipe should open \(scope)")
            expectHeading(pages.first { $0.key == scope }?.value ?? scope)
            expectInPlace(scope)
        }
        for scope in scopes.dropFirst() {
            swipe(from: 0.85, to: 0.15)
            expect(scope)
        }
        swipe(from: 0.15, to: 0.85)
        expect(scopes[scopes.count - 2])
        assertRunning("swiped lists")
        shot(name)
    }

    /// However a list was opened, the pager stays where it is: moved up, it
    /// hides the list's first row behind the header.
    func expectInPlace(_ scope: String) {
        let page = app.collectionViews.firstMatch.cells.firstMatch
        XCTAssertEqual(page.frame.minY, 0, accuracy: 1, "\(scope) should start below the header")
    }

    /// The large title over a page with a slider.
    func expectHeading(_ heading: String) {
        let shown = app.staticTexts.matching(identifier: "page-title").firstMatch
        for _ in 0 ..< 12 where shown.label != heading { usleep(500_000) }
        XCTAssertEqual(shown.label, heading, "The title should follow the open list")
    }

    func text(containing value: String) -> XCUIElement {
        app.descendants(matching: .any).matching(NSPredicate(format: "label CONTAINS[c] %@", value)).firstMatch
    }

    /// iOS's sheet has a cross on some versions and is pulled down on others.
    func closeShareSheet() {
        let sheet = app.otherElements["ActivityListView"]
        // It is iOS's own, in a process of its own: a slow simulator loses a tap on it while it settles.
        for attempt in 0 ..< 4 {
            let close = app.buttons["Close"]
            if attempt < 2, close.waitForExistence(timeout: 3), close.isHittable {
                close.tap()
            } else {
                let grip = app.coordinate(withNormalizedOffset: CGVector(dx: 0.4, dy: 0.11))
                grip.press(forDuration: 0.05, thenDragTo: app.coordinate(withNormalizedOffset: CGVector(dx: 0.4, dy: 0.95)))
            }
            if sheet.waitForNonExistence(timeout: 5) { return }
        }
        XCTFail("The share sheet should close")
    }

    func back() {
        let back = app.navigationBars.buttons.element(boundBy: 0)
        if back.waitForExistence(timeout: 5) { back.tap() }
    }

    /// Down the page a third of a screen at a time, then back up: a full swipe
    /// flies past a field in a long form.
    func scrollTo(_ element: XCUIElement) {
        for (from, to, times) in [(0.45, 0.2, 16), (0.25, 0.5, 20)] {
            for _ in 0 ..< times {
                if element.exists, element.isHittable { return }
                let start = app.coordinate(withNormalizedOffset: CGVector(dx: 0.04, dy: from))
                start.press(forDuration: 0.05, thenDragTo: app.coordinate(withNormalizedOffset: CGVector(dx: 0.04, dy: to)), withVelocity: .default, thenHoldForDuration: 0.1)
            }
        }
    }

    /// A text field, one line or many, by its label.
    func field(_ label: String) -> XCUIElement {
        let match = NSPredicate(format: "label ==[c] %@", label)
        let many = app.textViews.matching(match).firstMatch
        if many.exists { return many }
        let hidden = app.secureTextFields.matching(match).firstMatch
        return hidden.exists ? hidden : app.textFields.matching(match).firstMatch
    }

    /// Scrolls to a field, focuses it and types.
    func fill(_ label: String, _ text: String) {
        _ = field(label).waitForExistence(timeout: 10)
        let target = field(label)
        scrollTo(target)
        XCTAssertTrue(target.isHittable, "\(label) should be on screen")
        guard target.isHittable else { return }
        target.tap()
        target.typeText(text)
    }

    /// Pulled down from the page through the keys, as a member closes a number
    /// pad. Left open it covers what a test taps next, and the tap types a number.
    func hideKeyboard() {
        for _ in 0 ..< 3 where app.keyboards.firstMatch.exists {
            let start = app.coordinate(withNormalizedOffset: CGVector(dx: 0.04, dy: 0.4))
            start.press(forDuration: 0.05, thenDragTo: app.coordinate(withNormalizedOffset: CGVector(dx: 0.04, dy: 0.98)), withVelocity: .slow, thenHoldForDuration: 0)
            sleep(1)
        }
        XCTAssertFalse(app.keyboards.firstMatch.exists, "Pulling the page down should close the keyboard")
    }

    /// The last login code in the test server's mail log (MAIL_LOG, passed
    /// as TEST_RUNNER_MAIL_LOG; the simulator reads the Mac's files).
    func emailedCode() -> String? {
        guard let path = ProcessInfo.processInfo.environment["MAIL_LOG"] else { return nil }
        for _ in 0 ..< 20 {
            if let log = try? String(contentsOfFile: path, encoding: .utf8),
               let match = log.matches(of: #/Subject: (\d{6}) is your /#).last {
                return String(match.1)
            }
            Thread.sleep(forTimeInterval: 0.5)
        }
        return nil
    }

    /// iOS offers to save the password after a login; the journey says Not Now.
    func dismissSavePassword(wait: TimeInterval = 6) {
        let springboard = XCUIApplication(bundleIdentifier: "com.apple.springboard")
        for source in [app!, springboard] {
            let notNow = source.buttons["Not Now"]
            if notNow.waitForExistence(timeout: wait) {
                notNow.tap()
                sleep(2)
                return
            }
        }
    }

    /// Hands the phone a notice, as Apple would: the Mac takes it from the folder PUSH_DIR.
    func push(_ title: String, _ body: String, url: String) {
        let folder = ProcessInfo.processInfo.environment["PUSH_DIR"] ?? ""
        let notice: [String: Any] = ["aps": ["alert": ["title": title, "body": body], "sound": "default"], "url": url]
        // Whole at once: the Mac only looks for .json files.
        let draft = "\(folder)/notice.part"
        FileManager.default.createFile(atPath: draft, contents: try? JSONSerialization.data(withJSONObject: notice))
        try? FileManager.default.moveItem(atPath: draft, toPath: "\(folder)/\(UUID().uuidString).json")
    }

    /// The banner of a notice, wherever the phone is.
    func banner(_ title: String) -> XCUIElement {
        let springboard = XCUIApplication(bundleIdentifier: "com.apple.springboard")
        let match = NSPredicate(format: "identifier == 'NotificationShortLookView' OR label CONTAINS[c] %@", title)
        return springboard.descendants(matching: .any).matching(match).firstMatch
    }

    /// Log out at the end of Me, or on a page of its own.
    func logOut() {
        let link = button("Log out")
        _ = link.waitForExistence(timeout: 10)
        scrollTo(link)
        link.tap()
        XCTAssertTrue(app.textFields.firstMatch.waitForExistence(timeout: 20), "Logging out returns to the login")
    }

    /// Whoever is still logged in from the part before leaves.
    func startLoggedOut(_ home: XCUIElement) {
        guard home.waitForExistence(timeout: 10) else { return }
        openTab("Me")
        logOut()
    }

    /// A step of the first setup: its title, what `body` does on it, its picture, and on.
    func setupStep(_ heading: String, shot name: String, last: Bool = false, _ body: () -> Void = {}) {
        XCTAssertTrue(title(heading).waitForExistence(timeout: 30), "The setup should ask for \(heading)")
        sleep(1)
        body()
        // iOS asks to save the new password when it likes, also a step later.
        dismissSavePassword(wait: 1)
        let next = button(last ? "Finish" : "Continue")
        scrollTo(next)
        for _ in 0 ..< 60 where !next.isEnabled { usleep(500_000) }
        shot(name)
        XCTAssertTrue(next.isEnabled, "\(heading): nothing should be missing")
        next.tap()
        // A slow Mac now and then misses a tap: once more, with a picture (the same one in every run is a fault of the app).
        let same = title(heading)
        for _ in 0 ..< 16 where same.exists { usleep(500_000) }
        if same.exists, next.exists, next.isEnabled {
            shot("98-tapped-again-" + name)
            next.tap()
        }
    }

    /// Both fields of a new password.
    func newPassword() {
        fill("Password", "a-new-password-1")
        fill("Repeat password", "a-new-password-1")
        hideKeyboard()
    }

    /// The first photo, framed in its circle.
    func chooseFirstPhoto() {
        let use = button("Use this photo")
        tap(button("Choose a photo"), until: use, "A new photo should be framed first")
        sleep(1)
        tap(use, until: button("Reframe"), "The photo should upload")
    }

    func allowLocationIfAsked() {
        let springboard = XCUIApplication(bundleIdentifier: "com.apple.springboard")
        let allow = springboard.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'While Using'")).firstMatch
        if allow.waitForExistence(timeout: 5) { allow.tap() }
    }
}
