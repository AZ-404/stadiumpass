from playwright.sync_api import sync_playwright
import os

BASE = "http://localhost/stadiumpass"
OUT = "screenshots"
os.makedirs(OUT, exist_ok=True)


def check_and_shot(page, name, scroll_to=None):
    try:
        page.wait_for_load_state("load")
        page.wait_for_timeout(800)
        if scroll_to:
            page.evaluate(f"document.querySelector('{scroll_to}')?.scrollIntoView({{behavior: 'instant'}})")
            page.wait_for_timeout(700)
        body_text = page.inner_text("body")
        for err_marker in ("Fatal error", "Warning:", "Notice:", "Parse error", "Uncaught PDOException"):
            if err_marker in body_text:
                print(f"[PHP ERROR] {name}: found {err_marker}")
        if scroll_to:
            page.screenshot(path=f"{OUT}/{name}.png", full_page=False)
        else:
            page.screenshot(path=f"{OUT}/{name}.png", full_page=True)
        print("saved", name)
    except Exception as e:
        print("failed", name, e)


def login(page, email, password):
    page.goto(f"{BASE}/login.php")
    page.fill("#email", email)
    page.fill("#password", password)
    page.click("button[type=submit]")
    page.wait_for_load_state("networkidle")


with sync_playwright() as p:
    try:
        browser = p.chromium.launch(channel="chrome")
    except Exception:
        browser = p.chromium.launch()

    # Public pages
    ctx = browser.new_context(viewport={"width": 1366, "height": 900})
    page = ctx.new_page()
    page.goto(f"{BASE}/login.php"); check_and_shot(page, "01_login")
    page.goto(f"{BASE}/register.php"); check_and_shot(page, "02_register")
    ctx.close()

    # Fan pages
    ctx = browser.new_context(viewport={"width": 1366, "height": 900})
    page = ctx.new_page()
    login(page, "fan@stadium.com", "Fan@123")
    page.goto(f"{BASE}/booking.php?action=matches"); check_and_shot(page, "03_home_hero")
    check_and_shot(page, "03_fixtures", scroll_to="#fixtures")
    page.goto(f"{BASE}/booking.php?action=seats&match_id=10"); check_and_shot(page, "04_seats")
    page.goto(f"{BASE}/results.php"); check_and_shot(page, "14_match_results")
    page.goto(f"{BASE}/statistics.php"); check_and_shot(page, "15_statistical_analysis")
    page.goto(f"{BASE}/my_bookings.php"); check_and_shot(page, "05_my_bookings")
    page.goto(f"{BASE}/ticket.php?id=6"); check_and_shot(page, "06_ticket")
    ctx.close()

    # Admin pages
    ctx = browser.new_context(viewport={"width": 1366, "height": 900})
    page = ctx.new_page()
    login(page, "admin@stadium.com", "Admin@123")
    page.goto(f"{BASE}/matches.php"); check_and_shot(page, "07_admin_matches")
    page.goto(f"{BASE}/sections.php"); check_and_shot(page, "08_admin_sections")
    page.goto(f"{BASE}/prices.php"); check_and_shot(page, "09_admin_prices")
    page.goto(f"{BASE}/reports.php"); check_and_shot(page, "10_admin_reports")
    ctx.close()

    # Staff pages
    ctx = browser.new_context(viewport={"width": 1366, "height": 900})
    page = ctx.new_page()
    login(page, "staff@stadium.com", "Staff@123")
    page.goto(f"{BASE}/staff/verify.php"); check_and_shot(page, "11_staff_verify")
    page.goto(f"{BASE}/staff/entries.php"); check_and_shot(page, "12_staff_entries")
    page.goto(f"{BASE}/staff/complaints.php"); check_and_shot(page, "13_staff_complaints")
    ctx.close()

    browser.close()

print("Done. Check the 'screenshots' folder.")
