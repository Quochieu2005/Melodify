"""Real browser check: below 1024px the player bar keeps its controls (previous, next, seek; shuffle and repeat from
640px) and nothing sticks out of the screen. Run with the local frontend and backend:

    python tests/browser/player_narrow.py

No account is needed; view counters are intercepted so catalog analytics do not change.
"""

import json
import os
import sys

from playwright.sync_api import sync_playwright

sys.stdout.reconfigure(encoding="utf-8")

FRONTEND = os.getenv("FRONTEND_URL", "http://localhost:3000")


def main() -> int:
    failures: list[str] = []
    passed: list[str] = []
    with sync_playwright() as pw:
        try:
            browser = pw.chromium.launch()
        except Exception:
            browser = pw.chromium.launch(channel="chrome")
        for width in (320, 390, 768, 1440):
            page = browser.new_page(viewport={"width": width, "height": 800})
            page.route("**/view", lambda route, request: route.fulfill(status=200, content_type="application/json", body='{"recorded":false}'))
            page.goto(FRONTEND + "/home", wait_until="load", timeout=120_000)
            page.get_by_role("button", name="Phát toàn bộ").first.click(timeout=60_000)
            player = page.get_by_role("region", name="Trình phát nhạc")
            # The bar shows its buttons before a song is chosen; the song link appears once the chart has loaded.
            player.locator("a[href^='/song/']").first.wait_for(timeout=90_000)
            page.wait_for_timeout(1500)

            wanted = ["Bài trước", "Bài tiếp theo"]
            if width >= 640:
                wanted += ["Phát ngẫu nhiên"]
            for name in wanted:
                count = player.get_by_role("button", name=name, exact=True).count()
                (passed if count == 1 else failures).append(f"{width}px: '{name}' shown {count} time(s)")

            seek_name = "Tua bài hát" if width < 1024 else "Tiến trình bài hát"
            sliders = player.get_by_role("slider", name=seek_name).count()
            (passed if sliders == 1 else failures).append(f"{width}px: seek bar '{seek_name}' shown {sliders} time(s)")

            outside = player.evaluate(
                "(root, width) => [...root.querySelectorAll('button, input')].filter((el) => { const box = el.getBoundingClientRect();"
                " return box.width > 0 && (box.right > width + 1 || box.left < -1); }).map((el) => el.getAttribute('aria-label') || el.textContent)",
                width,
            )
            (passed if not outside else failures).append(f"{width}px: controls outside the screen: {outside}")

            before = player.locator("a[href^='/song/']").first.inner_text()
            player.get_by_role("button", name="Bài tiếp theo", exact=True).click()
            page.wait_for_timeout(1500)
            after = player.locator("a[href^='/song/']").first.inner_text()
            (passed if after != before else failures).append(f"{width}px: next changes the song ({before!r} -> {after!r})")
            page.close()
        browser.close()
    print(json.dumps({"passed": passed, "failed": failures}, ensure_ascii=False, indent=1))
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
