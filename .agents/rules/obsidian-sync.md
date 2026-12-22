---
trigger: always_on
description: Automatically sync development progress, tasks, and bug updates to the VokaTrack Obsidian Vault after code changes.
---

## Auto-Update Obsidian Vault (VokaTrack)

This project has an Obsidian Vault at `C:\Users\skala\OneDrive\Documents\Obsidian\nadirlabs`.

Rules:
- After completing code changes (new features, bug fixes, refactors, or architecture updates) in this session, automatically log a concise summary in today's Daily Note at `C:\Users\skala\OneDrive\Documents\Obsidian\nadirlabs\00-Daily-Notes\YYYY-MM-DD.md` under `## 💻 Progress Development VokaTrack` (create the daily note from `99-System/Templates/Daily Note.md` if it does not exist yet).
- If a task in `01-Projects/VokaTrack/Roadmap & Tasks.md` is completed or a bug in `01-Projects/VokaTrack/Bug Tracker.md` is resolved/discovered, update those notes accordingly.
- Keep notes concise, structured, and consistent with the existing PARA format.
