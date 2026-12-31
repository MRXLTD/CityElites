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

    func test1HomeAndScanner() throws {
        try step("Log in") {
            try logIn(as: address, until: text(containing: " waiting"))
        }

        // 1. Home: figures, arrivals, a request.
        step("Home") {
            XCTAssertTrue(title("Harbour Kitchen").exists, "Home is titled with the brand")
            XCTAssertTrue(button(beginning: "Notifications").exists, "Home has the bell")
            XCTAssertTrue(button("Your profile").exists, "And the brand's own photo")
            shot("02-home")
            let request = text(containing: "Leo Eats")
            XCTAssertTrue(request.waitForExistence(timeout: 10), "Leo's request should wait on Home")
            shotScrolled("02b-home-scrolled", short: true)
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
        try stillIn(as: address, until: text(containing: " waiting"))

        // 3. Leo's request: conversation, then accept.
        step("Answer a request") {
            openTab("Bookings")
            segment("Requests").tap()
            guard let row = waitForCard("Leo Eats", "Tasting") else { return XCTFail("Leo's request should be listed") }
            shot("07-requests")
            tap(row, until: button("Accept"), "The request should open")
            shot("08-request")
            let start = button("Write to Leo first")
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
            backFromConversation("Accepting should lead to the conversation")
            XCTAssertTrue(button("Cancel this booking").waitForExistence(timeout: 20), "It is a booking now")
            shot("09-confirmed")
            back()
        }

        // 4. Content: send it back, and every list opens.
        step("Delivery and lists") {
            // What is going on is under Now (user decision 2026-12-30); Mia, checked in a moment ago, too.
            segment("Now").tap()
            // Below what happens today and the gifts on their way.
            app.swipeUp(velocity: .slow)
            sleep(1)
            guard let row = waitForCard("Leo Eats", "Wine") else { return XCTFail("Leo's delivered content should be listed") }
            tap(row, until: button("Request changes"), "The delivery should open")
            shot("10-delivery")
            let changes = button("Request changes")
            scrollTo(changes)
            changes.tap()
            fill("What should change?", "Please tag the restaurant in the first line.")
            shot("11-request-changes")
            button("Send back").tap()
            backFromConversation("Asking for changes should lead to the conversation")
            XCTAssertTrue(text(containing: "You asked for changes").waitForExistence(timeout: 20))
            shot("12-changes-sent")
            back()
            swipeThrough(["Now": "Now", "Upcoming": "Upcoming", "Requests": "Requests"], shot: "13a-swiped")
            segment("Requests").tap()
            sleep(1)
            for scope in ["Incoming", "Sent", "All"] {
                thumbTap(chip(scope))
                sleep(1)
                XCTAssertTrue(chip(scope).isSelected, "One tap should choose \(scope)")
                shot("13b-requests-\(scope.lowercased())")
            }
            for scope in ["Now", "Upcoming"] {
                segment(scope).tap()
                sleep(2)
                shot("13-\(scope.lowercased())")
                assertRunning(scope)
            }
            button("Past").tap()
            sleep(2)
            shot("13-past")
            assertRunning("Past")
            back()
        }

    }

    func test3InvitationsAndClub() throws {
        try stillIn(as: address, until: text(containing: "The Club"))

        // 5. Invitations: open one, change it, one thing at a time.
        step("An invitation") {
            openTab("Invitations")
            swipeThrough(["Live": "Live invitations", "Ended": "Ended invitations", "All": "All invitations"], shot: "14a-invitations-swiped")
            thumbTap(segment("Live"))
            let cards = app.scrollViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Tasting menu'"))
            XCTAssertTrue(cards.firstMatch.waitForExistence(timeout: 20))
            shot("14-invitations")
            shotScrolled("14b-invitations-scrolled")
            cards.firstMatch.coordinate(withNormalizedOffset: CGVector(dx: 0.5, dy: 0.2)).tap()
            XCTAssertTrue(button("Edit").waitForExistence(timeout: 20))
            shot("15-invitation")
            button("Edit").tap()
            let name = button(beginning: "Name")
            XCTAssertTrue(name.waitForExistence(timeout: 20), "Edit shows what can be changed, in three groups")
            shot("16-edit")
            let dates = button(beginning: "Dates and places")
            scrollTo(dates)
            dates.tap()
            let add = button("Add a date")
            XCTAssertTrue(add.waitForExistence(timeout: 10))
            shot("16b-dates")
            add.tap()
            XCTAssertTrue(app.navigationBars["Add a date"].waitForExistence(timeout: 10))
            sleep(1)
            shot("16c-add-date")
            app.buttons.matching(NSPredicate(format: "label == 'Add a date'")).allElementsBoundByIndex.last { $0.isHittable }?.tap()
            XCTAssertTrue(app.navigationBars["Add a date"].waitForNonExistence(timeout: 20), "The date should be saved")
            button("Close").tap()
            sleep(1)
            app.swipeDown()
            name.tap()
            // The return key closes the keyboard; pulling it down would take the sheet with it.
            fill("Name", " tonight\n")
            shot("17-edit-name")
            button("Save").tap()
            XCTAssertTrue(button("Saved").waitForExistence(timeout: 20), "It should say that it is saved")
            button("Close").tap()
            back()
            XCTAssertTrue(text(containing: "tonight").waitForExistence(timeout: 20), "The new name should show")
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
            hideKeyboard()
            shot("19b-builder-first")
            step(to: "Next: what they receive")
            // Chosen from the start: a tap would take it away.
            if !button("Experience").isSelected { button("Experience").tap() }
            fill("Experience", "Dinner for two at the counter, drinks included, on the date you book.")
            hideKeyboard()
            let videos = button(beginning: "Videos")
            scrollTo(videos)
            videos.tap()
            fill("What to show", "Show the counter, the fire and at least two plates of the menu.")
            hideKeyboard()
            let days = button("14 days")
            scrollTo(days)
            days.tap()
            XCTAssertTrue(days.isSelected, "A tap should choose the deadline")
            shot("20-builder-second")
            step(to: "Next: who, when and where")
            tap(button("Add a date"), until: app.navigationBars["Add a date"], "A date is written on its own")
            sleep(1)
            app.buttons.matching(NSPredicate(format: "label == 'Add a date'")).allElementsBoundByIndex.last { $0.isHittable }?.tap()
            XCTAssertTrue(app.navigationBars["Add a date"].waitForNonExistence(timeout: 10), "The date should be there")
            let niche = button(beginning: "Food")
            scrollTo(niche)
            niche.tap()
            shot("20b-builder-third")
            step(to: "Next: look at it")
            sleep(2)
            shot("20c-builder-look")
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
            openTab("Home")
            // A tile of its own (user decision 2026-12-30).
            let club = button(beginning: "The Club")
            scrollTo(club)
            shot("22-home-club")
            club.tap()
            XCTAssertTrue(text(containing: "1 City Elite").waitForExistence(timeout: 20), "City Elites should have a row of their own")
            XCTAssertTrue(app.scrollViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Mia Travels'")).firstMatch.exists, "The Club should load")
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
            XCTAssertTrue(save.exists, "A creator's profile should have the heart")
            let saved = button(beginning: "Remove ")
            tap(save, until: saved, "The heart should fill")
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
            // Inviting begins the conversation and leads there (user decision 2026-12-31).
            XCTAssertTrue(button("Begin the conversation").waitForExistence(timeout: 20), "Inviting should open the conversation")
            shot("27-invited")
            back()
            XCTAssertTrue(button("Invitation sent").waitForExistence(timeout: 20))
            back()
            back()
        }

        // 8. Everything creators delivered, and what came of an invitation (user decision 2026-12-31).
        step("Content and results") {
            openTab("Home")
            let content = button(beginning: "Your content")
            scrollTo(content)
            shot("27b-home-numbers")
            content.tap()
            let picture = button(beginning: "Picture 1 by ")
            XCTAssertTrue(picture.waitForExistence(timeout: 20), "What Mia delivered should be there")
            sleep(2)
            shot("27c-content")
            picture.tap()
            XCTAssertTrue(app.images["delivered-picture"].waitForExistence(timeout: 20), "A tap should open the picture whole")
            button("Close").tap()
            button("Download all").tap()
            let share = app.otherElements["ActivityListView"]
            XCTAssertTrue(share.waitForExistence(timeout: 30), "One file with all of it, to save or send")
            shot("27d-content-file")
            closeShareSheet()
            back()
            openTab("Invitations")
            thumbTap(segment("Live"))
            let pairing = app.scrollViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Wine pairing'")).firstMatch
            XCTAssertTrue(pairing.waitForExistence(timeout: 20))
            scrollTo(pairing)
            pairing.tap()
            let results = text(containing: "Audience reached")
            XCTAssertTrue(results.waitForExistence(timeout: 20), "The page should say what came of it")
            scrollTo(results)
            shot("27e-results")
            back()
        }
    }

    /// The builder's own button to the next of its four steps.
    private func step(to label: String) {
        let next = button(label)
        scrollTo(next)
        XCTAssertTrue(next.isEnabled, "Nothing should be missing before \(label)")
        next.tap()
        XCTAssertTrue(next.waitForNonExistence(timeout: 10), "\(label) should lead on")
        sleep(1)
    }

    func test4InboxAndMe() throws {
        try stillIn(as: address, until: text(containing: "The Club"))

        // 8. The Inbox: a message; then what happened, behind the bell.
        step("Inbox") {
            openTab("Inbox")
            // Every request and booking has its conversation (user decision 2026-12-31). The one
            // on top is the invitation just sent, where nobody can write yet: Mia's visit is further down.
            let row = app.scrollViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Mia Travels' AND label CONTAINS[c] 'Checked in'")).firstMatch
            XCTAssertTrue(row.waitForExistence(timeout: 20), "The Inbox should list the conversation with Mia")
            shot("28-inbox")
            shotScrolled("28b-inbox-scrolled")
            app.swipeDown()
            scrollTo(row)
            row.tap()
            let composer = app.textFields["Write a message"]
            XCTAssertTrue(composer.waitForExistence(timeout: 20))
            composer.tap()
            composer.typeText("Hello from the brand journey")
            tap(button("Send"), until: text(containing: "Hello from the brand journey"), "The message should appear")
            shot("29-thread")
            back()
            // The list shows it. The test server answers one request at a time and
            // may still hold the thread's long poll (20 s) before this list.
            let sent = app.scrollViews.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Hello from the brand journey'")).firstMatch
            XCTAssertTrue(sent.waitForExistence(timeout: 45), "The Inbox should show the message just sent")
            openTab("Home")
            button(beginning: "Notifications").tap()
            XCTAssertTrue(title("Notifications").waitForExistence(timeout: 20), "The bell should open the notifications")
            sleep(2)
            assertRunning("Notifications")
            shot("30-notifications")
            back()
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
            app.swipeUp()
            sleep(1)
            shot("32b-my-profile-below")
            app.swipeDown(velocity: .fast)
            segment("About").tap()
            XCTAssertTrue(text(containing: "Opening hours").waitForExistence(timeout: 10), "About says when it is open")
            sleep(1)
            shot("32c-my-profile-about")
            back()

            button(beginning: "Your profile").tap()
            XCTAssertTrue(app.textFields["Business name"].waitForExistence(timeout: 20), "Account should load")
            shot("33-account")
            back()

            button(beginning: "Manage locations").tap()
            XCTAssertTrue(text(containing: "Your locations").waitForExistence(timeout: 20))
            let search = field("Search an address")
            scrollTo(search)
            search.tap()
            search.typeText("Rua Augusta")
            let result = app.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Augusta'")).firstMatch
            XCTAssertTrue(result.waitForExistence(timeout: 20), "The address search should answer")
            shot("34-locations-search")
            hideKeyboard()
            scrollTo(result)
            result.tap()
            let added = app.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Augusta' AND label CONTAINS[c] 'opening hours'")).firstMatch
            XCTAssertTrue(added.waitForExistence(timeout: 20), "The location should be added")
            shot("35-locations")
            // Each opens on its own: its address, its hours, moving it away (user decision 2026-12-30).
            scrollTo(added)
            tap(added, until: button("Change the address"), "A location should open")
            shot("35b-location")
            button("Close").tap()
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
            try logIn(as: "newbrand@sandbox.test", hasPassword: false, until: title("Create a password"))
            XCTAssertFalse(app.tabBars.firstMatch.exists, "The app waits until the setup is done")
            setupStep("Create a password", shot: "38a-setup-password") { newPassword() }
            dismissSavePassword()
            setupStep("Your brand", shot: "38-setup-picture") {
                chooseFirstPhoto()
                XCTAssertTrue(text(containing: "You can’t change it later").exists, "The username is chosen here")
            }
            setupStep("First location", shot: "38b-setup-location") {
                fill("Search an address", "Rua Augusta")
                let result = app.buttons.matching(NSPredicate(format: "label CONTAINS[c] 'Augusta'")).firstMatch
                XCTAssertTrue(result.waitForExistence(timeout: 20), "The address search should answer")
                hideKeyboard()
                scrollTo(result)
                result.tap()
            }
            setupStep("How we reach you", shot: "38c-setup-contact", last: true) {
                XCTAssertFalse(app.textFields["Your name"].exists, "What they said when they joined is not asked again")
                fill("Phone number", "2025550123")
                hideKeyboard()
            }
        }

        step("A look around while we decide") {
            XCTAssertTrue(title("We’re looking at your brand").waitForExistence(timeout: 30), "Home should say so")
            shot("39-waiting-home")
            openTab("Invitations")
            tap(button("New invitation"), until: text(containing: "As soon as your brand is approved"), "The builder should say why Publish is off")
            shot("39b-waiting-builder")
            button("Cancel").tap()
            openTab("Me")
            logOut()
        }
    }

    /// The people of a brand (user decision 2026-12-25): Ines works for Harbour Kitchen.
    func test6Team() throws {
        startLoggedOut(text(containing: "Arriving today"))

        try logIn(as: "team@sandbox.test", until: title("Harbour Kitchen"))

        step("Manage the team") {
            openTab("Me")
            XCTAssertTrue(button(beginning: "Manage team").waitForExistence(timeout: 20))
            XCTAssertFalse(app.buttons["Your brands"].exists, "One login, one brand")
            shot("42-me-team")
            button(beginning: "Manage team").tap()
            let waiting = text(containing: "joao@sandbox.test")
            XCTAssertTrue(waiting.waitForExistence(timeout: 20), "Who was invited should be listed")
            XCTAssertTrue(text(containing: "Owner").exists)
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
            // The website's page in a drawer, already logged in (user decision 2026-12-31).
            button(beginning: "Your plan").tap()
            let address = app.descendants(matching: .any)["web-address"].firstMatch
            XCTAssertTrue(address.waitForExistence(timeout: 20), "The drawer opens")
            shot("45-plan-opening")
            let page = app.webViews.firstMatch
            func inPage(_ words: String) -> XCUIElement {
                page.descendants(matching: .any).matching(NSPredicate(format: "label CONTAINS[c] %@", words)).firstMatch
            }
            XCTAssertTrue(inPage("Free until").waitForExistence(timeout: 60), "It is logged in and says until when it is free")
            sleep(2)
            shot("45b-plan")
            // Paying at the test server's made-up Stripe leads straight back.
            let choose = page.buttons.matching(NSPredicate(format: "label CONTAINS[c] %@", "Choose Plus")).firstMatch
            XCTAssertTrue(choose.waitForExistence(timeout: 10), "A plan can be chosen")
            scrollTo(choose)
            shot("45c-plans")
            choose.tap()
            XCTAssertTrue(text(containing: "Your plan is confirmed").waitForExistence(timeout: 30), "It says that it is paid")
            shot("45d-paid")
            XCTAssertTrue(address.waitForNonExistence(timeout: 15), "And closes by itself")
            shot("45e-after-paying")
        }

        step("Leave the team") {
            button(beginning: "Your profile").tap()
            XCTAssertTrue(button("Change photo").waitForExistence(timeout: 20), "Account should load")
            let own = app.textFields["Your name"]
            scrollTo(own)
            XCTAssertTrue(own.exists, "The person has a name of their own")
            shot("44-account-team")
            let leave = button("Leave the team")
            scrollTo(leave)
            leave.tap()
            XCTAssertTrue(text(containing: "You no longer get into Harbour Kitchen").waitForExistence(timeout: 10))
            shot("44b-leave-team")
            button("Leave the team").tap()
            XCTAssertTrue(app.buttons["Leave the team"].firstMatch.waitForNonExistence(timeout: 30), "It was her only team: the login is gone")
        }
    }
}
