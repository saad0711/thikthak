# AI-Use Log (for the final AI-use statement, rule book §8.1)

Add a line whenever AI materially helps. Be honest and specific. This becomes the disclosure in the final submission.

| Date | Tool | What it helped with | What I did myself |
|---|---|---|---|
| 2026-10-30 | Claude Code | Summarized the proposal and rule book. Flagged that feature #1 may not count under §3 | *(fill in)* |
| 2026-10-30 | Claude Code | Drafted the Sprint 1 plan, test scenarios and data model in `docs/sprint-1-plan.md` | *(fill in)* |
| 2026-10-30 | Claude Code | Brainstormed a revised 20-feature list (`docs/feature-list-v2.md`) that follows the §3 counting rules | *(fill in)* |
| 2026-11-06 | Claude Code | Compiled the feature list and tech stack into a shared doc for the team | *(fill in)* |
| 2026-11-06 | Claude Code | Wrote the teammate setup guide (apps to install, first-time setup, Git workflow) in the shared doc, then revised it for XAMPP | *(fill in)* |
| 2026-11-06 | Claude Code | Wrote a step-by-step PDF setup guide for teammates (`docs/ThikThak_Setup_Guide.pdf`) | *(fill in)* |
| 2026-11-07 | Claude Code | Helped set up my PC: checked the old Herd/MySQL removal, found Smart App Control was blocking the XAMPP installer, switched on the gd/intl/zip PHP extensions, and checked XAMPP and Composer worked | *(fill in)* |
| 2026-11-07 | Claude Code | Added the Smart App Control fix (and a note on the leftover MySQL service) to the setup PDF and the shared doc | *(fill in)* |
| 2026-11-07 | Claude Code | Drafted a Sprint 1 file for each teammate (`docs/team/Sprint1/farhaan-f13.md`, `rubaiyat-f14.md`, `raisa-f17.md`): specs, tables and test cases for F13/F14/F17, plus tutor-style AI prompts. Rewrote my Sprint 1 plan for F4 after swapping F13 to Farhaan | *(fill in)* |
| 2026-11-07 | Claude Code | Explained the `laravel new` installer questions. After I created the project, it swapped Pest for PHPUnit, removed Laravel Boost and Pao, pointed `.env` and `.env.example` at MariaDB, ran the migrations and tests, and moved `docs/` into the project | *(fill in)* |
| 2026-11-07 | Claude Code | Put the real repo link in the setup PDF and shared doc, and drafted the project README (stack, feature table, setup, MVC map, team workflow, packages) | *(fill in)* |
| 2026-11-07 | Claude Code | **Generated the code for the auth add-ons, F1 Service Catalog & Search and F4 Service Request Posting & Lifecycle** at my request: migrations, models, enums, controllers, Form Requests, policy, middleware, Blade views, expiry command, seeders and 111 tests. It also ran the tests on SQLite and MariaDB and checked the pages in a browser | *(fill in: what you reviewed, changed or rewrote yourself, and what you can explain in the viva)* |
| 2026-11-08 | Antigravity | **F14 Availability & Schedule Management**: migrations, models, HasAvailability trait, SlotGenerator service, policy, Form Requests, Blade views, seeders, and 24 unit & feature tests. All 135 tests passing | Rubaiyat: defined requirements, verified logic, tested in browser, reviewed security policy & constraints |
| 2026-11-08 | Claude Code | At my request: tested all Sprint 1 features except F17, merged Farhaan's F13 branch into `Sprint1` (resolved the conflicts), connected the 60% go-online rule to F13's completeness score, set the app time zone to Asia/Dhaka, fixed a crash on the F14 schedule page, and added tests for these | *(fill in)* |
| 2026-11-30 | Antigravity | **F5 Quotation & Bidding**: migrations (`quotations`, `quote_items`, `bookings`, `verified_at` guard), enums, `Quotation`/`QuoteItem`/`Booking` models, `HasQuotations` trait, `QuotationPolicy`, `EnsureProviderIsVerified` middleware, Form Requests, Job Board & Quotation controllers, Blade views, seeder, and 14 unit & feature tests (220 tests passing) | Rubaiyat: provided class diagram, reviewed F5 rules and MVC integration without altering teammates' Sprint 1 code |
