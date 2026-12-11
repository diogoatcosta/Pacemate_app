"""
Browser smoke test of the critical flows (optional, needs Playwright).

    pip install playwright && python -m playwright install chromium
    ./scripts/setup.sh --reset          # demo data
    ./scripts/serve.sh                  # in another terminal
    python tests/e2e/smoke.py [http://localhost:8000]

It drives a real Chromium like a user would and fails loudly on any wrong text, console error
or horizontal scroll on a small phone. It CHANGES the demo data (it registers, publishes, records
attendance): run ./scripts/setup.sh again afterwards to get a clean demo.
"""
import sys
from playwright.sync_api import sync_playwright, expect

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8000').rstrip('/')
errors = []


def login(page, email):
    page.goto(f'{BASE}/login.php')
    page.fill('#a-email', email)
    page.fill('#a-pass', 'pacemate123')
    page.click('#authSubmit')
    page.wait_for_url('**/index.php')


def no_horizontal_scroll(page, label):
    overflow = page.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth')
    assert overflow <= 0, f'{label}: page scrolls sideways by {overflow}px'


def step(name):
    print(f'  ok  {name}')


with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(viewport={'width': 360, 'height': 740})     # small phone
    page = ctx.new_page()
    page.on('pageerror', lambda e: errors.append(f'JS error: {e}'))
    page.on('console', lambda m: errors.append(f'console: {m.text}') if m.type == 'error' and '422' not in m.text and '401' not in m.text and '409' not in m.text else None)

    # --- security basics
    page.goto(f'{BASE}/index.php')
    expect(page).to_have_url(f'{BASE}/login.php'); step('anonymous visitor is sent to the login page')
    page.fill('#a-email', 'ana.runner@example.com'); page.fill('#a-pass', 'wrong'); page.click('#authSubmit')
    expect(page.locator('#authError')).to_have_text('Invalid email or password.'); step('wrong password shows a generic error')
    no_horizontal_scroll(page, 'login')

    # --- runner
    login(page, 'ana.runner@example.com')
    expect(page.locator('.card, .hero').first).to_be_visible(); step('discover lists runs')
    expect(page.locator('.nav__btn')).to_have_count(3)
    no_horizontal_scroll(page, 'discover')
    expect(page.locator('.card').first.locator('dt', has_text='Distance')).to_be_visible(); step('cards label every metric')

    page.click('[data-action="open-filters"]')
    page.click('[data-action="pick-filter"][data-key="level"][data-value="advanced"]')
    page.click('[data-action="apply-filters"]')
    page.wait_for_timeout(600)
    levels = page.locator('.card .metric:last-child dd').all_inner_texts()
    assert levels and all('Advanced' in t for t in levels), f'filter by level failed: {levels}'; step('level filter narrows the list')
    page.click('[data-action="clear-filter"]'); page.wait_for_timeout(600)
    assert page.locator('.card, .hero').count() > 1; step('clearing the filter restores the list')

    page.fill('#locationSearch', 'Ga')
    page.click('[data-action="set-city"][data-value="Gaia"]'); page.wait_for_timeout(600)
    cities = page.locator('.card .card__place span').all_inner_texts()
    assert cities and all('Gaia' in c for c in cities), cities; step('location chips filter by city')
    page.fill('#locationSearch', ''); page.wait_for_timeout(600)

    join = page.locator('button[data-action="join"]').first
    title = join.locator('xpath=ancestor::article//h3').inner_text()
    join.click()
    expect(page.locator('.toast', has_text="You're in").first).to_be_visible(); step(f'joined "{title}"')
    page.click('[data-tab="running"]')
    expect(page.locator('#view-running')).to_contain_text(title); step('it appears in My Running')
    expect(page.locator('.run-overview__stats > div')).to_have_count(3)
    no_horizontal_scroll(page, 'my running')

    page.click('#view-running .row--btn >> nth=0'); page.wait_for_selector('#sheet.is-open')
    page.keyboard.press('Escape'); page.wait_for_timeout(500)
    expect(page.locator('#sheet')).to_be_hidden(); step('detail opens and Esc closes it')

    page.click('[data-tab="profile"]'); page.wait_for_selector('#paceRange')
    page.fill('#paceRange', '330'); page.click('#savePrefs')
    expect(page.locator('.toast', has_text='Preferences saved').first).to_be_visible(); step('pace preferences are saved')
    page.click('[data-action="logout"]'); page.wait_for_url('**/login.php'); step('logout')

    # --- organizer
    login(page, 'sofia.organizer@example.com')
    expect(page.locator('h1.title')).to_have_text('Porto Running Community')
    page.click('[data-action="create-run"]')
    page.click('#activityForm [type=submit]')
    expect(page.locator('[data-error-for="title"]')).to_be_visible(); step('empty form shows field errors')
    page.fill('#f-title', 'Smoke Test 6K'); page.fill('#f-location', 'Ribeira'); page.fill('#f-distanceKm', '6')
    page.fill('#f-capacity', '9'); page.fill('#f-paceMin', '545'); page.fill('#f-paceMax', '375')
    page.click('#activityForm [type=submit]')
    expect(page.locator('.toast', has_text='Run published').first).to_be_visible(); step('run is published')
    expect(page.locator('#view-club')).to_contain_text('Smoke Test 6K')
    page.click('[data-tab="discover"]'); page.wait_for_selector('.card, .hero')
    expect(page.locator('#view-discover')).to_contain_text('Smoke Test 6K'); step('new run is discoverable')
    page.click('[data-tab="club"]')
    page.click('[data-action="club-list"][data-value="past"]')
    page.locator('button', has_text='Record attendance').first.click()
    page.wait_for_selector('.person')
    page.click('[data-action="mark-all"]'); page.click('[data-action="save-attendance"]')
    expect(page.locator('.toast', has_text='Attendance saved').first).to_be_visible(); step('attendance is recorded')
    no_horizontal_scroll(page, 'club')
    browser.close()

assert not errors, '\n'.join(errors)
print('\nAll browser checks passed.')
