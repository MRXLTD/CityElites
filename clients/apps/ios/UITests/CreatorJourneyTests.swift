import XCTest

/// The whole creator side, tapped through like a member would, against the
/// test server CI starts on this Mac (`browser:seed --reference=fixture --ios`):
/// Mia (influencer@sandbox.test) with a booking today, one to deliver,
/// one to rate and open dates to request. Every step leaves a screenshot in
/// the test results; a missing screen fails the run.
@MainActor
final class CreatorJourneyTests: XCTestCase {
    private var app: XCUIApplication!

    override func setUp() async throws {
        continueAfterFailure = false
        app = XCUIApplication()
        app.launch()
    }

    func testCreatorFromAToZ() throws {
        // 1. Log in with the emailed code (read from the test server's mail
        // log; the code boxes sign in by themselves).
        try step("Log in") {
            let email = app.textFields.firstMatch
            XCTAssertTrue(email.waitForExistence(timeout: 20), "The login screen should show")
            shot("01-login")
            email.tap()
            email.typeText("influencer@sandbox.test")
            button("Continue").tap()
            XCTAssertTrue(button("Log in with password").waitForExistence(timeout: 10), "The next step offers the password too")
            button("Receive a code").tap()
            XCTAssertTrue(title("Check your email").waitForExistence(timeout: 20), "The code step should show")
            XCTAssertTrue(button("Log in with password").exists)
            shot("01b-login-code")
            let code = try XCTUnwrap(emailedCode(), "The test server should have emailed a code")
            app.textFields.firstMatch.typeText(code)
            XCTAssertTrue(text(containing: "Hello,").waitForExistence(timeout: 30), "Home should greet Mia")
            dismissSavePassword()
        }

        // 2. Home and Activity.
        step("Home") {
            XCTAssertTrue(text(containing: "Next booking").waitForExistence(timeout: 15))
            shot("02-home")
            tap(button(beginning: "Activity"), until: app.navigationBars["Recent Activity"], "Activity should open")
            shot("03-activity")
            back()
        }

        // 3. Discover, an invitation, and a request.
        step("Discover and request") {
            app.tabBars.buttons["Discover"].tap()
            allowLocationIfAsked()
            XCTAssertTrue(text(containing: "results").waitForExistence(timeout: 20), "Discover should load")
            shot("04-discover")
            // The cards sit below the filters, their titles beside the floating
            // tab bar (a tap there lands on the bar), and a swipe that starts
            // on the map pans the map instead of the list. So: tap the card's
            // photo, its upper part, which is clear of the bar.
            let cards = app.buttons.matching(NSPredicate(format: "label CONTAINS[c] %@", "Tasting menu for two"))
            XCTAssertTrue(cards.firstMatch.waitForExistence(timeout: 20), "Discover should list the tasting menu")
            // The card, not the map pin with the same title.
            let card = cards.allElementsBoundByIndex.first { $0.frame.height > 100 } ?? cards.firstMatch
            shot("04b-discover-card")
            card.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.25)).tap()
            let request = button("Request a spot")
            XCTAssertTrue(request.waitForExistence(timeout: 20), "The invitation should offer a request")
            shot("05-invitation")
            let slot = app.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'left'")).firstMatch
            scrollTo(slot)
            slot.tap()
            let location = app.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Rua do Porto' OR label ==[c] 'Lisbon'")).firstMatch
            if location.exists { scrollTo(location); location.tap() }
            request.tap()
            XCTAssertTrue(text(containing: "Request sent").waitForExistence(timeout: 20), "The request should be sent")
            shot("06-requested")
            tap(button("View booking"), until: button("Conversation"), "View booking should open the request")
            shot("06b-view-booking")
            back()
            back()
        }

        // 4. Today's booking: card, another date.
        step("Today's booking") {
            app.tabBars.buttons["Bookings"].tap()
            segment("Upcoming").tap()
            let booking = text(containing: "Sunday Brunch Club")
            XCTAssertTrue(booking.waitForExistence(timeout: 20))
            shot("07-bookings")
            booking.tap()
            XCTAssertTrue(button("Show card").waitForExistence(timeout: 20), "Today's booking shows the card")
            shot("08-booking-today")

            button("Show card").tap()
            sleep(2)
            shot("09-my-card")
            app.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.5)).tap()

            XCTAssertFalse(button("Show PIN").exists, "No PIN any more: the card only")

            let change = button("Change date")
            scrollTo(change)
            let option = app.buttons.matching(NSPredicate(format: "label CONTAINS[c] '11:00'")).firstMatch
            // Retried: a system prompt can interrupt the first tap.
            tap(change, until: option, "Another date should be offered")
            option.tap()
            XCTAssertTrue(button("Withdraw").waitForExistence(timeout: 20), "The proposal should be pending")
            shot("11-new-date-proposed")
            back()
        }

        // 5. Deliver content and rate.
        step("Deliver and rate") {
            segment("Delivery").tap()
            let booking = text(containing: "Wine pairing night")
            XCTAssertTrue(booking.waitForExistence(timeout: 20))
            booking.tap()
            let submit = button("Submit delivery")
            XCTAssertTrue(submit.waitForExistence(timeout: 20))
            submit.tap()
            let link = app.textFields.firstMatch
            XCTAssertTrue(link.waitForExistence(timeout: 10))
            link.tap()
            link.typeText("https://instagram.com/p/ci-journey")
            shot("12-delivery-sheet")
            button("Send").tap()
            XCTAssertTrue(text(containing: "ci-journey").waitForExistence(timeout: 20), "The delivery should show on the booking")
            let yes = button("Yes")
            scrollTo(yes)
            yes.tap()
            XCTAssertTrue(text(containing: "Ratings stay hidden").waitForExistence(timeout: 20), "The rating should be saved")
            shot("13-delivered-and-rated")
            back()
        }

        // 5b. Every list opens its bookings (the requested one included).
        step("Every bookings tab") {
            // The rated booking was opened from Home: go to the Bookings tab
            // first (retried: a tap during the pop animation can be lost).
            let tab = app.tabBars.buttons["Bookings"]
            for _ in 0..<5 where !tab.isSelected {
                tab.tap()
                sleep(1)
            }
            XCTAssertTrue(tab.isSelected, "The Bookings tab should open")
            for scope in ["Requests", "Upcoming", "Delivery", "Past"] {
                segment(scope).tap()
                sleep(2)
                let row = app.scrollViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Tasting' OR label CONTAINS[c] 'Brunch' OR label CONTAINS[c] 'Wine'")).firstMatch
                guard row.waitForExistence(timeout: 10) else {
                    // A date with Instant Book confirms the request at once, so it
                    // may sit in Upcoming rather than Requests; Upcoming always has one.
                    XCTAssertNotEqual(scope, "Upcoming", "Upcoming should list a booking")
                    shot("13b-\(scope.lowercased())-empty")
                    continue
                }
                tap(row, until: button("Conversation"), "\(scope): the booking should open")
                assertRunning("\(scope) booking")
                shot("13b-\(scope.lowercased())-booking")
                back()
            }
        }

        // 5c. Home: the next booking and a notification.
        step("Home links") {
            app.tabBars.buttons["Home"].tap()
            let next = text(containing: "Sunday Brunch Club")
            XCTAssertTrue(next.waitForExistence(timeout: 20), "Home should show the next booking")
            tap(next, until: button("Conversation"), "The next booking should open")
            assertRunning("next booking")
            back()
            tap(button(beginning: "Activity"), until: app.navigationBars["Recent Activity"], "Activity should open")
            let notification = app.collectionViews.buttons.firstMatch
            XCTAssertTrue(notification.waitForExistence(timeout: 15), "Activity should list a notification")
            notification.tap()
            sleep(3)
            assertRunning("notification")
            shot("13c-notification")
            back()
            back()
        }

        // 6. The conversation.
        step("Inbox") {
            app.tabBars.buttons["Inbox"].tap()
            let row = text(containing: "Sunday Brunch Club")
            XCTAssertTrue(row.waitForExistence(timeout: 20), "The inbox should list a conversation")
            shot("14-inbox")
            row.tap()
            let composer = app.textFields["Write a message"]
            XCTAssertTrue(composer.waitForExistence(timeout: 20))
            composer.tap()
            composer.typeText("Hello from the iOS journey")
            button("Send").tap()
            XCTAssertTrue(text(containing: "Hello from the iOS journey").waitForExistence(timeout: 20), "The message should appear")
            shot("15-thread")
            back()
        }

        // 7. Me: profile, account, card, settings, log out.
        step("Me") {
            app.tabBars.buttons["Me"].tap()
            XCTAssertTrue(text(containing: "View my profile").waitForExistence(timeout: 15))
            shot("16-me")

            text(containing: "View my profile").tap()
            XCTAssertTrue(button("Edit").waitForExistence(timeout: 20), "Your own profile offers Edit")
            shot("17-my-profile")
            back()

            button(beginning: "Your profile").tap()
            let knownAs = app.textFields["Known as"]
            XCTAssertTrue(knownAs.waitForExistence(timeout: 20), "Account should load")
            shot("18-account")
            knownAs.tap()
            knownAs.typeText(String(repeating: XCUIKeyboardKey.delete.rawValue, count: 40) + "Mia Tested")
            app.buttons.matching(NSPredicate(format: "label == 'Save'")).firstMatch.tap()
            XCTAssertTrue(text(containing: "Saved").waitForExistence(timeout: 20), "Details should save")
            shot("19-account-saved")
            back()

            button(beginning: "Card settings").tap()
            let noir = button("Noir")
            XCTAssertTrue(noir.waitForExistence(timeout: 20))
            noir.tap()
            sleep(2)
            shot("20-card-settings")
            back()

            button(beginning: "App settings").tap()
            XCTAssertTrue(title("App settings").waitForExistence(timeout: 10), "App settings should open")
            shot("21-app-settings")
            back()

            let logOut = button("Log out")
            scrollTo(logOut)
            logOut.tap()
            XCTAssertTrue(app.textFields.firstMatch.waitForExistence(timeout: 20), "Logging out returns to the login")
            shot("22-logged-out")
        }
    }

    // MARK: Helpers

    /// A crash ends the app: say where.
    private func assertRunning(_ place: String) {
        XCTAssertEqual(app.state, .runningForeground, "The app should still be running after opening the \(place)")
    }

    private func step(_ name: String, _ body: () throws -> Void) rethrows {
        try XCTContext.runActivity(named: name) { _ in try body() }
    }

    private func shot(_ name: String) {
        let attachment = XCTAttachment(screenshot: XCUIScreen.main.screenshot())
        attachment.name = name
        attachment.lifetime = .keepAlways
        add(attachment)
    }

    private func button(_ label: String) -> XCUIElement {
        app.buttons.matching(NSPredicate(format: "label ==[c] %@", label)).firstMatch
    }

    private func button(beginning label: String) -> XCUIElement {
        app.buttons.matching(NSPredicate(format: "label BEGINSWITH[c] %@", label)).firstMatch
    }

    /// Taps, and taps again if a system prompt swallowed the first one.
    private func tap(_ element: XCUIElement, until result: XCUIElement, _ message: String) {
        for _ in 0..<3 {
            if element.waitForExistence(timeout: 10) { element.tap() }
            if result.waitForExistence(timeout: 8) { return }
        }
        XCTFail(message)
    }

    /// A page title, large or in the bar.
    private func title(_ value: String) -> XCUIElement {
        app.staticTexts.matching(NSPredicate(format: "label ==[c] %@", value)).firstMatch
    }

    private func segment(_ label: String) -> XCUIElement {
        app.descendants(matching: .any).matching(identifier: "tabslider").buttons.matching(NSPredicate(format: "label BEGINSWITH[c] %@", label)).firstMatch
    }

    private func text(containing value: String) -> XCUIElement {
        app.descendants(matching: .any).matching(NSPredicate(format: "label CONTAINS[c] %@", value)).firstMatch
    }

    private func back() {
        let back = app.navigationBars.buttons.element(boundBy: 0)
        if back.waitForExistence(timeout: 5) { back.tap() }
    }

    private func scrollTo(_ element: XCUIElement) {
        var tries = 0
        while !element.isHittable && tries < 8 {
            app.swipeUp()
            tries += 1
        }
    }

    /// iOS offers to save the password after a login; the journey says Not Now.
    /// The last login code in the test server's mail log (MAIL_LOG, passed
    /// as TEST_RUNNER_MAIL_LOG; the simulator reads the Mac's files).
    private func emailedCode() -> String? {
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

    private func dismissSavePassword() {
        let springboard = XCUIApplication(bundleIdentifier: "com.apple.springboard")
        for source in [app!, springboard] {
            let notNow = source.buttons["Not Now"]
            if notNow.waitForExistence(timeout: 6) {
                notNow.tap()
                sleep(2)
                return
            }
        }
    }

    private func allowLocationIfAsked() {
        let springboard = XCUIApplication(bundleIdentifier: "com.apple.springboard")
        let allow = springboard.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'While Using'")).firstMatch
        if allow.waitForExistence(timeout: 5) { allow.tap() }
    }
}
