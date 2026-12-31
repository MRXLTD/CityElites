import XCTest

/// The whole creator side, tapped through like a member would, against the
/// test server CI starts on this Mac (`browser:seed --reference=fixture --ios`):
/// Mia (influencer@sandbox.test) with a booking today, one to deliver,
/// one to rate and open dates to request. In seven parts, run in this order.
/// Every step leaves a screenshot in the test results; a missing screen fails the run.
@MainActor
final class CreatorJourneyTests: JourneyTestCase {
    override func setUp() async throws {
        continueAfterFailure = true
        app = XCUIApplication()
        // The system's photo picker cannot be driven: a photo from the Mac stands in for it.
        app.launchArguments = ["-journey.calm", "YES", "-journey.photo", ProcessInfo.processInfo.environment["PHOTO"] ?? "none"]
        app.launch()
    }

    private let address = "influencer@sandbox.test"

    /// An invitation's card wherever it lies on the page, not the map pin with the same title.
    private func anyCard(_ title: String) -> XCUIElement? {
        app.buttons.matching(NSPredicate(format: "label CONTAINS[c] %@", title)).allElementsBoundByIndex.first { $0.frame.height > 100 }
    }

    /// Drawing the list down at its top opens the map (user decision 2026-12-30).
    private func closeMap() {
        let close = button("Close the map")
        if close.exists { close.tap(); sleep(1) }
    }

    /// A web link opens in a drawer over the app (user decision 2026-12-31).
    private func openAndCloseLink() {
        button("I represent a brand").tap()
        let link = app.links["Privacy policy"].firstMatch
        XCTAssertTrue(link.waitForExistence(timeout: 15), "The form leads to the privacy policy")
        scrollTo(link)
        link.tap()
        let address = app.descendants(matching: .any)["web-address"].firstMatch
        XCTAssertTrue(address.waitForExistence(timeout: 15), "The page opens in the drawer")
        XCTAssertTrue(button("Load again").exists, "It can be loaded again")
        sleep(3)
        shot("00b-link")
        button("More").tap()
        XCTAssertTrue(button("Open in external browser").waitForExistence(timeout: 10), "The one thing behind the dots")
        shot("00c-link-menu")
        // Beside the menu: it closes.
        app.coordinate(withNormalizedOffset: CGVector(dx: 0.3, dy: 0.8)).tap()
        sleep(1)
        button("Close").tap()
        XCTAssertTrue(address.waitForNonExistence(timeout: 10), "The drawer closes")
        back()
    }

    func test1HomeDiscoverAndBookings() throws {
        // 1. Log in with the emailed code (read from the test server's mail
        // log; the code boxes sign in by themselves).
        // Coming back to the login leaves no keyboard over the form (user report 2026-12-31).
        step("Back at the login") {
            let email = app.textFields.firstMatch
            XCTAssertTrue(email.waitForExistence(timeout: 20), "The login screen should show")
            email.tap()
            email.typeText("m")
            tap(button("Request access"), until: button("Activate your card"), "Request access should open")
            openAndCloseLink()
            back()
            XCTAssertTrue(title("Welcome").waitForExistence(timeout: 10), "The login should be back")
            sleep(2)
            shot("00-login-again")
            XCTAssertFalse(app.keyboards.firstMatch.exists, "No keyboard stands over the login")
            email.tap()
            email.typeText(XCUIKeyboardKey.delete.rawValue)
        }

        try step("Log in") {
            try logIn(as: address, until: text(containing: "Hello,"))
        }

        // 2. Home: the bell and one's own photo beside the greeting (user decision 2026-12-30).
        step("Home") {
            XCTAssertTrue(text(containing: "Sunday Brunch Club").waitForExistence(timeout: 15), "Home should show the next booking")
            shot("02-home")
            XCTAssertTrue(button(beginning: "Notifications").exists, "Home has the bell")
            let greeting = app.staticTexts.matching(identifier: "page-title").firstMatch
            XCTAssertEqual(greeting.frame.midY, button("Your profile").frame.midY, accuracy: 6, "The greeting and one's own photo share a line")
            shotScrolled("02b-home-scrolled", short: true)
            // The card is a tile (user decision 2026-12-26).
            button("My Card").tap()
            let away = app.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.5))
            XCTAssertTrue(text(containing: "Card number").waitForExistence(timeout: 15), "The tile should open the card")
            shot("02c-home-card")
            away.tap()
            sleep(1)
        }

        // 3. Discover, an invitation, and a request.
        step("Discover and request") {
            openTab("Discover")
            allowLocationIfAsked()
            XCTAssertTrue(app.scrollViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Harbour Kitchen'")).firstMatch.waitForExistence(timeout: 20), "Discover should load")
            shot("04-discover")
            // Booked already: it is in Bookings, not here (user decision 2026-12-31).
            XCTAssertNil(anyCard("Sunday Brunch Club"), "Discover should leave out what they have booked")
            // Another order: the cards glide to their new places (the lunch is
            // newer than the dinner, and later), and nothing above them moves.
            // A little only: the pill has to stay in reach.
            let low = app.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.8))
            low.press(forDuration: 0.05, thenDragTo: app.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.55)), withVelocity: .slow, thenHoldForDuration: 0.3)
            sleep(1)
            let order = button("Sort by")
            let place = order.frame.minY
            film("discover-sort") {
                for (name, dinnerFirst) in [("Latest", false), ("Earliest", true), ("Near you", true)] {
                    order.tap()
                    let choice = app.buttons.matching(NSPredicate(format: "label ==[c] %@", name)).firstMatch
                    XCTAssertTrue(choice.waitForExistence(timeout: 5), "The menu should offer \(name)")
                    choice.tap()
                    sleep(2)
                    XCTAssertEqual(order.value as? String, name, "The pill should say \(name)")
                    XCTAssertEqual(order.frame.minY, place, accuracy: 1, "Sorting by \(name) should leave the page where it is")
                    // One card in a row: what is not there yet comes further down.
                    let dinner: CGFloat = anyCard("Tasting menu for two")?.frame.minY ?? 9999
                    let lunch: CGFloat = anyCard("Ten euros for your next lunch")?.frame.minY ?? 9999
                    XCTAssertEqual(dinner < lunch, dinnerFirst, "\(name) should put the \(dinnerFirst ? "dinner" : "lunch") first")
                }
            }
            shot("04a-discover-sorted")
            app.swipeDown(velocity: .slow)
            sleep(1)
            closeMap()
            film("discover-map") {
                thumbTap(button("Open the map"))
                sleep(1)
                XCTAssertTrue(button("Close the map").exists, "The map should open nearly full screen")
                shot("04e-discover-map")
                closeMap()
            }
            // Thrown back to its top the page lands there; the map takes a swipe of its own (user decision 2026-12-31).
            app.swipeUp(velocity: .fast)
            app.swipeDown(velocity: .fast)
            sleep(2)
            XCTAssertTrue(button("Open the map").exists, "Throwing the page back to its top should leave the map closed")
            let list = app.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.5))
            list.press(forDuration: 0.05, thenDragTo: list.withOffset(CGVector(dx: 0, dy: 330)), withVelocity: .default, thenHoldForDuration: 0.1)
            sleep(2)
            XCTAssertTrue(button("Close the map").exists, "Drawing the list down should open the map")
            let handle = button("Close the map").coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.5))
            handle.press(forDuration: 0.05, thenDragTo: handle.withOffset(CGVector(dx: 0, dy: -300)), withVelocity: .default, thenHoldForDuration: 0.1)
            sleep(2)
            XCTAssertTrue(button("Open the map").exists, "Drawing the list up should close the map")
            // Two small cards in a row, and back to one large one.
            film("discover-grid") {
                thumbTap(button("Grid"))
                sleep(1)
                if let dinner = anyCard("Tasting menu for two"), let lunch = anyCard("Ten euros for your next lunch") {
                    XCTAssertEqual(dinner.frame.minY, lunch.frame.minY, accuracy: 2, "The grid puts two cards side by side")
                }
                shot("04d-discover-grid")
                thumbTap(button("List"))
                sleep(1)
            }
            // Saved: no brand yet, then the way to keep one; the heart itself is on a brand's profile.
            thumbTap(chip("Saved"))
            XCTAssertTrue(text(containing: "No brand saved yet").waitForExistence(timeout: 15), "Saved says how to keep a brand")
            shot("04c-discover-saved-none")
            thumbTap(chip("For you"))
            sleep(1)
            // The cards sit below the filters, their titles beside the floating
            // tab bar (a tap there lands on the bar), and a swipe that starts
            // on the map pans the map instead of the list. So: tap the card's
            // photo, its upper part, which is clear of the bar.
            XCTAssertTrue(text(containing: "Tasting menu for two").waitForExistence(timeout: 20), "Discover should list the tasting menu")
            // The second card stands behind the tab bar at first.
            for _ in 0 ..< 4 where (anyCard("Tasting menu for two")?.frame.midY ?? 9999) > app.frame.height * 0.72 {
                app.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.8)).press(forDuration: 0.05, thenDragTo: app.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.55)), withVelocity: .slow, thenHoldForDuration: 0.3)
                sleep(1)
            }
            shot("04b-discover-card")
            anyCard("Tasting menu for two")?.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.25)).tap()
            // Some dates are booked at once: the button then says so.
            let request = app.buttons.matching(NSPredicate(format: "label ==[c] 'Request' OR label ==[c] 'Book now'")).firstMatch
            XCTAssertTrue(request.waitForExistence(timeout: 20), "The invitation should offer a request")
            shot("05-invitation")
            let slot = app.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'left'")).firstMatch
            scrollTo(slot)
            slot.tap()
            // Half behind the bar with the button, a tap lands on the bar.
            if !slot.isSelected { app.swipeUp(velocity: .slow); sleep(1); slot.tap() }
            let location = app.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Rua do Porto' OR label ==[c] 'Lisbon'")).firstMatch
            if location.exists {
                scrollTo(location)
                location.tap()
                // Half behind the bar with the button, a tap lands on the bar.
                if !request.isEnabled { app.swipeUp(velocity: .slow); location.tap() }
            }
            XCTAssertTrue(request.isEnabled, "With a date and a location the request can be sent")
            request.tap()
            // Asking begins the conversation and leads there (user decision 2026-12-31), and the invitation says that there is a booking.
            // This date is booked at once, so writing is open already.
            XCTAssertTrue(app.textFields["Write a message"].waitForExistence(timeout: 20), "Asking should open the conversation")
            shot("06-requested")
            back()
            XCTAssertTrue(button("View booking").waitForExistence(timeout: 20), "The invitation should lead to the booking")
            shot("06b-view-booking")
            back()
        }

        // 4. Today's booking: card, another date.
        step("Today's booking") {
            openTab("Bookings")
            segment("Upcoming").tap()
            let booking = waitForCard("Sunday Brunch Club")
            XCTAssertNotNil(booking, "Today's booking should be listed")
            shot("07-bookings")
            booking?.tap()
            XCTAssertTrue(button("Open card").waitForExistence(timeout: 20), "Today's booking shows the card")
            shot("08-booking-today")

            button("Open card").tap()
            sleep(2)
            shot("09-my-card")
            app.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.5)).tap()

            XCTAssertFalse(button("Show PIN").exists, "No PIN any more: the card only")

            // The iPhone's own form for a new event, filled in (user decision 2026-12-25).
            let calendar = button("Add to calendar")
            scrollTo(calendar)
            calendar.tap()
            // iOS starts its own program for it, which takes half a minute on a cold simulator.
            XCTAssertTrue(app.navigationBars.buttons["Cancel"].waitForExistence(timeout: 60), "The calendar's form should open")
            sleep(1)
            shot("09b-calendar")
            app.navigationBars.buttons["Cancel"].firstMatch.tap()
            let discard = app.buttons.matching(NSPredicate(format: "label BEGINSWITH[c] 'Discard'")).firstMatch
            if discard.waitForExistence(timeout: 2) { discard.tap() }

            let change = button("Propose another date")
            scrollTo(change)
            let option = app.buttons.matching(NSPredicate(format: "label CONTAINS[c] '11:00'")).firstMatch
            // Retried: a system prompt can interrupt the first tap.
            tap(change, until: option, "Another date should be offered")
            option.tap()
            backFromConversation("A proposed date should lead to the conversation")
            XCTAssertTrue(button("Withdraw").waitForExistence(timeout: 20), "The proposal should be pending")
            shot("11-new-date-proposed")
            back()
        }

        // 5. Deliver content and rate.
        step("Deliver and rate") {
            segment("Now").tap()
            let booking = waitForCard("Wine pairing night")
            XCTAssertNotNil(booking, "What is to be delivered stands under Now")
            shot("11-now")
            booking?.tap()
            let submit = button("Deliver content")
            XCTAssertTrue(submit.waitForExistence(timeout: 20))
            XCTAssertTrue(title("This is advertising").exists, "What the law asks stands on the booking")
            shot("11b-advertising")
            scrollTo(submit)
            submit.tap()
            let link = app.textFields.firstMatch
            XCTAssertTrue(link.waitForExistence(timeout: 10))
            link.tap()
            link.typeText("https://instagram.com/p/ci-journey\n")
            XCTAssertFalse(button("Send").isEnabled, "Nothing goes out that isn't marked as an ad")
            // A second link and a screenshot of a Story (user decision 2026-12-25).
            button("Add a link").tap()
            let second = app.textFields["Link 2"].firstMatch
            XCTAssertTrue(second.waitForExistence(timeout: 5), "A second link should get its own field")
            second.tap()
            second.typeText("https://tiktok.com/@mia/video/2\n")
            let pictures = button("Add pictures")
            scrollTo(pictures)
            pictures.tap()
            XCTAssertTrue(button("Remove picture 1").waitForExistence(timeout: 20), "The picture should upload")
            let marked = button("It’s marked as an ad")
            scrollTo(marked)
            marked.tap()
            shot("12-delivery-sheet")
            button("Send").tap()
            backFromConversation("Delivering should lead to the conversation")
            XCTAssertTrue(text(containing: "ci-journey").waitForExistence(timeout: 20), "The delivery should show on the booking")
            let picture = button("Picture 1")
            scrollTo(picture)
            shot("12b-delivered")
            picture.tap()
            XCTAssertTrue(button("Close").waitForExistence(timeout: 10), "A tap should open the picture whole")
            // It never came until 0.22.0, and only the picture showed it.
            XCTAssertTrue(app.images["delivered-picture"].waitForExistence(timeout: 20), "The picture itself should be there")
            shot("12c-picture")
            button("Close").tap()
            back()
            // Rated once it is completed (user decision 2026-12-30): the brunch of three days ago.
            let rate = button(beginning: "Rate your collaboration, ")
            XCTAssertTrue(rate.waitForExistence(timeout: 20), "A completed booking asks for its rating")
            scrollTo(rate)
            rate.tap()
            let stars = button("5 of 5 stars")
            XCTAssertTrue(stars.waitForExistence(timeout: 20), "The rating should open")
            scrollTo(stars)
            stars.tap()
            let send = button("Send rating")
            scrollTo(send)
            send.tap()
            XCTAssertTrue(text(containing: "once both of you have rated").waitForExistence(timeout: 20), "The rating should be saved")
            shot("13-delivered-and-rated")
            back()
        }

    }

    func test2ListsAndInbox() throws {
        try stillIn(as: address, until: text(containing: "Hello,"))

        // 5b. Every list opens its bookings (the requested one included).
        step("Every bookings tab") {
            openTab("Bookings")
            swipeThrough(["Now": "Now", "Upcoming": "Upcoming", "Requests": "Requests"], shot: "13a-swiped")
            for scope in ["Requests", "Upcoming", "Now", "Past"] {
                // Past is a page of its own, behind the round button (user decision 2026-12-30).
                if scope == "Past" { button("Past").tap() } else { segment(scope).tap() }
                sleep(2)
                guard let row = card("Tasting") ?? card("Brunch") ?? card("Wine") ?? card("Sunset") else {
                    // A date with Instant Book confirms the request at once, so it
                    // may sit in Upcoming rather than Requests; Upcoming always has one.
                    XCTAssertNotEqual(scope, "Upcoming", "Upcoming should list a booking")
                    shot("13b-\(scope.lowercased())-empty")
                    continue
                }
                tap(row, until: scope == "Past" ? button("Open conversation") : button("Conversation"), "\(scope): the booking should open")
                assertRunning("\(scope) booking")
                shot("13b-\(scope.lowercased())-booking")
                back()
                if scope == "Past" { shot("13c-past"); back() }
            }
        }

        // 5c. Home: the next booking.
        step("Home links") {
            openTab("Home")
            let next = text(containing: "Sunday Brunch Club")
            XCTAssertTrue(next.waitForExistence(timeout: 20), "Home should show the next booking")
            tap(next, until: button("Conversation"), "The next booking should open")
            assertRunning("next booking")
            back()
        }

        // 6. The conversation.
        step("Inbox") {
            openTab("Inbox")
            let row = text(containing: "Sunday Brunch Club")
            XCTAssertTrue(row.waitForExistence(timeout: 20), "The inbox should list a conversation")
            shot("14-inbox")
            // One list in tabs (user decision 2026-12-30).
            for scope in ["Unread", "Upcoming", "Requests", "All"] {
                thumbTap(segment(scope))
                sleep(1)
                XCTAssertTrue(segment(scope).isSelected, "One tap should open \(scope)")
                shot("14a-inbox-\(scope.lowercased())")
            }
            // What happened is behind the bell on Home.
            openTab("Home")
            button(beginning: "Notifications").tap()
            XCTAssertTrue(title("Notifications").waitForExistence(timeout: 20), "The bell should open the notifications")
            sleep(2)
            shot("14b-notifications")
            back()
            openTab("Inbox")
            XCTAssertTrue(row.waitForExistence(timeout: 20))
            row.tap()
            let composer = app.textFields["Write a message"]
            XCTAssertTrue(composer.waitForExistence(timeout: 20))
            composer.tap()
            composer.typeText("Hello from the iOS journey")
            tap(button("Send"), until: text(containing: "Hello from the iOS journey"), "The message should appear")
            shot("15-thread")
        }

        // 6b. Behind the "…": Report, and Block, which an upcoming booking stops.
        step("Report and block") {
            hideKeyboard()
            let more = app.navigationBars.buttons["More"]
            let report = button("Report this conversation")
            tap(more, until: report, "The chat should have a menu")
            shot("15b-more")
            report.tap()
            let send = button("Send report")
            XCTAssertTrue(send.waitForExistence(timeout: 10))
            XCTAssertFalse(send.isEnabled, "A report needs a reason")
            button("Scam or spam").tap()
            fill("Tell us more", "Asked me to pay outside the app.")
            shot("15c-report")
            hideKeyboard()
            scrollTo(send)
            send.tap()
            XCTAssertTrue(title("Thank you").waitForExistence(timeout: 20), "The report should be sent")
            shot("15d-reported")
            button("Done").tap()

            let block = button(beginning: "Block ")
            tap(more, until: block, "The menu should open again")
            block.tap()
            let yes = app.alerts.buttons["Block"]
            XCTAssertTrue(yes.waitForExistence(timeout: 10), "Blocking asks first")
            shot("15e-block")
            yes.tap()
            XCTAssertTrue(text(containing: "Cancel it first").waitForExistence(timeout: 15), "An upcoming booking comes first")
            shot("15f-block-refused")
            app.alerts.buttons["Cancel"].tap()
            back()
        }

    }

    func test3Me() throws {
        try stillIn(as: address, until: text(containing: "Hello,"))

        // 7. Me: profile, account, card, settings, log out.
        step("Me") {
            openTab("Me")
            XCTAssertTrue(text(containing: "View my profile").waitForExistence(timeout: 15))
            shot("16-me")

            text(containing: "View my profile").tap()
            XCTAssertTrue(button("Edit").waitForExistence(timeout: 20), "Your own profile offers Edit")
            shot("17-my-profile")
            // Two tabs as wide as the page, changed by a tap or a swipe below them.
            segment("About").tap()
            let known = text(containing: "Good to know")
            XCTAssertTrue(known.waitForExistence(timeout: 10), "About says what is good to know")
            sleep(1)
            shot("17b-my-profile-about")
            scrollTo(known)
            known.swipeLeft()
            XCTAssertTrue(text(containing: "Past collaborations").waitForExistence(timeout: 10), "A swipe leads to Collaborations")
            sleep(1)
            XCTAssertTrue(segment("Collaborations").isSelected, "The slider follows the swipe")
            // One's own photo asks first; seen large they are swiped through.
            app.swipeDown(velocity: .fast)
            app.swipeDown(velocity: .fast)
            sleep(1)
            tap(button(beginning: "View or change your photo"), until: button("View photo"), "One's own photo asks first")
            tap(button("View photo"), until: button("Close"), "The photo opens large")
            sleep(1)
            shot("17c-photos")
            app.swipeLeft()
            sleep(1)
            shot("17d-photos-second")
            button("Close").tap()
            back()

            button(beginning: "Your profile").tap()
            let knownAs = app.textFields["Known as"]
            XCTAssertTrue(knownAs.waitForExistence(timeout: 20), "Account should load")
            shot("18-account")
            // The same picture framed again, opened where it was framed before.
            button("Reframe").tap()
            XCTAssertTrue(button("Use this photo").waitForExistence(timeout: 20), "A photo can be framed again")
            sleep(1)
            shot("18d-reframe")
            button("Cancel").tap()
            // A new photo is framed in a circle before it goes up.
            button("Change photo").tap()
            let use = button("Use this photo")
            XCTAssertTrue(use.waitForExistence(timeout: 10), "A new photo should be framed first")
            sleep(1)
            shot("18a-photo")
            let framing = text(containing: "Photo framing")
            framing.pinch(withScale: 1.7, velocity: 1.5)
            framing.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.5))
                .press(forDuration: 0.1, thenDragTo: framing.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.56)))
            sleep(1)
            shot("18b-photo-zoomed")
            use.tap()
            XCTAssertTrue(button("Change photo").waitForExistence(timeout: 30), "The framed photo should upload")
            sleep(2)
            shot("18c-photo-changed")
            let edit = button("Edit your About page")
            scrollTo(edit)
            edit.tap()
            XCTAssertTrue(button("Add a detail").waitForExistence(timeout: 20), "The About page is edited on its own")
            shot("18e-about")
            button("Add a detail").tap()
            button("Ready within").tap()
            fill("What to know", "Two days after the visit")
            button("Save").tap()
            XCTAssertTrue(text(containing: "Two days after the visit").waitForExistence(timeout: 20), "A detail is saved at once")
            shot("18f-about-saved")
            back()
            app.swipeDown(velocity: .fast)
            app.swipeDown(velocity: .fast)
            sleep(1)
            scrollTo(knownAs)
            // At its end, where the text stands: from there it can be deleted.
            knownAs.coordinate(withNormalizedOffset: CGVector(dx: 0.98, dy: 0.5)).tap()
            knownAs.typeText(String(repeating: XCUIKeyboardKey.delete.rawValue, count: 40) + "Mia Tested")
            // Save is there once something has changed, and then says so (user decision 2026-12-30).
            knownAs.typeText("\n")
            let save = button("Save")
            XCTAssertTrue(save.waitForExistence(timeout: 10), "A change should bring Save")
            shot("18g-account-changed")
            scrollTo(save)
            save.tap()
            XCTAssertTrue(button("Saved").waitForExistence(timeout: 20), "It should say that it is saved")
            shot("19-account-saved")
            back()

            button(beginning: "Card settings").tap()
            let standard = button("Electric")
            XCTAssertTrue(standard.waitForExistence(timeout: 20), "A member has the Electric finish")
            standard.tap()
            // Finishes come with the status: a Member sees the next ones, dimmed.
            let locked = button(beginning: "Rose gold")
            XCTAssertTrue(locked.exists, "The finishes to reach are shown")
            XCTAssertFalse(locked.isEnabled, "A finish above the status cannot be picked")
            sleep(2)
            shot("20-card-settings")
            // A status over the strip brings its finishes to the front.
            button("Club").tap()
            XCTAssertTrue(text(containing: "Reach Club").waitForExistence(timeout: 5), "The status in front says how to get there")
            sleep(1)
            shot("20b-card-settings-club")
            button("City Elite").tap()
            sleep(1)
            shot("20c-card-settings-elite")
            back()

            // A new request with its topic, and the ones before (user decision 2026-12-30).
            button(beginning: "Member support").tap()
            XCTAssertTrue(title("Member support").waitForExistence(timeout: 10), "Member support should open")
            XCTAssertTrue(text(containing: "What is it about?").waitForExistence(timeout: 10), "A new request begins with its topic")
            shot("20d-support")
            back()

            button(beginning: "App settings").tap()
            XCTAssertTrue(title("App settings").waitForExistence(timeout: 10), "App settings should open")
            shot("21-app-settings")
            back()

            // Privacy & security, for creators and brands (user decision 2026-12-25).
            button(beginning: "Privacy & security").tap()
            XCTAssertTrue(text(containing: "This device").waitForExistence(timeout: 20), "The page should list where they are logged in")
            shot("21b-privacy")
            button("Change password").tap()
            XCTAssertTrue(button("Save password").waitForExistence(timeout: 10), "A password is changed in a sheet")
            shot("21c-password")
            button("Cancel").tap()
            let export = button("Download my data")
            scrollTo(export)
            export.tap()
            let sheet = app.otherElements["ActivityListView"]
            XCTAssertTrue(sheet.waitForExistence(timeout: 60), "The file should be offered to save or share")
            sleep(2)
            shot("21d-my-data")
            closeShareSheet()
            let policy = button("Privacy policy")
            scrollTo(policy)
            policy.tap()
            XCTAssertTrue(text(containing: "Version of").waitForExistence(timeout: 20), "The policy should open")
            shot("21e-privacy-policy")
            back()
            back()

            logOut()
            shot("22-logged-out")
        }
    }

    /// A login saved on the phone signs in with one look (user decision
    /// 2026-12-24): iOS fills in the email and, out of sight, the password.
    /// The simulator never offers to save one, so it is put in iOS's own list
    /// first. Face ID says yes by itself while the file FACE stands (see the workflow).
    func test4SavedLogin() throws {
        let face = ProcessInfo.processInfo.environment["FACE"] ?? ""
        FileManager.default.createFile(atPath: face, contents: nil)
        defer { try? FileManager.default.removeItem(atPath: face) }
        let home = text(containing: "Hello,")
        startLoggedOut(home)

        step("Save a login: it is filled in at once") {
            openPasswords()
            app.buttons.matching(NSPredicate(format: "label BEGINSWITH[c] 'Create New Password'")).allElementsBoundByIndex.last?.tap()
            replace(app.textFields["UserNameTextField"], with: address)
            replace(app.textFields["PasswordTextField"], with: "password")
            app.buttons["SaveButton"].tap()
            allowSavedLogin()
            XCTAssertTrue(home.waitForExistence(timeout: 30), "Email and password should arrive together, and sign in")
            dismissSavePassword()
        }

        step("Choose it after Use a different email") {
            openTab("Me")
            logOut()
            let email = app.textFields.firstMatch
            XCTAssertTrue(email.waitForExistence(timeout: 30), "The login screen should show")
            email.tap()
            email.typeText("somebody@else.test")
            tap(button("Continue"), until: button("Use a different email"), "The next step can be left again")
            button("Use a different email").tap()
            sleep(2)
            shot("22b-another-email")
            openPasswords(tapsField: false)
            let saved = NSPredicate(format: "label ==[c] %@", address)
            app.staticTexts.matching(identifier: "AccountItem").matching(saved).firstMatch.tap()
            allowSavedLogin()
            XCTAssertTrue(home.waitForExistence(timeout: 30), "The saved login should sign in there too")
        }

        // Three times: what faded out at Log out came back with the next login, on Me, now and then.
        for round in 1 ... 3 {
            step("Choose it from the list: one look and in, on Home (\(round))") {
                openTab("Me")
                logOut()
                openPasswords()
                if round == 1 { shot("23-saved-login") }
                let saved = NSPredicate(format: "label ==[c] %@", address)
                app.staticTexts.matching(identifier: "AccountItem").matching(saved).firstMatch.tap()
                allowSavedLogin()
                XCTAssertTrue(home.waitForExistence(timeout: 30), "One look should sign in, and open Home")
                if round == 1 { shot("24-signed-in-with-one-look") }
            }
        }
    }

    /// Push: iOS asks once, and a tapped notice opens the page it is about, with
    /// the app open and with it closed. The Mac plays Apple (see the workflow).
    func test5Push() throws {
        try stillIn(as: address, until: text(containing: "Hello,"))

        step("Turn on notifications") {
            let on = button("Turn on")
            XCTAssertTrue(on.waitForExistence(timeout: 20), "Home should offer notifications")
            shot("25-push-card")
            on.tap()
            let allow = XCUIApplication(bundleIdentifier: "com.apple.springboard").buttons["Allow"]
            XCTAssertTrue(allow.waitForExistence(timeout: 15), "iOS should ask")
            shot("25b-push-asked")
            allow.tap()
            XCTAssertTrue(on.waitForNonExistence(timeout: 15), "The card should go")
        }

        step("Email and Push for each kind") {
            openTab("Me")
            button(beginning: "App settings").tap()
            XCTAssertTrue(title("App settings").waitForExistence(timeout: 10), "App settings should open")
            let email = button("Reminders: Email")
            XCTAssertTrue(email.waitForExistence(timeout: 10), "Every kind should have its ticks")
            scrollTo(button("New invitations: Push"))
            shot("26-notice-ticks")
            XCTAssertEqual(email.value as? String, "On", "A kind never touched is on")
            email.tap()
            sleep(3)
            XCTAssertEqual(email.value as? String, "Off", "The tick should stay off once saved")
            XCTAssertEqual(button("Reminders: Push").value as? String, "On", "Push has a tick of its own")
            back()
        }

        step("A notice while the app is open") {
            openTab("Home")
            let code = ProcessInfo.processInfo.environment["MIA_BOOKING"] ?? ""
            push("Your booking tomorrow", "Show your card when you arrive", url: "/bookings/\(code)")
            let notice = banner("Your booking tomorrow")
            XCTAssertTrue(notice.waitForExistence(timeout: 20), "A banner should show over the app")
            shot("27-push-banner")
            notice.tap()
            if !button("Conversation").waitForExistence(timeout: 10) {
                // It leaves by itself after some seconds, on a slow Mac before the tap: once more, without a picture.
                push("Your booking tomorrow", "Show your card when you arrive", url: "/bookings/\(code)")
                XCTAssertTrue(notice.waitForExistence(timeout: 20), "A second banner should show")
                notice.tap()
            }
            XCTAssertTrue(button("Conversation").waitForExistence(timeout: 20), "The tap should open the booking")
            XCTAssertTrue(app.tabBars.buttons["Bookings"].isSelected, "On the tab it belongs to")
            shot("27b-push-opened")
            // Leaving the tab and coming back starts at its list again.
            openTab("Home")
            openTab("Bookings")
            XCTAssertTrue(segment("Upcoming").waitForExistence(timeout: 10), "On the lists")
        }

        step("A notice with the app closed") {
            app.terminate()
            push("The Club", "Something new for you", url: "/inbox?tab=updates")
            let notice = banner("Something new for you")
            XCTAssertTrue(notice.waitForExistence(timeout: 20), "A banner should show on the Home Screen")
            shot("28-push-closed")
            notice.tap()
            XCTAssertTrue(app.wait(for: .runningForeground, timeout: 30), "The tap should open the app")
            XCTAssertTrue(app.tabBars.buttons["Home"].waitForExistence(timeout: 30), "The app should start")
            XCTAssertTrue(title("Notifications").waitForExistence(timeout: 20), "On the notifications")
            shot("28b-push-launched")
        }
    }

    /// A suspended member logs in to one page only, and writes to support from it.
    /// Whoever ends a pause by logging in is welcomed back, once (user decisions 2026-12-25).
    func test6SuspendedAndWelcomeBack() throws {
        startLoggedOut(text(containing: "Hello,"))

        try step("Suspended: Get support and Log out, nothing else") {
            try logIn(as: "suspended@sandbox.test", until: title("Card deactivated"))
            XCTAssertFalse(app.tabBars.firstMatch.exists, "There should be no tabs")
            shot("29-suspended")
            button("Get support").tap()
            fill("How can we help?", "Why was I suspended? I was at every visit.")
            shot("29b-suspended-support")
            hideKeyboard()
            button("Send").tap()
            XCTAssertTrue(title("Message sent").waitForExistence(timeout: 20), "The message should go to the team")
            shot("29c-suspended-sent")
            button("Done").tap()
            logOut()
        }

        try step("Welcome back after a pause") {
            try logIn(as: "paused@sandbox.test", until: title("Welcome back"))
            shot("30-welcome-back")
            tap(button("Continue"), until: text(containing: "Hello,"), "Continue should open the app")
            app.terminate()
            app.launch()
            XCTAssertTrue(text(containing: "Hello,").waitForExistence(timeout: 40), "They are welcomed back once")
        }
    }

    /// The first login of a new creator: five steps, none to skip, and then the app
    /// (user decision 2026-12-25). What the application said is filled in.
    func test7FirstSetup() throws {
        startLoggedOut(text(containing: "Hello,"))

        try step("Set up a creator's account") {
            try logIn(as: "new@sandbox.test", hasPassword: false, until: title("Create a password"))
            XCTAssertFalse(app.tabBars.firstMatch.exists, "The app waits until the setup is done")
            XCTAssertFalse(button("Continue").isEnabled, "A step cannot be skipped")
            shot("31-setup-first")
            setupStep("Create a password", shot: "31a-setup-password") { newPassword() }
            dismissSavePassword()
            // Back a step and on again (user decision 2026-12-31): the password stays as it is.
            XCTAssertTrue(title("Your photos").waitForExistence(timeout: 30), "The photos come next")
            tap(button("Back to the step before"), until: title("Create a password"), "The round button leads back")
            shot("31a-setup-back")
            XCTAssertFalse(button("Back to the step before").exists, "The first step has none")
            tap(button("Continue"), until: title("Your photos"), "Left empty, the password stays")
            setupStep("Your photos", shot: "31b-setup-photo") {
                chooseFirstPhoto()
                // Up to five (user decision 2026-12-26).
                button("Add a photo").tap()
                let use = button("Use this photo")
                XCTAssertTrue(use.waitForExistence(timeout: 15), "One more is framed too")
                sleep(1)
                tap(use, until: button("Photo 2"), "The second photo should be there")
            }
            setupStep("Your name", shot: "31c-setup-name") {
                XCTAssertTrue((app.textFields["City"].value as? String ?? "").contains("Lisbon"), "Their city is there already")
                // Chosen once: a taken one is refused at once.
                replace(field("Username"), with: "mia-travels")
                XCTAssertTrue(text(containing: "This username is taken").waitForExistence(timeout: 20), "A taken username should be refused")
                replace(field("Username"), with: "nora-lind")
                XCTAssertTrue(text(containing: "nora-lind is free").waitForExistence(timeout: 20), "A free one should say so")
                hideKeyboard()
            }
            setupStep("Your social media profiles", shot: "31d-setup-accounts") {
                let handle = app.textFields["Instagram handle"]
                XCTAssertTrue(handle.waitForExistence(timeout: 20))
                XCTAssertNotEqual(handle.value as? String, "Instagram", "The account they applied with is there")
            }
            setupStep("Your birthday", shot: "31e-setup-birthday")
            setupStep("Your number", shot: "31f-setup-phone", last: true) {
                fill("Phone number", "2025550123")
                hideKeyboard()
            }
            XCTAssertTrue(text(containing: "Hello,").waitForExistence(timeout: 30), "The last step opens the app")
            shot("32-setup-done")
        }
    }

    /// The card on Home wears the finish chosen in Card settings at once, without
    /// opening the app again. A City Elite has them all.
    func test8CardOnHome() throws {
        let home = text(containing: "Hello,")
        startLoggedOut(home)

        try step("A new finish shows on Home") {
            try logIn(as: "influencer2@sandbox.test", until: home)
            let card = button("My Card")
            XCTAssertTrue(card.waitForExistence(timeout: 20), "Home should show the card")
            XCTAssertEqual(card.value as? String, "Electric", "The card starts in Electric")
            openTab("Me")
            button(beginning: "Card settings").tap()
            let gold = button("Gold")
            XCTAssertTrue(gold.waitForExistence(timeout: 20), "Card settings should open")
            button("City Elite").tap()
            sleep(1)
            tap(gold, until: app.buttons.matching(NSPredicate(format: "label == 'Gold' AND selected == true")).firstMatch, "Gold should be chosen")
            sleep(2)
            back()
            openTab("Home")
            let changed = expectation(for: NSPredicate(format: "value == 'Gold'"), evaluatedWith: card)
            XCTAssertEqual(XCTWaiter().wait(for: [changed], timeout: 15), .completed, "Home should show the new finish at once")
            shot("33-home-card-gold")
        }
    }

    /// iOS may ask once whether a saved login may be used with this app, which
    /// has no website of its own to vouch for it.
    private func allowSavedLogin() {
        let allow = NSPredicate(format: "label == 'Use & Add App'")
        for place in [app!, XCUIApplication(bundleIdentifier: "com.apple.springboard")] {
            let yes = place.buttons.matching(allow).firstMatch
            if yes.waitForExistence(timeout: 4) { return yes.tap() }
        }
    }

    /// The email's keyboard, its Passwords key, a look, and iOS's list is there.
    private func openPasswords(tapsField: Bool = true) {
        let email = app.textFields.firstMatch
        XCTAssertTrue(email.waitForExistence(timeout: 30), "The login screen should show")
        if tapsField { email.tap() }
        let key = app.buttons["Passwords"]
        XCTAssertTrue(key.waitForExistence(timeout: 15), "The keyboard should offer Passwords")
        key.tap()
        XCTAssertTrue(app.navigationBars["AutoFill Password"].waitForExistence(timeout: 30), "iOS should open its list after a look")
        sleep(2)
    }

    /// Types over what a field of iOS's own form holds.
    private func replace(_ field: XCUIElement, with value: String) {
        XCTAssertTrue(field.waitForExistence(timeout: 15), "iOS's form should have \(field)")
        field.coordinate(withNormalizedOffset: CGVector(dx: 0.95, dy: 0.5)).tap()
        sleep(1)
        field.typeText(String(repeating: XCUIKeyboardKey.delete.rawValue, count: 45) + value)
    }
}
