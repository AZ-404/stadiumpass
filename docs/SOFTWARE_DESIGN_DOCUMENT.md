# SOFTWARE DESIGN DOCUMENT — STADIUM PASS

**Project Name:** Stadium Pass (Egyptian Premier League Match Ticketing, Results & Analytics Platform)  
**Term:** Fall 2026  
**Phase:** Phase 2 — Complete Design, Implementation & Verification  
**Prepared by:** Rahaf, Malak, Rojeh Fady  

---

## Project Plan and Task Distribution

### Development Milestones

| Phase / milestone | Main activities | Deliverable | Planned start | Planned finish |
|---|---|---|---|---|
| 1. Design | Finalize UML diagrams (Context, Use Case, Activity, Sequence, Class), ERD, and dark Tazkarti-pro UI specification | Design baseline (SDD v1) | 2026-10-01 | 2026-10-10 |
| 2. Setup | Configure XAMPP Apache/PHP 8/MySQL environment, `stadium_db` schema, and shared layout partials | Working skeleton | 2026-10-11 | 2026-10-15 |
| 3. Implementation | Build Auth/OAuth, Booking & Seat Grid, 3D Stadium & QR Tickets, Admin CRUD, Staff Gate Verification, Results & Statistical Analysis | Core modules | 2026-10-16 | 2026-11-25 |
| 4. Integration | Integrate EPL club SVG crests, match scores, dynamic league standings, unified CSS theme, and cross-role navigation | Integrated application | 2026-11-26 | 2026-12-06 |
| 5. Testing / refactoring | Execute PHP unit/integration tests (`UT-01..UT-08`), Playwright UI checks, and SQL constraint verification | Tested application | 2026-12-07 | 2026-12-11 |
| 6. Delivery | Finalize Phase 2 SDD documentation (`docs/StadiumPass_SDD_Phase2.docx`), embed diagrams & live UI screenshots | Final release | 2026-12-12 | 2026-12-13 |

### Task Distribution

| Task / feature | Responsible student | Estimated effort | Status |
|---|---|---|---|
| Admin Match Management, Score Entry, Sections & Seat Generation, Ticket Pricing, Sales Reports (`matches.php`, `sections.php`, `prices.php`, `reports.php`) | Rahaf | 32 hours | Completed |
| Fan Bookings, Cancellation Rules, Interactive Three.js 3D Stadium View, QR Ticket Rendering & Print View (`my_bookings.php`, `ticket.php`) | Malak | 34 hours | Completed |
| Booking Engine, Seat Selection Map, Auth & Google OAuth, Staff Gate Verification & Complaints, EPL Club Logos, Results & Standings, Statistical Analysis Dashboard & Unified UI/UX | Rojeh Fady | 40 hours | Completed |
| Unit/Integration Testing (`tests/unit_tests.php`), Playwright E2E Verification & Phase 2 SDD Documentation | All Team Members | 16 hours | Completed |

---

## 1. Introduction

### 1.1 Purpose
This Software Design Document (SDD) describes the architectural, behavioral, data, user interface, and testing design for **Stadium Pass**, translating the Phase I Software Requirements Specification (SRS) into verifiable modules and test cases.

### 1.2 Project Overview
Stadium Pass is an Egyptian Premier League (EPL) ticketing, match results, analytics, and gate verification web application modeled after Tazkarti. It serves Fans/Guests (fixture discovery, interactive seat reservation, QR ticket pass, 3D stadium view, match results & standings, statistical analytics), Administrators (match/score scheduling, sections, pricing, sales reports), and Gate Staff (atomic QR admission verification, section capacity tracking, gate complaints).

### 1.3 Scope
- **In-Scope:** Local & Google OAuth authentication, RBAC (`fan`, `admin`, `staff`), 12 EPL club SVG crests, transactional seat booking & cancellation, QR ticket pass & print layout, Three.js 3D stadium viewer, finished match results & live EPL standings, statistical analytics dashboard, Admin CRUD, Staff gate terminal & complaints.
- **Out-of-Scope:** Live payment gateway acquiring (card checkout is simulated), physical turnstile hardware drivers, and live third-party sports score webhooks.

### 1.4 Definitions and Abbreviations

| Term | Meaning |
|---|---|
| SRS | Software Requirements Specification |
| SDD | Software Design Document |
| MVC | Model–View–Controller |
| CRUD | Create, Read, Update, Delete |
| PDO | PHP Data Objects |
| RBAC | Role-Based Access Control |
| QR | Quick Response 2D Barcode |
| EPL | Egyptian Premier League |
| ERD | Entity Relationship Diagram |
| KPI | Key Performance Indicator |

---

## 2. Design Patterns

| Pattern | Where it is used | Problem addressed | Justification |
|---|---|---|---|
| Front Controller / Action Dispatcher | `booking.php` (`?action=matches\|seats\|checkout\|success`), `index.php` | Consolidates multi-step booking pipeline without duplicating setup | Keeps routing clean and consistent across booking stages |
| Template View / Partial Inclusion | `includes/header.php`, `includes/footer.php`, `includes/helpers.php` | Eliminates duplicated navigation, theme assets, and domain helpers | Enforces unified Tazkarti-pro theme and reusable helpers |
| Intercepting Guard (RBAC) | `auth_check.php` (`require_role()`, `home_for_role()`) | Blocks unauthorized role access to Admin/Staff pages | Centralizes session checks and HTTP 403 enforcement |
| Shared Resource / Singleton Connection | `db.php`, `config/db.php` (`$pdo`) | Avoids redundant MySQL connections | Exposes one PDO instance with exception error mode |
| Atomic Unit of Work (Transaction Script) | `booking.php`, `my_bookings.php`, `staff/verify.php`, `sections.php` | Prevents partial writes, double-booked seats, and duplicate gate scans | Uses `beginTransaction()`/`commit()`/`rollBack()` + `FOR UPDATE` + `UNIQUE(match_id, seat_id)` |

---

## 3. System Modeling and Design Viewpoints

- **3.1 System Context Diagram:** [`docs/diagrams/fig1_context.png`](diagrams/fig1_context.png)
- **3.2 Use Case Diagram:** [`docs/diagrams/fig2_usecase.png`](diagrams/fig2_usecase.png)
- **3.4 Activity Diagram:** [`docs/diagrams/fig3_activity.png`](diagrams/fig3_activity.png)
- **3.5 Sequence Diagram:** [`docs/diagrams/fig4_sequence.png`](diagrams/fig4_sequence.png)
- **3.6 Design Class Diagram:** [`docs/diagrams/fig5_class.png`](diagrams/fig5_class.png)

---

## 4. Data Design

- **Storage Approach:** MySQL InnoDB (`stadium_db`, `utf8mb4_unicode_ci`) via PHP PDO prepared statements, enforcing referential integrity (`FOREIGN KEY`) and concurrency safety (`UNIQUE KEY uq_match_seat (match_id, seat_id)`).
- **Entity Relationship Diagram (ERD):** [`docs/diagrams/fig6_erd.png`](diagrams/fig6_erd.png)

---

## 5. User Interface Design

All screens are captured live from the running application in `screenshots/`:
- `03_fixtures.png` — Upcoming EPL fixtures with club crests and countdowns
- `04_seats.png` — Interactive Stadium Seat Selection Map
- `14_match_results.png` — Finished Match Results & Live EPL Standings
- `15_statistical_analysis.png` — Statistical Analysis & Club Demand Dashboard
- `05_my_bookings.png` — My Bookings & Interactive 3D Stadium Preview
- `06_ticket.png` — Digital QR Stadium Pass
- `07_admin_matches.png` — Admin Match & Score Management
- `11_staff_verify.png` — Staff Gate QR Verification

---

## 6. Testing Design

### 6.1 Unit Test Cases (`tests/unit_tests.php`)

| Test ID | Class / function | Scenario | Expected result | Actual result / status |
|---|---|---|---|---|
| UT-01 | `helpers.php :: team_logo_path()` | Resolve club crest & fallback | Resolves `ahly.svg` and falls back to `default.svg` | PASS |
| UT-02 | `helpers.php :: format_egp()` | Format EGP amounts | `EGP 1,250.50`, `EGP 0.00` | PASS |
| UT-03 | `helpers.php :: compute_league_standings()` | Rank clubs by Pts/GD/GF | Al Ahly #1 (3 pts, GD +1), upcoming ignored | PASS |
| UT-04 | `helpers.php :: can_cancel_booking()` | Cancellation rules | True only for future unused confirmed booking | PASS |
| UT-05 | `auth_check.php :: home_for_role()` | Role home redirects | Maps `admin`, `staff`, `fan` accurately | PASS |
| UT-06 | `tickets` (`uq_match_seat`) | Concurrent double-booking | Throws PDOException `23000` | PASS |
| UT-07 | `staff/verify.php` gate scan | Atomic single-use transition | First `rowCount=1`, second `rowCount=0` | PASS |
| UT-08 | `stadium_db` seed integrity | EPL clubs, scores, fixtures | 12 clubs, 9 finished scores, 6 upcoming | PASS |

### 6.2 Test Traceability

| Test ID | SRS ID |
|---|---|
| UT-01 | SRS-FR-03, SRS-UI-01 |
| UT-02 | SRS-FR-04, SRS-FR-17 |
| UT-03 | SRS-FR-09, SRS-FR-10 |
| UT-04 | SRS-FR-08 |
| UT-05 | SRS-FR-01, SRS-FR-02 |
| UT-06 | SRS-FR-05, SRS-NFR-02 |
| UT-07 | SRS-FR-11, SRS-FR-12 |
| UT-08 | SRS-FR-09, SRS-FR-17 |
