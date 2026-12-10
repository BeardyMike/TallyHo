# Changelog — TallyHo

All notable changes made on **2026-12-10** for the in-house PHP 8.2+ / Vanilla JS / Microsoft SQL Server build of **TallyHo**.

---

## [1.4.0] — 2026-12-10 — Modern Live-Event Upgrades

### Added
- **SSE Push & Quiz Pop-Up Modal (`ApiController::stream()`, `room.php`, `tallyho-live.js`):**
  - Added `/api/session/{code}/stream` using Server-Sent Events with `session_write_close()` and automatic 2.5s polling fallback.
  - Added a sharp-edged quiz modal overlay (`2px` border, `4px` offset shadow) with a live countdown bar and mobile vibration (`navigator.vibrate(120)`) when `QUESTION_ACTIVE` triggers for an unanswered prompt.
  - **Why:** Replaces passive inline swapping with an immediate, attention-focusing pop-up across all attendee phones as soon as the Room Master launches a quiz.
- **Zero-Dependency QR Join Codes (`public/assets/js/qr-mini.js`, `host_session.php`, `stage.php`):**
  - Added an inline SVG QR code generator rendered on both the Stage View and Host Console.
  - **Why:** Eliminates manual 6-digit code entry for in-room attendees while avoiding external QR API calls.
- **Optional Reverse-Proxy SSO (`config/app.php`, `.env.example`, `BaseController::ssoUser()`):**
  - Added `SSO_ENABLED` and `SSO_HEADER` (e.g., `HTTP_X_FORWARDED_USER`) support alongside the `HOST_ADMIN_PASSCODE` fallback, logging SSO identities into `audit.moderation_logs`.
  - **Why:** Allows corporate deployments (Entra ID, Okta, Apache Auth) to authenticate Room Masters automatically with named audit trails.
- **Moderator Spotlight & Duplicate Merging (`QaModel::pinItem()`, `QaModel::mergeInto()`, `stage.php`, `moderator.php`):**
  - Added `is_pinned` and `merged_into_id` to `live.qa_items`, allowing moderators to pin one approved question full-screen on the Stage View and merge duplicate pending questions into the top approved item (combining upvotes).
  - **Why:** Keeps the Stage View focused on the active question being answered and prevents duplicate submissions from splitting audience upvotes.
- **Session Cloning & Laptop Keyboard Shortcuts (`HostController::cloneSession()`, `host_dashboard.php`, `tallyho-live.js`):**
  - Added one-click **Clone** to copy a session's prompts and options into a new 6-digit room code.
  - Added keyboard shortcuts: `[A]` Accept / `[R]` Reject in the Moderator Queue; `[L]` Lock Voting / `[V]` Reveal Results / `[B]` Leaderboard in the Room Master Console.
  - **Why:** Speeds up recurring meetings (weekly standups, all-hands) and lets laptop moderators/masters operate without constant mouse hunting.
- **60-Second Audience Pulse (`live.pulse_events`, `ApiController::submitPulse()`, `room.php`, `stage.php`):**
  - Added a rate-limited 3-button reaction bar (`Agree`, `Need Clarity`, `Great Point`) aggregated over a rolling 60-second window on the Host KPI strip and Stage View.
  - **Why:** Gives speakers real-time room sentiment without cluttering the moderated Q&A queue.

---

## [1.3.0] — 2026-12-10 — Device-Specific Interfaces (Phone vs. Laptop)

### Changed
- **Mobile-First Attendee Room (`room.php`, `tallyho.css`):**
  - Streamlined `/room/{code}` to a `520px` single-column phone layout with the active prompt, public question list, and a fixed bottom composer containing the **Post anonymously** checkbox.
  - **Why:** Attendees join from their phones and need thumb-friendly, distraction-free question reading and submission.
- **Laptop Consoles & KPI Strips (`host_session.php`, `moderator.php`, `ApiController::state()`):**
  - Expanded Room Master and Moderator views to a `1360px` multi-panel workspace with live KPI cards for **Total Attendees**, **Active Votes**, **Pending Q&A**, **Public Q&A**, **Answered**, and **Session State**.
  - **Why:** Organizers and moderators work from laptops and need dense, scannable telemetry and controls at a glance.

---

## [1.2.0] — 2026-12-10 — Multi-Master & Attendee Moderator Invitations

### Added
- **Participant Roles (`live.participants.role`, `SessionModel::setParticipantRole()`, `BaseController`):**
  - Added `role` (`attendee`, `moderator`, `master`) to `live.participants` and a **Room Roster & Roles** panel in `host_session.php`.
  - Promoted attendees automatically see an **Elevated Access** banner in `/room/{code}` with direct links to the Moderator Queue or Master Console.
  - **Why:** Lets a Room Master invite anyone in the room to moderate Q&A or pass/share Room Master control across multiple co-masters—while SQL Server column permissions prevent attendees from self-promoting.

---

## [1.1.0] — 2026-12-10 — Dedicated Moderator Queue & Q&A Anonymity Choice

### Added
- **Dedicated Moderator Console (`/moderate/{code}?token=...`, `ModeratorController`, `tallyho_moderator` SQL role):**
  - Added `moderator_token_hash` to `core.sessions` and a least-privilege `tallyho_moderator` SQL Server user/role restricted to reading sessions/Q&A, updating `live.qa_items` moderation columns, and appending to `audit.moderation_logs`.
  - **Why:** Separates Q&A vetting from host controls so a dedicated moderator can approve or reject incoming questions before they enter the public queue.
- **Per-Question Anonymity Choice (`live.qa_items.is_anonymous`, `QaModel::create()`, `room.php`):**
  - Added a **Post anonymously** toggle on the Q&A composer so attendees choose per question whether to display their name or `Anonymous`.
  - **Why:** Balances psychological safety for sensitive questions with attribution when attendees want credit.

---

## [1.0.0] — 2026-12-10 — Initial TallyHo PHP + SQL Server Build

### Added
- **MVC/MCP Architecture (`config/`, `src/Models/`, `src/Controllers/`, `src/Views/`, `public/`):**
  - Implemented zero-login 6-digit room join, live polling (`mcq`, `wordcloud`, `open`, `scale`), timed quiz competitions (`quiz_select`, `quiz_type`) with speed-based scoring and leaderboard, Q&A upvoting, and anonymized CSV export.
  - **Why:** Delivers Mentimeter's live engagement engine in-house without slide-deck bloat.
- **SQL Server Schema & Security Separation (`sql/01_schema_and_tables.sql`, `sql/02_security_users_and_roles.sql`):**
  - Partitioned tables into `core`, `live`, and `audit` schemas with separate `tallyho_reader`, `tallyho_participant`, and `tallyho_host` logins wired to `Config\Database::connection($role)`, paired with prepared PDO statements, CSRF tokens, rate limiting, profanity filtering, CSP headers, and XSS-safe DOM rendering.
  - **Why:** Enforces defense-in-depth and least-privilege database access across every endpoint.
- **Swiss Utility Design System (`tallyho.css`):**
  - Styled with `0px`–`4px` sharp corners, `1px` `#E4E4E7` hairlines, `#FAFAFA` / `#FFFFFF` / `#09090B` surfaces, Signal Vermilion (`#E63B2E`) accents, and `Inter` + `JetBrains Mono` (`tabular-nums`).
  - **Why:** Avoids generic LLM-style large rounded cards and gradients in favor of a clean, high-contrast instrument aesthetic.
