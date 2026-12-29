# ThikThak

**ThikThak** is a local service marketplace for Bangladesh. Customers find, compare and book trusted service providers such as electricians, plumbers, AC technicians, cleaners and tutors. Providers manage their profile, schedule, quotes and earnings, and an admin verifies providers and keeps the platform safe.

It's our group project for **CSE 470 (Software Engineering)**, built with Laravel in a strict MVC structure over four one-week Scrum sprints.

---

## Team

| Name | ID | Features |
|---|---|---|
| Saad Bin Ahsan Khan | 23301029 | F1, F2, F4, F6, F7, F8, F20 and the supporting work (registration, login, roles, account settings) |
| Farhaan Hasin | 24241248 | F11, F12, F13, F16 |
| Rubaiat Ferdous | 22201342 | F5, F14, F18, F19 |
| Sadia Ahmed Raisa | 24101095 | F3, F9, F10, F15, F17 |

Each member's Sprint 1 spec is in [`docs/team/Sprint1/`](docs/team/Sprint1/).

---

## Tech stack

| Part | Choice |
|---|---|
| Framework | Laravel 13 (MVC) |
| Language | PHP 8.5 |
| Database | MariaDB 10.11, through XAMPP 8.5.12 |
| Views | Blade templates |
| Styling and assets | Tailwind CSS 4, built with Vite |
| Tests | PHPUnit 12 (feature and unit tests) |
| Version control | Git and GitHub, one branch per feature, Pull Requests into `main` |

Everything we use is free. Payments will only ever run in a gateway's free sandbox mode.

---

## Features

The 20 features below follow our revised feature list, which is still waiting for faculty approval ([`docs/feature-list-v2.md`](docs/feature-list-v2.md)).

| # | Feature | Sprint | Owner | Status |
|---|---|---|---|---|
| F1 | Service Catalog & Search | 1 | Saad | Done (in review) |
| F2 | Location-Based Provider Discovery | 2 | Saad | Done (in review) |
| F3 | Provider Comparison | 2 | Raisa | Done (in review) |
| F4 | Service Request Posting & Lifecycle | 1 | Saad | Done (in review) |
| F5 | Quotation & Bidding | 2 | Rubaiat | Done (in review) |
| F6 | Instant Service Booking | 3 | Saad | Done (in review) |
| F7 | Appointment Scheduling, Rescheduling & Cancellation | 2 | Saad | Done (in review) |
| F8 | Online Payments & Digital Receipts | 3 | Saad | Done (in review) |
| F9 | Promo Codes & Discounts | 4 | Raisa | Done (in review) |
| F10 | Ratings & Reviews | 4 | Raisa | Done (in review) |
| F11 | Real-Time Notification Center | 3 | Farhaan | Done (in review) |
| F12 | In-App Messaging | 2 | Farhaan | Done (in review) |
| F13 | Professional Profile & Portfolio | 1 | Farhaan | Done (in review) |
| F14 | Availability & Schedule Management | 1 | Rubaiat | Done (in review) |
| F15 | Job Status Tracking | 3 | Raisa | Done (in review) |
| F16 | Earnings & Payout Management | 4 | Farhaan | Done (in review) |
| F17 | Provider Verification (KYC) | 1 | Raisa | Done (in review) |
| F18 | Smart Matching & Dispatch Engine | 3 | Rubaiat | Done (in review) |
| F19 | Dispute & Complaint Resolution | 4 | Rubaiat | Done (in review) |
| F20 | Admin Analytics & User Moderation | 4 | Saad | Done (in review) |

**Supporting work (not counted as features, rule book §3):** customer and provider registration, login and logout with "remember me" and a rate limit, email verification, password reset, role-based access (customer, provider, admin), account settings (details, profile photo, password, deactivation) and a seeded admin account. All done.

---

## Class diagram

[![ThikThak class diagram](docs/ThikThak_Class_Diagram.png)](docs/ThikThak_Class_Diagram.png)

Click the diagram to enlarge it, or open the [PDF version](docs/ThikThak_Class_Diagram.pdf).
