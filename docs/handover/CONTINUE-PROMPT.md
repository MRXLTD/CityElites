# Prompt to continue in a new Claude Code session

Paste this as the first message in the new account's session (working
directory `/var/www/vhosts/server.woop.cc/influencer/pwa`):

---

You're continuing work on the app named by APP_NAME (the influencer marketplace in this
repo) from a previous Claude account. Before doing anything:

1. Read `CLAUDE.md` in full. It is the project memory, and its
   "Rebuild direction → Design status" bullet describes the current React
   app in detail.
2. Read `docs/handover/HANDOVER-2026-11-19.md`. It covers the uncommitted
   state, what is already live, how to verify, and the next steps.
3. Check the real state rather than trusting the files: run
   `git status`, `git log --oneline -5`, and `bin/verify --clients`. Then
   tell me in a few lines what you found, especially whether the work is
   still uncommitted and whether everything passes.

Then propose a plan for the next step, starting with committing the
uncommitted work in feature-sized commits (never commit
`public/gfx/theme/reference.zip`). Wait for my go-ahead before
committing, pushing or changing anything on the live site or database.

Standing rules:
- Keep the Rawtracks look (black, lime, Space Grotesk/Heebo) with an
  iPhone-app feel.
- Phone, tablet and desktop layouts are all required.
- Never drop a feature the original app had.
- Verify every change with the tests and the `bin/browse` sandbox,
  checking screenshots at all three widths.
- Hand UI work back to me for a real-device check.
