# Prompt to continue in a new Claude Code session

Paste this as the first message in the new session (working directory
`/var/www/vhosts/server.woop.cc/influencer/pwa`):

---

You're continuing work on this app from a previous Claude session. Before doing
anything:

1. Read `CLAUDE.md` in full. It is the project memory: what exists and the rules.
2. Check the real state rather than trusting the files: `git status`,
   `git log --oneline origin/master..HEAD` and `gh run list --limit 6`. Then tell
   me in a few lines what you found: what is committed but not on `master` yet,
   and whether the newest iPhone build finished.

Ask me before starting a new IPA build, unless I ask for one in this session.
The dated notes in this folder are snapshots of their day; `CLAUDE.md` is newer.
