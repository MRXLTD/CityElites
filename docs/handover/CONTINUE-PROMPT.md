# Prompt to continue in a new Claude Code session

Paste this as the first message in the new account's session (working
directory `/var/www/vhosts/server.woop.cc/influencer/pwa`):

---

You're continuing work on this app (the influencer marketplace in this repo,
named by APP_NAME) from a previous Claude account. Before doing anything:

1. Read `CLAUDE.md` in full. It is the project memory.
2. Read `docs/handover/HANDOVER-2026-12-18.md`. It covers what is in flight
   (an iOS build), what it should fix, and the open items.
3. Check the real state rather than trusting the files: `git status`,
   `git log --oneline -5`, and `gh run list --limit 4`. Then tell me in a few
   lines what you found, including whether the latest iOS build finished.

If the build finished, download its IPA, look at its screenshots (profile,
login) and send me the IPA. Ask me before starting any new IPA build.
