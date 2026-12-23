import XCTest

/// The whole creator side, tapped through like a member would, against the
/// test server CI starts on this Mac (`browser:seed --reference=fixture --ios`):
/// Mia (influencer@sandbox.test) with a booking today, one to deliver,
/// one to rate and open dates to request. Every step leaves a screenshot in
/// the test results; a missing screen fails the run.
@MainActor
final class CreatorJourneyTests: JourneyTestCase {
    override func setUp() async throws {
        continueAfterFailure = true
        app = XCUIApplication()
        app.launch()
    }

    func testCreatorFromAToZ() throws {
        // 1. Log in with the emailed code (read from the test server's mail
        // log; the code boxes sign in by themselves).
        try step("Log in") {
            try logIn(as: "influencer@sandbox.test", until: text(containing: "Hello,"))
        }

        // 2. Home: no bell any more, updates live in the Inbox.
        step("Home") {
            XCTAssertTrue(text(containing: "Next booking").waitForExistence(timeout: 15))
            shot("02-home")
            XCTAssertFalse(button(beginning: "Activity").exists, "Home has no bell")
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
            swipeThrough(["Upcoming", "Requests", "Delivery", "Past"])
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

        // 5c. Home: the next booking.
        step("Home links") {
            app.tabBars.buttons["Home"].tap()
            let next = text(containing: "Sunday Brunch Club")
            XCTAssertTrue(next.waitForExistence(timeout: 20), "Home should show the next booking")
            tap(next, until: button("Conversation"), "The next booking should open")
            assertRunning("next booking")
            back()
        }

        // 6. The conversation.
        step("Inbox") {
            app.tabBars.buttons["Inbox"].tap()
            let row = text(containing: "Sunday Brunch Club")
            XCTAssertTrue(row.waitForExistence(timeout: 20), "The inbox should list a conversation")
            shot("14-inbox")
            segment("Updates").tap()
            let update = app.collectionViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Harbour Kitchen'")).firstMatch
            if update.waitForExistence(timeout: 10) {
                shot("14b-updates")
                update.tap()
                sleep(3)
                assertRunning("update")
                shot("14c-update-opened")
                back()
            } else {
                XCTAssertTrue(text(containing: "No updates yet").exists, "Updates should list or say there are none")
                shot("14b-updates-empty")
            }
            segment("Messages").tap()
            XCTAssertTrue(row.waitForExistence(timeout: 20))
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
            let standard = button("Standard")
            XCTAssertTrue(standard.waitForExistence(timeout: 20), "A member has the Standard finish")
            standard.tap()
            // Finishes come with the status: a Member sees the next ones, dimmed.
            let locked = button(beginning: "Rose gold")
            XCTAssertTrue(locked.exists, "The finishes to reach are shown")
            XCTAssertFalse(locked.isEnabled, "A finish above the status cannot be picked")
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
}
