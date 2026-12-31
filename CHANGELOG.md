# What changed

One version for the iPhone app, the website and the server, kept in `VERSION`.
Every iPhone build carries its own number:

- the **middle** number goes up when something is new,
- the **last** number goes up when a build only fixes things,
- **1.0.0** is the launch in the App Store.

The newest is on top and is the one in `VERSION` (a test checks it). In the app:
Me → This build. In the admin: the foot of every page. The website can change
between two builds: those lines stand first and move under the next build's number.

Below a version's number stand its date and a headline; every line stands under what
it is: Added, Changed, Fixed or Removed (a test checks it). Admin → System →
Changelog shows this file.

### Changed

- Website: a new photo on the home page, with both people in full view beside the words on a computer and above them on phones and tablets.
- Website: the crown on the login leads to the home page.
- Admin, Requests: a warning at the top names every account that already has one of the applicant's social media profiles, also one that still waits for approval.

## 0.24.0

31.12.2026 · Links open inside the app, emails log you in, and a public profile is a choice

### Added

- The buttons in our emails log you in and open the very page, on the website and in the iPhone app. Each works once, for seven days, until the password or the email address changes. Not the ones about plans and payments, which are often passed on; Activate your card works as before.
- Dates and times on the website can be typed, and their calendar or clock opens all the same, also in the admin. A date of birth begins with the year.
- Social media profiles: one that another member already has is marked while it is typed, in the first setup and in Your profile, and can't be saved. A request to join shows it in the admin.
- Email addresses and phone numbers: one that another member already has is marked while it is typed, in the first setup and in Your profile, and can't be saved. A creator and a brand may have the same phone number.
- Admin, System: Changelog shows what was added, changed, fixed and removed with every version, with a search and how many of each kind there are.
- Admin, Requests: a brand's request shows its social media profiles with their followers, and deleting it deletes the account that waited, as for creators.
- Public profile, a switch in Your profile: switched off, visitors who aren't logged in find a blurred page that asks them to log in. Members and brands always see every profile. An admin can set it, too.
- iPhone app: every web link opens in a drawer over the app, with a round button to close it, the address, one to load it again and, behind three dots, "Open in external browser". After a payment on Stripe’s page it says that the plan is confirmed and closes by itself.
- Stripe's pages show an icon beside each plan: our crown on black, for the largest plan on lime.

### Changed

- Plans: what a plan leaves out stands at its foot, and name, price and every feature are on the same line in all of them. What a year saves is a label beside the name, the old price stands beside the new one, and the small line below says the price without VAT and what it comes to a month.
- A brand's Home: the card that said "Nothing is waiting for you" now shows everybody a booking is open with: requests, content to approve, visits, new dates and gifts to answer, then the invitations you sent that wait for a reply.
- Plan prices include VAT: what is shown is what a brand pays, on our pages, in emails and on Stripe's page. Below each price stands the one without VAT, in small print ("VAT not applicable" for a free plan); how much VAT is in it (21% in euros, 20% in pounds) is set in Admin, Plans.
- Brands join exactly as creators do: a short form (name, business, email, city and one social media profile), a code by email, Under review until we have answered, a welcome, and only then the password, photos, first location and phone number. A brand we couldn't take looks over the same form when it asks again. Earlier versions of the iPhone app show the same pages with the shorter form.
- A profile that is blocked, paused, suspended, cancelled or waiting for approval says "This profile is currently not available", never why. Only an address that belongs to nobody is a "Page not found".
- The username of a cancelled card stays reserved for good.
- Website: logging in from a profile or another page with the menu beside it opens a window over the page, and one stays there.
- Logging out, pausing or cancelling on the website leads to its home page, no longer to the login.
- Website, plans: Monthly or Yearly and the currency stand in the middle on one line, on phones with € and £, only the largest plan has the coloured background, and the plan a brand is on has an outline and the tag "Current plan".
- iPhone app: Your plan opens the website's plan page in that drawer, already logged in, where everything about plans and payments is done. The app's own plan page is gone.
- A new film, one for the website and the iPhone app. On the website the login stands on it now, too, at the left on wide screens, as the welcome does; on a computer the forgotten password as well.
- iPhone app: checkboxes are neutral glass, no longer green.
- Admin: payments and subscriptions made with Stripe's test key have the tag "Test" and no longer count towards the income.

### Fixed

- Counting the followers of a new social media profile no longer reports an error when it was saved twice in a row.
- The text on error pages, such as Page not found, stands in our own typeface.

## 0.23.0

31.12.2026 · Results, Your content and any brand's plan from the admin

### Added

- Plans, five more parts that each plan can include or leave out (Admin → Plans). From the first paid plan on: the numbers under How it's going, advertisements with approval of the content, and the results of every invitation. In the largest: invitations for certain statuses only, and all content in one place. What is published already stays as it is.
- Results on an invitation's own page: who has seen it, requests, visits and the audience reached.
- Your content: everything creators delivered, booking by booking, for one invitation or all, with pictures and links, and one file to download. Opened from Home or from an invitation.
- Admin, Texts: a sidebar shows where a text appears, in the iPhone app and on the website, with a box around it, and which emails it stands in.
- Texts change with their number in every language ("1 pieejams", "3 pieejami"): Admin, Texts has a field for each form the language knows. Emails and the website know them at once, the iPhone app from this version on.
- Admin, Texts: a button beside every translation fills it in from Google Translate (with a key from Google Cloud in Settings, Services; without one it opens Google Translate). It stays editable, and nothing is saved before "Save and publish".
- Admin: any brand's plan can be changed, up or down, on the brand's own page and under Subscriptions. It lasts until the end of the current period; to go on after that, the brand chooses a plan itself.

### Changed

- Me: App settings stands above Card settings.
- Admin, Texts: the pictures beside the texts show only words that can really be seen; all of them are new.
- Another language changes the words in place: the page isn't loaded again.

### Fixed

- Admin, Texts: nothing that was written is hidden any more. Texts of the footer and of the Download page could not be changed a second time; what is saved stays in view under "Not written yet"; the search also finds what was written for one place; the button on Home is listed with Home.

## 0.22.0

31.12.2026 · Every text and language from the admin, and a login of its own for it

### Added

- Admin → Texts: every text of the website, the iPhone app and the emails can be edited. Nothing changes for members before you press Publish, and nobody has to update the app.
- Admin → Texts → Languages: add languages, translate them, switch them on and off, remove them. With more than one, App settings offers the choice, which also survives logging out, and the website has a round button after Log in. A language that is switched off falls back to English.
- The first setup has a round button at the top left that leads back a step, as far as the password.
- A twelfth accent colour: Champagne, with its app icon.
- A completed or cancelled booking and a no-show have a button Request again, where the brand allows repeats and the invitation still has another date.
- Admin → Texts: every page of a language shows how much of it is written, in percent, green at 100%.

### Changed

- The admin has a login of its own at /admin. You can be logged in there and use the website as a visitor or a member at the same time.
- Login: whoever has no password gets the code at once and is never offered a password. Everybody with an account can log in, also under review, declined or deactivated, and lands on the one page that says so.
- Under review stands on the film, on the website and in the iPhone app. The website's film pages are dimmed like the app's login.
- Every invitation has a tag: a full one says Waitlist (and no longer "Full" at the foot), an open one without another tag says Available in the member's own colour, and one a creator has asked for or been to says how that stands.
- Cancelled bookings have their photo in greyscale in the lists.
- Discover leaves out what a creator has asked for, booked or been to. It comes back when it came to nothing, or, after a completed collaboration, when the brand lets creators come again and there is another date.
- Every request, invitation and booking has its conversation in the Inbox from the start, and asking, inviting, answering, withdrawing and cancelling lead straight into it. The row says what happened last. A brand can begin writing from there. What is over leaves the Inbox a week later.
- Cards of invitations show their first photo alone, without the small round ones; all of them are there once the invitation is open.
- The button in the login email asks on an iPhone whether to go on in the app or on the website, also when the website asked for it.
- iPhone: cards that say which plan opens something take their words and picture from the server, so changes to plans never need a new version of the app. The Club shows the same card.
- Under review, declined and deactivated: the app and the website open by themselves within 10 seconds of our decision, not a minute.
- When nobody scanned the card, the brand can say whether the creator came as soon as the day is over. Until then creators read "Waiting for the brand" and what happens next, no longer a question they could not answer.
- "You have been here before" stands above When, Where, You receive and You create.
- An invitation's button says Book now or Request, without the date.
- Discover: opening and closing the large map takes a swipe of its own, and a longer one. Throwing the list back to its top no longer opens it.
- Discover: the row of niches fades out where there are more, instead of being cut off.
- An answer from Member Support shows as a number on Me, not only a dot.
- Nothing is asked twice: birthday, social media profiles, name and city from the request, and a brand's contact name, are not asked again in the first setup.
- Activate your card: the last digit checks the number by itself. A wrong one says what is wrong on the website too. The welcome that follows has no keyboard over it.
- iPhone app: checkboxes are green like the switches.
- Request brand access asks for your name first, then the business name. The creators' form is called "Request membership".

### Fixed

- iPhone app: a creator we couldn't take sees that page, no longer "Under review".
- iPhone app: a saved password works after "Use a different email". Coming back to the login leaves no keyboard over the form.
- iPhone app: the login's film never stops music or anything else that plays.
- "Completed" on a creator's Home counts completed collaborations only, no longer the cancelled ones, and opens exactly those. A profile without any says "Not yet", not 0.
- Admin: buttons that approve, delete or warn have their colour back.
- iPhone: the crown is there from the first moment the app opens, also when iOS takes longer; no black screen before it.
- iPhone: after Log out the login screen fades in as one; its links no longer turn in from elsewhere.
- iPhone: a profile with several accounts no longer freezes and closes the app. It happened when an account's name was almost exactly as wide as its space.
- iPhone: the pictures of a delivery are there again; only an empty place showed.

## 0.21.1

31.12.2026 · "View booking" no longer cut off

### Fixed

- iPhone app: "View booking" is no longer cut off on an invitation you asked for already.

## 0.21.0

31.12.2026 · A new admin, paying by the year or in pounds, and joining in the app

Everything planned for 0.20 and 0.21 in one, on the website and in the iPhone app.

### Added

- iPhone app: the login stands on a film that starts with the app. Links in our emails open the very page they are about. A brand sees its plan and opens it on the website, already signed in. Editing a message saves again, and a header is no longer blurred for a moment when the app comes back.
- Admin → Subscriptions: every brand's plan, what it pays and when. Change its plan, give or take a discount, end the subscription or let it go on. Admin → Payments: every invoice, money back in full or in part, another try at a payment that failed.
- From the iPhone app a brand can open its plan on the website, already signed in, and go back to the app from there.
- Plans can be paid by the year, for less: a switch between Monthly and Yearly beside Euro and British Pound. The admin sets for each plan what a year saves: a percentage, an amount in both currencies, or free months. The saving stands beside the price, with what it comes to a month. From months to a year at once, the other way when the paid year is over.
- A brand can change the address of a location, or remove one that is in use by moving its invitations and bookings to another. Creators who are booked are asked first.
- Brands without a place of their own can be Remote: they choose the cities they work in and how far around them. Their invitations say Remote and have a filter of their own in Discover, and the creator starts the collaboration with a button in place of the check-in.
- What a brand's plan leaves out stays where it is, dimmed, and says which plan opens it.
- Fields with a least or a most number of characters count along below them.
- Whoever is approved is welcomed with a film.
- In a brand's team everybody is a Manager or Staff. Staff do everything with invitations and bookings; the plan, the team and the brand's settings are for managers. The owner can hand the brand on.
- Discounts on plans, made in the admin: a percentage or an amount, for some payments or for good, for new brands, for a first paid plan or for brands that pay already. Stripe takes them off by itself. The price lists show the new price large and the old one struck through; while one runs for new brands, the plans also stand on Home. Free months come first and don't use a discount up.
- Brands can pay in Euro or British Pound, with a switch on the price lists. The first paid plan decides it, and it stays that way. The admin sets both prices of every plan, and both amounts of a discount.
- The free plan can have another name and a price. Brands on it then keep it for another month and are told; what they have stays.
- Admin → Plans: pasting the live Stripe key moves plans, prices and discounts over and clears what was tried out in the test account.
- A page that was open while a new version was published updates itself: the next page its member goes to is loaded anew, never one in the middle of something. Until now a login could flash "Something broke" with a button for a moment in such a page.
- Once we approve somebody, the app welcomes them warmly, once, with a button that leads into what is left of their profile. The page that waits for our answer opens by itself within a minute.

### Changed

- The iPhone app has all of it with this build: the new invitation and booking pages, the editor in four steps, gifts, Now, Upcoming and Requests, joining, Manager and Staff, Remote, locations with hours of their own, and what stands below.
- The admin is new from the ground up, on the Adminator template: black, with a menu in five groups (Overview, Club, Care, Money, System), pages in tabs in place of long ones, and a search over members, invitations, bookings, pages and settings (Ctrl K). Each admin can choose dark, light or automatic.
- Admin → Settings: grouped, each with a name of its own; those that controlled nothing are gone. "Close the club" shows "We’ll be right back" to members and visitors, on the website and in the app, while admins still get in.
- An opened invitation or booking says more on its photo: whose it is and what kind, the place, what one receives, with the status at the top left. On phones the date is in its own tile right below. Several photos have their strip of small ones at the right, halfway up, on every one of these pages.
- Cards of bookings look like all others: the status at the top left, no photo of the other side.
- The conversation sound also plays while a conversation is open and the other side writes.
- Every card of an invitation looks the same, however many photos it has: the first one fills it, the others are small round previews at the bottom right.
- A booking's page: "What you asked for" and "About" are plain text, nothing to unfold. Proposing another date, withdrawing and cancelling are buttons, on a desktop in the right column. Whatever the conversation shows, such as a delivery, a new date or a completed collaboration, leads there.
- Error pages have our own look. The pages that stand alone (under review, deactivated, welcome back, "We’ll be right back") are plain black or white, their words in the middle.
- Large titles are bold and the wordmark is bolder. The glow at the foot of a page is much fainter.
- Bookings have three tabs, Now, Upcoming and Requests, with past ones behind a round button. Now holds what is happening today and what is being delivered. Requests can be read by All, Incoming or Sent.
- Joining: one page to request access; creators and brands give their country and city (Latvia, Estonia, Lithuania and Finland at first) and confirm their email with a code. While we look at a request, its page says so; one we declined can be asked again after a while, with a reminder by email.
- A brand's profile shows its open invitations, its past collaborations and its collaborators, and counts its followers. The username stands under every network.
- Ratings read "4.9/5" with a verified badge, "5/5" when it is five.
- Everybody's card has one size; City Elites stand a little larger. Niches stand in one line that a button unfolds. What stands below a slider of tabs slides along with it.
- A change of the accent colour fades. Two sounds in place of three: one for conversations, one for everything else.
- App settings: Email and Push stand above the list, on the line of its title.
- The website says "Plans for brands", "Request brand access" and "Submit request", as we look at every brand first.
- Upcoming bookings stand under their days (Today, Tomorrow, then the date) as soon as there is more than one, and past ones under how they ended: Completed, No-show, Cancelled and so on. A brand's past still begins with what it has to approve. More than fifty load with Show more.
- After a login a brand's Home shows its own layout in grey from the first moment, no longer one grey block, and the login button stays on "Logging in" until Home is there.

### Fixed

- Admin: Count now answers at once and says a moment later what came of it, instead of timing out.
- In light mode the crown in the menu is black on tablets and computers. An account that is not counted yet shows its icon alone.
- Without internet, what was loaded before the connection dropped can still be opened.

## 0.19.1

30.12.2026 · Calmer colours and cards of one size

### Added

- The mouse wheel zooms the maps.

### Changed

- Discover's order menu says Near you, Soonest, Newest and Oldest. Soonest is new: the invitation with the nearest open date comes first.
- An invitation that isn't for everyone no longer says what a member lacks. It says "The brand is choosing guests personally for this one. You're welcome to send a request." or "This one is by personal invitation from the brand. There's more waiting for you in Discover.", and what the brand asks for is left out of its details then.
- Website: the photo in an invitation's drawer is a card with rounded corners and room around it, no longer from edge to edge, with the brand, the title, the dates and the reward on it.
- A saved heart is red in every theme.
- Dates and times: a tap or click anywhere in the field opens the calendar or the time selector, so nobody has to type one. On computers only the small icon did, in the iPhone app only the date itself.
- Good news and plain notices, such as "{brand} invited you.", are always in our own lime, whatever accent you chose. In pink or red they looked like errors.
- The large cards in Discover and Bookings are a fifth lower, so more of them stand on a screen. On a desktop bookings stand four in a row.
- Discover: the list button stands before the grid button, as the list is what everybody starts with.
- Discover's tags: New is in our own lime whatever accent you chose, Instant is green, and "Not eligible" is now "By invitation", in a quiet white instead of red. Tags on photos are dark glass in light mode too.
- Desktop pages use their width: bookings, both sides of an invitation, a new invitation, Your profile, App settings, Privacy & security, Card settings, Locations, Team, Scan, Support and Notifications stand in two columns instead of long rows with a gap in the middle. An invitation opens in a wider window, with the dates beside its photo.
- Every card of an invitation or a booking is wider than high, in two sizes, large and small; the tall ones are gone. The large ones are lower, so more fit on a screen. On a desktop, profiles show four in a row.
- Every tag on a photo is glass, such as "1 request", "Early access" and "Main".
- A brand's invitation says "Open" instead of "Live" on its own page.
- iPhone: what is chosen is the accent colour on glass, never a solid block of it: the sliders of tabs and every pill, in Discover and everywhere else. Buttons and ticks stay solid, and so does the website.
- Light mode: lime is the true lime, not olive. Words and icons are black there, as lime ones cannot be read on white; edges, dots, the crown and what is chosen are lime.
- A page that is still loading shows its own layout in grey, with a light passing over it, and is filled in where it stands. No page shows a spinner any more.
- People's cards (The Club, collaborators on profiles, saved brands) are square, with the status at the top left like every other tag.
- The Club's card on Home has its words at the top; on a desktop the title stands at the top and the caption at the foot, on one line.
- Desktop: a booking begins, beside its photo, with who it is with; the date and the rest follow. Its buttons (Open card, Conversation, Add to calendar) stand under the photo, above the brief.
- Chats: the status lines are as wide as the invitation's card above them.
- On a booking's page the name above the title opens that brand's or creator's profile, as on an invitation's page.
- A brand's Home on a desktop: the arrivals are smaller, so the next one can be seen, and they fade into the page instead of being cut off.
- "No conversations here" and other notices of an empty list stand on the plain background, without a card around them.
- City Elite is always in our own lime, the crown and the words, whatever accent a member chose. In light mode the words are black.
- Dark mode: every accent has one shade. Blue, purple, pink, red, orange and indigo no longer turn pale in words, icons, the menu and the crown.
- The button "Show card" is now "Open card".
- Beside the menu, a page's buttons, the Back link and a profile's photo begin on the logo's line instead of at the very top.

### Fixed

- The Confirmed tag is green and the Completed tag white. It was the other way round. On the website the large status at the top of a booking or an invitation has no colour any more; only the small tags do.

## 0.19.0

30.12.2026 · Notifications with a page of their own and large photo cards

### Added

- Notifications have a page of their own, behind a bell on Home for creators and brands. What waits for your answer stands on top until it is done; what happened comes below. The Inbox is only for conversations.
- Support is back in the settings, with every conversation in one list. A new request begins with what it is about. A new answer shows as a red dot on Me and a red number on Support.
- Creators choose the languages they create in from a list. They stand under Good to know on the profile.
- Brands can choose their niches.
- Photos on your profile change places when you hold and drag them; the first is the main one.
- Discover: two round buttons beside the title show the invitations as a list of large cards, as before, or as a grid of two tall cards in a row. The cards glide and change their size on the way, and your choice is remembered on every device.
- A brand's "3 locations" opens the list of them.
- Admin: a member's card number can be changed. No card number begins with 0 or 2.

### Changed

- The Inbox is made of cards: the invitation's photo with the other side's photo on it, and pills for All, Unread, Upcoming, Requests and Past.
- Invitations and bookings are large photos with their words on them, one in a row. Home, past collaborations and a brand's own invitations show them two in a row, as tall cards.
- Every date is written dd.mm.yyyy: on the website, in the app, in emails and in the admin. The member card says since which month: Aug 2026.
- Brands: the Desk is called Home, with your own photo at the top right. The next arrivals can be swiped through, and The Club is a card with a few faces from it.
- The number tiles on Home have a large, dim icon. My Card on Home shows its own shimmer, and the next booking has no Show card button of its own any more. The invitations below are headed "Fresh, for you".
- Your profile has a Save button again: it appears below what you changed and turns grey once it is saved.
- Social accounts are called social media profiles, with one field for every platform and no plus or minus.
- Discover shows more of the invitations: the order and what to show share one row, the niches have the second. "For you" lists your own niches, "All" lists every niche.
- The heart on an invitation saves its brand.
- Your location button on Discover's map works with one tap and always moves to where you are.
- App settings stand in blocks, and the kinds of notifications are ticked instead of switched. Single switches have the usual green.
- Colours of a booking: requested orange, confirmed white, delivered in the accent, completed green, declined and no-show red, expired and cancelled faded.
- A photo or file you choose in a conversation waits beside your words until you press Send.
- Profiles: a brand's second tab is called Collaborate. The first six collaborations show, the rest open with Show more, and collaborators swipe in one row. Share profile is the first line behind the three dots.
- "Make main photo" and "Remove photo" also stand there for the main photo.
- The tabs above lists get a little smaller as a page scrolls, and there is more room below them.
- Early access says "As an Insider Member, you have special early access to this invitation". "You're eligible" is gone, as it goes without saying.
- Phone website, for brands: the menu says Invitations, with an envelope, and The Club opens from its card on Home, as in the app.
- Profiles on tablets and desktops: status, collaborations, replies and audience are spread over the full width.
- Creators have one city.
- Website on tablets and desktops: pages in the menu have no Back, and only their tabs stay when you scroll. Pages opened from another one always have Back in the same place. Titles no longer slide sideways.
- Log out, Leave and other small links stand in the middle, each with a small arrow.
- "Your name" instead of "Contact person"; the scanner has no caption any more; "Travelling to" is gone from Good to know.

### Fixed

- iPhone: the title of Manage locations no longer changes its typeface as the page opens.
- Website: Back leads to the page above when a page was opened from a link.

## 0.18.1

26.12.2026 · One way to write dates

### Changed

- Every date is written dd/mm/yyyy: on the website, in the app, in emails and in the admin, and where a date is typed.
- "Collaborate with me" and "Collaborate with us" on a public profile ask whether to log in or to sign up. Both lead back to that profile: at once, or for a new creator once their card is active.
- The Inbox shows the time for what came today and the date for everything older, on the website and in the app.
- iPhone: the conversations and updates in the Inbox stand on a rounded surface, as on the website, no longer straight on the background.

### Fixed

- In light mode the top of a profile's photo fades into white again, so the clock, the signal and the battery can be read.

## 0.18.0

26.12.2026 · Up to five photos, About and saved brands

### Added

- Profiles have up to five photos. They change by themselves every five seconds until you swipe; small photos on the big one say which one is open. Tapping a photo opens all of them large, to swipe through.
- Profiles have two tabs over the full width, About and Collaborations, to tap or to swipe; without anything in About a profile opens on Collaborations. Collaborations also shows Collaborators, as large cards: the creators a brand has worked with, the brands a creator has worked with.
- About is yours to fill in: one line under your name, three answers to questions you choose out of ten, good-to-know facts (languages, formats, opening hours, links and more) and a text of your own.
- Your profile: choose the main photo, reframe any photo again after it was uploaded, remove one. Your photo, dim and blurred, stands behind the card.
- Brands can add their social media accounts to their profile.
- Creators can save brands: a heart on a brand's profile, and Saved in Discover with those brands and their open invitations. Nobody else sees the list.
- Setting up a new account begins with creating a password, and creators and brands can add up to five photos there; one is needed.
- Creators and brands choose their username while setting up their account: the one we made is filled in, and it says at once whether another is free. After that it stays, so shared links keep working.
- Everything you write with us is in the Inbox, with Member Support as the other side. The support page is for new requests.
- Bookings shows in red how many wait for you: requests or invitations to answer, content to deliver or approve, questions. The Inbox shows its number the same way on the website.
- The city suggests places in the form to request membership.

### Changed

- Profile photos are rounded squares wherever they are chosen and framed, and at the top of a profile on tablets and desktops.
- Discover is the middle tab for creators on phones: Home, Bookings, Discover, Inbox, Me.
- Brands: the menu's Requests is now called Bookings, like the creators'.
- The Desk's "Nothing is waiting for you" is smaller.
- iPhone: the crown stands next to The Club on the Desk.
- The stars for rating a collaboration stand in the middle.
- A brand's rating that is a whole number has no decimal: 5/5, not 5.0/5.
- Home: Upcoming and Completed stand above the invitations.
- Website on phones: Me opens the same page as in the app, with your profile first; your own profile has no Settings cog any more.
- The big photo on a profile fades out completely as you scroll, instead of staying blurred behind the page.
- Its top fades into black in light mode too, with a white clock over it.
- iPhone: Home and the Desk show a grey tile while the first one loads, instead of an empty space.
- The name at the top of the member card is extra bold.
- iPhone: the card on Home changes as soon as you choose another design, without opening the app again.
- Tags are coloured again, on glass: orange waits for an answer, the accent is on, green is done, red is off.
- "By request" where you can still ask although you don't match everything, with an orange message; "Not eligible" and red only where you can't.
- Invited by a brand: the invitation says so, and what it asks for no longer stands in the way.
- The tabs above lists are always small now; only titles shrink as a page scrolls.
- A profile's accounts share the full width from three on; one or two stand together at the left.
- The lime answer card on About has the same folded artwork as the other lime cards.
- Card numbers get their space after the fourth digit, while you type.

### Fixed

- "Activate your card" in the email opens the iPhone app right at the first step, no longer at the login.
- The code for cancelling a card or setting a new password comes in an email that says so, not "Your login code".

### Removed

- Website: the timeline is gone from a brand's requests, as it was from bookings.

## 0.17.3

26.12.2026 · Softer profile photos and tidier uploads

### Changed

- Profiles, on phones and in the iPhone app: the photo blurs later and more softly as the page moves over it.
- A profile photo or an invitation's photo is deleted from the server when it's replaced or removed, or when its account or invitation is deleted. A daily check takes away what nothing uses any more.

### Removed

- Follower numbers typed before we counted them ourselves are gone, and an account name that cannot be real counts as 0.

## 0.17.2

26.12.2026 · Share a profile

### Added

- Profiles have a Share button: before Edit on your own, before the three dots on anybody else's.

### Changed

- The symbols of Block, Unsend and Remove this photo are red, like their words.
- Website: in the Club, platforms and niches wait behind More filters; the rest stays in view.
- Website: on tablets and desktops a profile's numbers stand in one row under the accounts, with the audience among them.

### Removed

- Every profile is public: the switch "Show my profile to everyone" is gone.

## 0.17.1

26.12.2026 · Larger profile photos, accounts without a code

### Changed

- Profiles, on phones and in the iPhone app: the photo stays where it is while the page moves over it, and becomes more and more blurred.
- Profiles on tablets and desktop: a larger photo, and a smaller crown on a City Elite's.
- Creators no longer prove an account with a code in its bio: they type their handles, and we count the followers. The ticks are gone, and the setup only asks for one account.
- Profiles: all of a creator's accounts stand on one line, however many there are.

### Fixed

- Website: the finishes in Card settings no longer slide over each other below 1024 pixels.

## 0.17.0

26.12.2026 · Profiles with a big photo and Homes made of tiles

### Added

- Profiles: a creator with a Known as name has their own name below it, in brackets.

### Changed

- Bookings, requests and invitations: how they stand is shown on the same glass label as "On request" in Discover.
- Profiles, on phones and in the iPhone app: the photo fills the top of the page, with the name, the accounts and the numbers on it. On tablets and desktop everything about a member stands in one compact row.
- A new profile photo is kept larger, up to 1200 pixels, so it stays sharp there.
- Saving a creator is a heart instead of a bookmark. On a creator's profile the buttons stand in the order Invite, save, more.
- The Club: every creator is a large photo with name, status, city and audience on it, and City Elites stand in a row of their own on top. The coloured edge and glow are gone.
- Home and the Desk are a mosaic of tiles: the next booking or the next guest large, My Card in its own finish or Scan, the numbers that open their lists and two new invitations. Requests stand on the Desk by their faces; each opens its request, where it is answered. A brand sees its rating there.
- The Standard card finish is called Electric, and short lines part the finishes of each status.
- The lime is a truer lime, #e7f400, everywhere: the apps, the website, the emails and the icons.
- The website: "Creators never pay" is now "Complimentary for creators".
- The website: Log in is a longer, slimmer button with smaller words.

### Removed

- Discover no longer counts its results.

## 0.16.1

26.12.2026 · Trips are gone

### Changed

- Discover: the order, For you / All and the niches are always visible again, above the invitations.

### Removed

- Trips are gone: from profiles, the Club, Discover, and the notices about new invitations.

## 0.16.0

26.12.2026 · Early access by status, saved creators, calendar and offline

### Added

- Trips: a creator says when they are in another city. Brands there see it in the Club, Discover shows what is open on those days, and it is on their public profile.
- Tonight: a brand offers places for the same day on an invitation. They are booked at once, and eligible creators nearby get an alert, at most two a day, with a switch of its own in App settings.
- A status is worth more: new invitations open for City Elite first, then the Club, then Insider, then everybody (the hours are set in the admin). Who has a higher status is first on the waitlist, and shown first in the Club and among a brand's requests.
- Brands choose who an invitation is for, from which status a request is confirmed at once, and an extra for higher statuses, such as a second guest.
- A brand describes in its own words what it would like to get. Creators hand in up to ten links and ten pictures with a note, and the brand sees what was agreed right beside them.
- Save creators: a bookmark on each one and "Saved" in the Club. Only the brand sees its list.
- Add to calendar: a confirmed booking goes into Apple's, Google's or Outlook's calendar with the time, the address and a reminder.
- After a decline, when a request has run out or an invitation is full: up to three others the creator is eligible for.
- Take a photo in a conversation, on phones and on the iPhone.
- Shared links show a picture and a text: a profile its photo, name and city; an invitation its cover, title and brand.
- Without internet: what was loaded in the last two weeks can still be read, and My Card always opens, on the website and in the iPhone app.
- "We'll be right back" with Try again, instead of an empty page, while the server does not answer.
- Admin: Statistics, counted on our own server without cookies: visits to the website, applications, bookings, visits and members who come back.
- Admin: one Inbox for support and the website's messages. Announcements to members. A Health page for the server's own jobs, backups and emails. The website's texts can be edited page by page.

### Changed

- The Club: a City Elite's card has an edge and a glow in your accent colour.
- My Card: the crown stands before ELITE on a City Elite's card.
- Discover: one Filters button above the invitations. The order, For you or All, and the niches open from it.
- Your profile saves by itself: each field with a short "Saved". Codes for a new email address have six digits.
- Conversations load quicker and keep up when many are open at once.
- A brand's settings are in a new order: Your profile, Manage team, Manage locations, App settings, Your plan, Privacy & security, Support.

### Fixed

- iPhone: the glitter's sparks are spread over the whole card, in both directions. They stood together at its top left.
- iPhone: a card with an upright photo took the taps meant for what is just above or below it.
- Photos and files larger than 2 MB, in conversations for example, were refused by the server.

### Removed

- One login is for one brand for now: Your brands is switched off, and can be switched on again in the admin. Teams stay as they are.
- Every invitation stands alone. Collections, brand statuses, bios, the check-in PIN and what was left of the first app are gone.

## 0.15.1

26.12.2026 · The app opens again

### Fixed

- The iPhone app closed right after opening (0.14.0).

## 0.15.0

26.12.2026 · Teams and plans for brands

### Added

- Team: a brand invites the people it works with by email. Each has a login of their own and the same access; their locations decide which visits they hear about. Conversations and bookings say who of the team wrote, confirmed or checked in.
- One login for several brands: change between them under Your brands (on a computer at the foot of the side menu), or open another one there. A link or a notification about another brand changes over by itself.
- Plans for brands: Free, Plus for €69 and Pro for €99 a month, without VAT. For now every plan includes everything. Names, prices, features and limits are set in the admin.
- Every brand starts with 3 months of Pro, free and without a card. After that it is on Free, unless it chooses a plan. Nothing a brand has goes away then: its bookings, live invitations, locations and people stay.
- Your plan is a new page in a brand's settings: what it is on and until when, paying by card with Stripe, changing, ending and keeping a plan, and the invoices, which come by email too. The iPhone app shows the plan; choosing and paying are on the website.
- Bring in a business: every brand has a link for it. Once the new brand has paid for the first time, both get a free month.
- Admin: a page for the plans, their limits, the free months and the connection to Stripe; a brand's page shows its team and its plan, and can give free months.

### Changed

- Website: the plans are on the Download page. On phones two fingers no longer zoom the page; the map still comes closer.

### Fixed

- A new invitation keeps the time to deliver, the use of the content and "can come again" chosen under More options. They were lost when it was published.

## 0.14.0

25.12.2026 · Emails and push for everything, a guided first setup, report and block

### Added

- Everything a member is told about can come by email and as a push notification: requests and answers, changes and cancellations, reminders, messages, new invitations. App settings has an Email and a Push switch for each, and every email can turn its own kind off.
- A message nobody has read for an hour comes by email, once.
- New invitations that fit a creator: at most two notifications a day, and one email a week with all of them.
- The iPhone app is ready for push notifications and offers them on Home and the Desk as soon as Apple's key is in place. A tap opens the page the notification is about.
- Whoever ends a pause by logging in is welcomed back.
- Admins get an email for every application, contact message and support request, with a link to it. Each can turn that off.
- What breaks on the website, on the server or in the iPhone app is collected in the admin, with one email when something new appears. A page that breaks says so and offers to load again.
- The first login asks for what a membership needs, one step at a time: creators for a photo, their name and city, their accounts, their date of birth and a phone number; brands for a picture, the first location and a contact person. What the application said is filled in, and members from before see only what is missing.
- A creator shows that an account is their own: a short code goes into its bio and is found within seconds. One account is needed to finish the setup, and every proven one has a small tick on the profile.
- Members are 18 or older. The application and the setup ask for the date of birth, which only our team sees.
- Report a profile, an invitation or a conversation. The team decides in the admin: dismiss, warn, remove the content or deactivate the account; both sides hear by email.
- Block, between a brand and a creator: they no longer see each other, and no requests, invitations or messages go either way. An upcoming booking has to be cancelled first.
- Privacy & security is a new page in Settings: change the password, see where you are logged in and log out there, choose whether people who aren't logged in see your profile, unblock somebody, and download everything we keep about you in one file.
- Terms of service and a privacy policy, on the website and in the app. Admins can change both.
- Content for a reward is advertising: the booking says how to mark it, and a delivery goes out once it's marked.

### Changed

- A member who is suspended can still log in, with a code, a password or a new one. All they see is that their card has been deactivated, with Log out and Get support; support answers by email.
- Holo is new on every card: a band of light in all its colours glides over the card and shows in finely engraved lines. Its colours belong to each finish.
- Glitter is new: a close mosaic of tiny facets in the card's own colour, with sparks that light up one after another. It looks like glitter on light cards too.
- The light on a card follows the phone as it would on a real card, without a jump, and never lies over the name or the code.
- Invitations: the plus comes first, Scan is on its right.
- A new brand can look around at once, and publishes and invites once our team has approved it. The admins get an email, and the brand hears by email either way.
- The settings of a brand say Manage locations and Support; creators keep Member support.
- Emails load their typeface from our own server instead of Google's.

## 0.13.0

25.12.2026 · Clear terms, deadlines and star ratings

### Added

- A booking keeps the terms it was made on. When a brand changes the reward, the brief, the guests or the use of the content, each booked creator accepts or keeps what was agreed.
- Content has a deadline the brand picks: 3, 7, 14 or 30 days. When it passes, the brand gives more time or closes the booking.
- A request is answered within 72 hours, with two reminders, or it expires.
- Cancelling less than 24 hours before says so first; three times within a year weigh as one no-show.
- A live invitation suggests up to ten creators who fit it.

### Changed

- An invitation says everything before a creator asks: what the brand wants, the type, the address, when the content is due and what the brand may do with it.
- Ratings are one to five stars with an optional comment, from the delivery on and for 14 days. Brands show their average on their profile from three ratings on.
- A forgotten scan is no longer a no-show by itself: the brand is asked whether the creator came, after three days the creator. A creator can object to a no-show, and the team decides.
- A review completes by itself after three days unless something agreed is missing. Advertisements still need the brand's approval.
- New invitation is short, with the rest under More options. An invitation can be repeated, a single date closed, and a creator let back in on another date.
- Followers count only on the platforms an invitation asks for.
- Pausing waits until open bookings are over or cancelled.
- Numbers are digits everywhere: 3 requests, not Three requests.
- Website: Discover is as wide as every other page on a computer, and every page begins at the same height.
- Website: a small caption above every page's title says what the page or the open tab is for.
- Website: your own profile has just Edit at the top; Settings is in the side menu (phones keep the cog).

## 0.12.0

25.12.2026 · Bookings as cards

Only on the website: the iPhone app went from 0.11.0 straight to 0.13.0, which has all of this too.

### Added

- Phone numbers have a country with its code.

### Changed

- The crown comes from one vector drawing everywhere, on the iPhone and on the web: the logo, the City Elite bubble, every app icon, the browser's tab and the emails have clean edges at any size.
- Bookings and Requests show cards with the invitation's photo, its status and the other side on it, instead of a list: on the web and on the iPhone.
- Every page of the iPhone app fades the same way behind its header: Card settings, App settings, Member support and Server check had an even grey bar with a hard edge.
- The titles of Home, the Desk and Discover scroll away with the page.
- A request has its buttons in the order Accept, Decline, Start conversation.
- A note that comes with an invitation is shown to the creator too.
- Places are named by street and city wherever they are chosen or listed.
- "All locations" is ticked once every place is picked, and marks every place. A brand can change the places of a published invitation, except where a creator is booked.
- Older messages load by themselves when scrolling up.
- Brands have the tabs Upcoming, Requests, Sent and Past: what they sent to creators is apart from what they received, and content waiting for approval comes first in Past.
- Scan is in the top bar of Invitations and Requests. On the web it is always in the side menu and on phones on the Desk, instead of a floating button.
- Past collaborations and open invitations on a profile come in pages of nine.
- The Inbox lists only conversations someone has written in.
- Website: Enter begins a new line in a chat, the Club shows niches on phones, and Home and the Desk offer to turn on notifications.
- Website: Download is the second item in the menu.
- Website: profiles have no Back link.

### Fixed

- A notification on Android showed a power button as its small mark. It's the crown now.

## 0.11.0

24.12.2026 · Titles that shrink as you scroll

### Changed

- Titles get smaller as a page scrolls and grow back at the top, on the iPhone and on the web. The tabs of the Inbox, Bookings, Requests and Invitations stay below the title and do the same.

### Fixed

- The website's ribbons could show a video player's controls on an iPhone.

## 0.10.0

24.12.2026 · Headers that blur more and more

### Changed

- A page blurs more and more as it passes behind its header, instead of under one even sheet of glass: on every page of the iPhone app, in the web app and under the public pages' menu.

## 0.9.1

24.12.2026 · A Download page and smoother public pages

### Added

- Website: a Download page with the App Store, Google Play and the web version. The stores' buttons say "Coming soon" until Admin → Settings has their links.

### Changed

- Website: the public pages dissolve into each other instead of being cut, and so does the phone's menu.
- Website: How it works, About us and Contact open on the same low hero as Download, their titles in the same size and place; Home's hero is unchanged, its title now has that size too. The slides on How it works follow a swipe.
- Website: "New for you this week" wears the site's artwork in the member's own theme colour.

### Fixed

- After Log out, the next login could open on Me and show a made-up name for a moment. It always opens on Home.

## 0.9.0

24.12.2026 · Glass headers and a login with one look

### Added

- A new profile picture is framed first: drag it, zoom it, see it in its circle (in the admin too).
- A saved login signs in with one look (Face ID), without a second step for the password.
- Versions: this list, and a number of its own for every build.

### Changed

- Headers are glass: the page passes behind them, blurred, and is no longer cut off.
- Home and the Desk have their title and their round button on one line.
- Discover's cards glide to their new places when the order or a niche changes, and nothing above them moves.
- Member Support has the same header as the other pages, with a round button for a new request.
- Card settings fit on one screen: the finishes are one strip under the statuses that unlock them.
- City Elite photos wear the crown without a ring.

### Fixed

- The iPhone app could close by itself shortly after My Card was closed.

## 0.1.0

23.12.2026 · Everything before versions were kept

### Added

- Everything before versions were kept: iPhone builds 1 to 78, until 23 December 2026.
