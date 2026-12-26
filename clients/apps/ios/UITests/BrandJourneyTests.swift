import XCTest

/// The whole brand side, tapped through like a brand would, against the test
/// server CI starts on this Mac: Harbour Kitchen (brand@sandbox.test) with
/// Leo's request waiting, Mia booked for today and Leo's content to approve.
/// CI passes Mia's member code and card number (MIA_CODE, MIA_CARD). In six
/// parts, run in this order.
@MainActor
final class BrandJourneyTests: JourneyTestCase {
    private var environment: [String: String] { ProcessInfo.processInfo.environment }

    override func setUp() async throws {
        continueAfterFailure = true
        app = XCUIApplication()
        // The simulator has no camera and its photo picker cannot be driven:
        // the scanner reads a picture of Mia's card, the builder gets a sample photo.
        app.launchArguments = ["-journey.calm", "YES", "-journey.scan", "https://example.test/\(environment["MIA_CODE"] ?? "")", "-journey.photo", environment["PHOTO"] ?? "none"]
        app.launch()
    }

    private let address = "brand@sandbox.test"

    func test1DeskAndScanner() throws {
        try step("Log in") {
            try logIn(as: address, until: text(containing: "Requests waiting"))
        }

        // 1. The Desk: figures, arrivals, a request.
        step("Desk") {
            XCTAssertTrue(title("Harbour Kitchen").exists, "The Desk is titled with the brand")
            XCTAssertFalse(button(beginning: "Activity").exists, "The Desk has no bell")
            shot("02-desk")
            let request = text(containing: "Leo Eats")
            XCTAssertTrue(request.waitForExistence(timeout: 10), "Leo's request should wait on the Desk")
            shotScrolled("02b-desk-scrolled", short: true)
        }

        // 2. Checking Mia in: the scanned card, then the typed number.
        step("Scan and check in") {
            button("Scan a card").tap()
            XCTAssertTrue(text(containing: "Check that this is the person").waitForExistence(timeout: 20), "A dark card's code should be read")
            XCTAssertTrue(text(containing: "Mia Travels").exists)
            shot("03-scanned")
            let another = button("Scan another")
            scrollTo(another)
            another.tap()
            XCTAssertTrue(text(containing: "Or enter the card number").waitForExistence(timeout: 10))
            shot("04-scanner")
            fill("Card number", "12345678")
            XCTAssertTrue(text(containing: "That card number is not right").waitForExistence(timeout: 5), "A mistyped number is caught at once")
            field("Card number").typeText(String(repeating: XCUIKeyboardKey.delete.rawValue, count: 10) + (environment["MIA_CARD"] ?? ""))
            let find = button("Find member")
            scrollTo(find)
            find.tap()
            let checkIn = button("Check in")
            XCTAssertTrue(checkIn.waitForExistence(timeout: 20), "Mia's booking today should show")
            shot("05-check-in")
            checkIn.tap()
            XCTAssertTrue(text(containing: "is checked in").waitForExistence(timeout: 20))
            shot("06-checked-in")
            back()
        }

    }

    func test2Requests() throws {
        try stillIn(as: address, until: text(containing: "Requests waiting"))

        // 3. Leo's request: conversation, then accept.
        step("Answer a request") {
            openTab("Requests")
            let row = text(containing: "Leo Eats")
            XCTAssertTrue(row.waitForExistence(timeout: 20))
            shot("07-requests")
            tap(row, until: button("Accept"), "The request should open")
            shot("08-request")
            let start = button("Start conversation")
            scrollTo(start)
            start.tap()
            // Straight into the chat, whose first notice shows the invitation.
            XCTAssertTrue(app.textFields["Write a message"].waitForExistence(timeout: 20), "Starting should open the conversation")
            let notice = app.descendants(matching: .any).matching(identifier: "invitation-notice").firstMatch
            XCTAssertTrue(notice.waitForExistence(timeout: 10), "The first notice should show the invitation")
            shot("08b-conversation-started")
            back()
            XCTAssertTrue(button("Conversation").waitForExistence(timeout: 30), "The booking should lead to the conversation now")
            let accept = button("Accept")
            app.swipeDown()
            scrollTo(accept)
            accept.tap()
            XCTAssertTrue(text(containing: "Booking confirmed").waitForExistence(timeout: 20))
            shot("09-confirmed")
            back()
        }

        // 4. Content: send it back, and every list opens.
        step("Delivery and lists") {
            // What follows the visit is in Past, the content waiting for an answer first (user decision 2026-12-25).
            segment("Past").tap()
            // Mia, checked in a moment ago, is in this list too.
            let row = app.scrollViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Leo Eats' AND label CONTAINS[c] 'Wine'")).firstMatch
            XCTAssertTrue(row.waitForExistence(timeout: 20), "Leo's delivered content should be listed")
            tap(row, until: button("Request changes"), "The delivery should open")
            shot("10-delivery")
            let changes = button("Request changes")
            scrollTo(changes)
            changes.tap()
            fill("What should change?", "Please tag the restaurant in the first line.")
            shot("11-request-changes")
            button("Send back").tap()
            XCTAssertTrue(text(containing: "You asked for changes").waitForExistence(timeout: 20))
            shot("12-changes-sent")
            back()
            swipeThrough(["Upcoming": "Upcoming bookings", "Requests": "Requests", "Sent": "Sent invitations", "Past": "Past bookings"], shot: "13a-swiped")
            for scope in ["Upcoming", "Requests", "Sent", "Past"] {
                segment(scope).tap()
                sleep(2)
                shot("13-\(scope.lowercased())")
                assertRunning(scope)
            }
        }

    }

    func test3InvitationsAndClub() throws {
        try stillIn(as: address, until: text(containing: "The Club"))

        // 5. Invitations: open one, pause it, add a date, edit it.
        step("An invitation") {
            openTab("Invitations")
            swipeThrough(["Live": "Live invitations", "Ended": "Ended invitations", "All": "All invitations"], shot: "14a-invitations-swiped")
            thumbTap(segment("Live"))
            let cards = app.scrollViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Tasting menu'"))
            XCTAssertTrue(cards.firstMatch.waitForExistence(timeout: 20))
            shot("14-invitations")
            shotScrolled("14b-invitations-scrolled", short: true)
            cards.firstMatch.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.2)).tap()
            XCTAssertTrue(button("Edit").waitForExistence(timeout: 20))
            shot("15-invitation")
            let add = button("Add a date")
            scrollTo(add)
            add.tap()
            XCTAssertTrue(button("Add this date").waitForExistence(timeout: 10))
            shot("16-add-date")
            button("Add this date").tap()
            XCTAssertTrue(button("Add this date").waitForNonExistence(timeout: 20), "The date should be saved")
            // Places for later today (user decision 2026-12-25).
            let offer = button(beginning: "Offer places tonight")
            scrollTo(offer)
            offer.tap()
            XCTAssertTrue(button("Offer tonight").waitForExistence(timeout: 10))
            sleep(1)
            shot("16b-tonight")
            button("Cancel").tap()
            XCTAssertTrue(button("Offer tonight").waitForNonExistence(timeout: 10))
            button("Edit").tap()
            XCTAssertTrue(title("Edit invitation").waitForExistence(timeout: 10))
            fill("Name", " tonight")
            shot("17-edit")
            let save = button("Save changes")
            app.swipeUp()
            scrollTo(save)
            save.tap()
            XCTAssertTrue(title("Edit invitation").waitForNonExistence(timeout: 20), "The changes should save")
            XCTAssertTrue(text(containing: "tonight").waitForExistence(timeout: 10))
            back()
        }

        // 6. Publish a new one from an empty form.
        step("Publish an invitation") {
            button("New invitation").tap()
            let photo = button("Add a cover")
            XCTAssertTrue(photo.waitForExistence(timeout: 20))
            shot("18-builder")
            photo.tap()
            XCTAssertTrue(button("Use this photo").waitForExistence(timeout: 10))
            shot("19-cropper")
            button("Use this photo").tap()
            XCTAssertTrue(button("Add a photo").waitForExistence(timeout: 20), "The cover should upload")
            fill("Name", "Journey supper")
            fill("What you need from the creator", "Show the counter, the fire and at least two plates of the menu.")
            fill("Experience", "Dinner for two at the counter, drinks included, on the date you book.")
            hideKeyboard()
            // Everything else has its usual choice and waits under More options.
            let more = button(beginning: "More options")
            scrollTo(more)
            more.tap()
            // Something on top from the Club up.
            let club = app.buttons.matching(NSPredicate(format: "label BEGINSWITH[c] 'Club'")).element(boundBy: 1)
            scrollTo(club)
            club.tap()
            XCTAssertTrue(app.steppers.matching(NSPredicate(format: "label CONTAINS[c] 'More guests'")).firstMatch.waitForExistence(timeout: 5), "Choosing a status should ask what it gets")
            shot("20b-perks")
            let days = button("30 days")
            scrollTo(days)
            days.tap()
            XCTAssertTrue(days.isSelected, "A tap should choose the deadline")
            let niche = button(beginning: "Food")
            scrollTo(niche)
            niche.tap()
            shot("20-builder-filled")
            let publish = button("Publish invitation")
            scrollTo(publish)
            XCTAssertTrue(publish.isEnabled, "Nothing should be missing")
            publish.tap()
            XCTAssertTrue(text(containing: "Journey supper").waitForExistence(timeout: 30), "The new invitation should open")
            XCTAssertTrue(button("Edit").waitForExistence(timeout: 20))
            shot("21-published")
            back()
        }

        // 7. The Club, a creator, an invitation to them.
        step("The Club and inviting") {
            openTab("Desk")
            let club = text(containing: "The Club")
            scrollTo(club)
            shot("22-desk-club")
            // "See all" beside the heading: the one after Requests waiting's.
            let links = app.buttons.matching(NSPredicate(format: "label ==[c] 'See all'"))
            let link = links.element(boundBy: links.count - 1)
            scrollTo(link)
            link.tap()
            XCTAssertTrue(text(containing: "members").waitForExistence(timeout: 20), "The Club should load")
            shot("23-club")
            button("Filters").tap()
            XCTAssertTrue(title("Filters").waitForExistence(timeout: 10))
            thumbTap(segment("Newest"))
            sleep(1)
            XCTAssertTrue(segment("Newest").isSelected, "One tap should choose the order")
            shot("24-club-filters")
            XCTAssertTrue(segment("Saved").exists, "The filters should have the brand's own list")
            button("Done").tap()
            let mia = app.scrollViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Mia Travels'")).firstMatch
            XCTAssertTrue(mia.waitForExistence(timeout: 20))
            tap(mia, until: button("Invite"), "Mia's profile should offer Invite")
            // The brand's own list (user decision 2026-12-25): on and off again.
            let save = button(beginning: "Save ")
            XCTAssertTrue(save.exists, "A creator's profile should have the bookmark")
            save.tap()
            let saved = button(beginning: "Remove ")
            XCTAssertTrue(saved.waitForExistence(timeout: 10), "The bookmark should fill")
            shot("25-creator-profile")
            button("Invite").tap()
            let supper = button("Journey supper")
            XCTAssertTrue(supper.waitForExistence(timeout: 20), "The new invitation can be sent")
            supper.tap()
            let date = app.buttons.matching(NSPredicate(format: "label CONTAINS '19:00'")).firstMatch
            if date.waitForExistence(timeout: 5), !date.isSelected { scrollTo(date); date.tap() }
            let place = button(beginning: "Rua do Porto")
            if place.exists { scrollTo(place); place.tap() }
            shot("26-invite")
            let send = button("Send invitation")
            scrollTo(send)
            send.tap()
            XCTAssertTrue(button("Invitation sent").waitForExistence(timeout: 20))
            shot("27-invited")
        }

    }

    func test4InboxAndMe() throws {
        try stillIn(as: address, until: text(containing: "The Club"))

        // 8. The Inbox: a message, then updates.
        step("Inbox") {
            openTab("Inbox")
            // Only conversations someone has written in (user decision 2026-12-25): Mia's, so the list is short.
            let row = app.collectionViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Mia Travels'")).firstMatch
            XCTAssertTrue(row.waitForExistence(timeout: 20), "The Inbox should list the conversation with Mia")
            XCTAssertFalse(app.collectionViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'No messages yet'")).firstMatch.exists, "Nobody has written: not in the list")
            shot("28-inbox")
            shotScrolled("28b-inbox-scrolled", short: true)
            row.tap()
            let composer = app.textFields["Write a message"]
            XCTAssertTrue(composer.waitForExistence(timeout: 20))
            composer.tap()
            composer.typeText("Hello from the brand journey")
            button("Send").tap()
            XCTAssertTrue(text(containing: "Hello from the brand journey").waitForExistence(timeout: 20))
            shot("29-thread")
            back()
            // The list shows it. The test server answers one request at a time and
            // may still hold the thread's long poll (20 s) before this list.
            let sent = app.collectionViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Hello from the brand journey'")).firstMatch
            XCTAssertTrue(sent.waitForExistence(timeout: 45), "The Inbox should show the message just sent")
            swipeThrough(["Messages": "Messages", "Updates": "Updates"], shot: "29b-inbox-swiped")
            segment("Updates").tap()
            let update = app.collectionViews.descendants(matching: .any).matching(NSPredicate(format: "label CONTAINS[c] 'Leo Eats' OR label CONTAINS[c] 'Mia Travels' OR label CONTAINS[c] 'No updates yet'")).firstMatch
            XCTAssertTrue(update.waitForExistence(timeout: 20), "Updates should list or say there are none")
            sleep(1)
            assertRunning("Updates")
            shot("30-updates")
        }

        // 9. Me: profile, account, locations, settings, log out.
        step("Me") {
            openTab("Me")
            XCTAssertTrue(text(containing: "View my profile").waitForExistence(timeout: 15))
            XCTAssertFalse(button(beginning: "Card settings").exists, "Brands have no card")
            shot("31-me")
            text(containing: "View my profile").tap()
            XCTAssertTrue(button("Edit").waitForExistence(timeout: 20))
            shot("32-my-profile")
            back()

            button(beginning: "Your profile").tap()
            XCTAssertTrue(app.textFields["Business name"].waitForExistence(timeout: 20), "Account should load")
            shot("33-account")
            back()

            button(beginning: "Manage locations").tap()
            XCTAssertTrue(text(containing: "Your locations").waitForExistence(timeout: 20))
            let search = app.textFields.firstMatch
            scrollTo(search)
            search.tap()
            search.typeText("Rua Augusta")
            let result = app.collectionViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Augusta'")).firstMatch
            XCTAssertTrue(result.waitForExistence(timeout: 20), "The address search should answer")
            shot("34-locations-search")
            hideKeyboard()
            scrollTo(result)
            result.tap()
            XCTAssertTrue(text(containing: "3 of").waitForExistence(timeout: 20), "The location should be added")
            shot("35-locations")
            back()

            button(beginning: "App settings").tap()
            XCTAssertTrue(title("App settings").waitForExistence(timeout: 10))
            shot("36-app-settings")
            back()

            button(beginning: "Privacy & security").tap()
            XCTAssertTrue(text(containing: "This device").waitForExistence(timeout: 20), "The page should list where they are logged in")
            shot("37-privacy")
            back()
            button("Support").tap()
            XCTAssertTrue(title("Support").waitForExistence(timeout: 10), "A brand's support is called Support")
            back()

            logOut()
        }
    }

    /// The first login of a new brand: three steps, then a look around until our
    /// team has approved it (user decision 2026-12-25).
    func test5FirstSetup() throws {
        startLoggedOut(text(containing: "Arriving today"))

        try step("Set up a brand's account") {
            try logIn(as: "newbrand@sandbox.test", until: title("Your picture"))
            XCTAssertFalse(app.tabBars.firstMatch.exists, "The app waits until the setup is done")
            setupStep("Your picture", shot: "38-setup-picture") { chooseFirstPhoto() }
            setupStep("First location", shot: "38b-setup-location") {
                fill("Search an address", "Rua Augusta")
                let result = app.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Augusta'")).firstMatch
                XCTAssertTrue(result.waitForExistence(timeout: 20), "The address search should answer")
                hideKeyboard()
                scrollTo(result)
                result.tap()
            }
            setupStep("Contact person", shot: "38c-setup-contact", last: true) {
                XCTAssertEqual(field("Contact person").value as? String, "Rui Matos", "The name is there already")
                fill("Contact phone", "2025550123")
                hideKeyboard()
            }
        }

        step("A look around while we decide") {
            XCTAssertTrue(title("We’re looking at your brand").waitForExistence(timeout: 30), "The Desk should say so")
            shot("39-waiting-desk")
            openTab("Invitations")
            tap(button("New invitation"), until: text(containing: "As soon as your brand is approved"), "The builder should say why Publish is off")
            shot("39b-waiting-builder")
            button("Cancel").tap()
            openTab("Me")
            logOut()
        }
    }

    /// One login for two brands, and the people of one (user decision 2026-12-25):
    /// Ines works for Harbour Kitchen and opened Rooftop 22 herself.
    func test6Team() throws {
        startLoggedOut(text(containing: "Arriving today"))

        try step("Change brand and back") {
            try logIn(as: "team@sandbox.test", until: title("Harbour Kitchen"))
            openTab("Me")
            button(beginning: "Your brands").tap()
            let other = button(beginning: "Rooftop 22")
            XCTAssertTrue(other.waitForExistence(timeout: 10), "Both brands should be listed")
            shot("40-brands")
            button("Add another brand").tap()
            XCTAssertTrue(app.textFields["Business name"].waitForExistence(timeout: 10))
            sleep(1)
            shot("40b-add-brand")
            button("Back").tap()
            other.tap()
            XCTAssertTrue(title("Rooftop 22").waitForExistence(timeout: 30), "Its own Desk should open")
            shot("41-other-desk")
            openTab("Me")
            button(beginning: "Your brands").tap()
            button(beginning: "Harbour Kitchen").tap()
            XCTAssertTrue(title("Harbour Kitchen").waitForExistence(timeout: 30), "And back again")
        }

        step("Manage the team") {
            openTab("Me")
            shot("42-me-team")
            button(beginning: "Manage team").tap()
            let waiting = text(containing: "joao@sandbox.test")
            XCTAssertTrue(waiting.waitForExistence(timeout: 20), "Who was invited should be listed")
            XCTAssertTrue(text(containing: "Main account").exists)
            shot("43-team")
            button("Invite").tap()
            // The return key closes the keyboard; pulling it down would take the sheet with it.
            fill("Email", "rita@sandbox.test\n")
            button(beginning: "Avenida da Praia").tap()
            shot("43b-team-invite")
            let send = button("Send invitation")
            scrollTo(send)
            send.tap()
            let invited = text(containing: "rita@sandbox.test")
            XCTAssertTrue(send.waitForNonExistence(timeout: 20), "The invitation should be sent")
            XCTAssertTrue(invited.waitForExistence(timeout: 10), "And be listed")
            tap(waiting, until: button("Withdraw"), "An invitation can be taken back")
            shot("43c-team-invited")
            button("Withdraw").tap()
            XCTAssertTrue(waiting.waitForNonExistence(timeout: 20), "It should be gone")
            button(beginning: "Ines Duarte").tap()
            XCTAssertTrue(button("Leave the team").waitForExistence(timeout: 10), "Your own place says how to leave")
            shot("43d-team-member")
            button("Close").tap()
            back()
        }

        step("The brand's plan") {
            button(beginning: "Your plan").tap()
            XCTAssertTrue(text(containing: "Free until").waitForExistence(timeout: 20), "It says until when it is free")
            XCTAssertTrue(text(containing: "What it includes").exists)
            shot("45-plan")
            let link = text(containing: "join/brand?from=B")
            scrollTo(link)
            XCTAssertTrue(link.exists, "The link that brings in a business")
            button("Copy").tap()
            XCTAssertTrue(button("Copied").waitForExistence(timeout: 5))
            shot("45b-plan-link")
            back()
        }

        step("Leave the team") {
            button(beginning: "Your profile").tap()
            XCTAssertTrue(app.textFields["Your name"].waitForExistence(timeout: 20), "The person has a name of their own")
            shot("44-account-team")
            let leave = button("Leave the team")
            scrollTo(leave)
            leave.tap()
            XCTAssertTrue(text(containing: "You no longer get into Harbour Kitchen").waitForExistence(timeout: 10))
            shot("44b-leave-team")
            button("Leave the team").tap()
            XCTAssertTrue(title("Rooftop 22").waitForExistence(timeout: 30), "The login goes on with the other brand")
            openTab("Me")
            logOut()
        }
    }
}
