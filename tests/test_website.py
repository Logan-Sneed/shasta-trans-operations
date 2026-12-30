import re
import unittest
from pathlib import Path

SITE = Path(__file__).resolve().parent.parent / "website"
PAGES = sorted(SITE.glob("*.html"))


class SanitizedWebsiteTest(unittest.TestCase):
    """The demonstration website must stay static and local."""

    def test_only_static_file_types(self):
        kinds = {p.suffix for p in SITE.rglob("*") if p.is_file()}
        for asset in SITE.rglob("*.webp"):
            data = asset.read_bytes()
            self.assertEqual(data[:4], b"RIFF")
            self.assertEqual(data[8:12], b"WEBP")
            self.assertEqual(len(data), int.from_bytes(data[4:8], "little") + 8)
        self.assertLessEqual(kinds, {".html", ".css", ".js", ".svg", ".png", ".webp", ".woff2", ".txt"})

    def test_every_page_blocks_connections_and_search_indexing(self):
        self.assertTrue(PAGES)
        for page in PAGES:
            text = page.read_text(encoding="utf-8")
            connect = "connect-src 'self'" if page.name.endswith('-login.html') else "connect-src 'none'"
            for required in (connect, "form-action 'none'", 'content="noindex,nofollow"'):
                self.assertIn(required, text, f"{page.name}: {required}")

    def test_links_stay_inside_the_site(self):
        for page in PAGES:
            for target in re.findall(r'(?:href|src|action)="([^"]*)"', page.read_text(encoding="utf-8")):
                if target.startswith("#"):
                    continue
                self.assertNotRegex(target, r"^(?:[a-z]+:|//)", f"{page.name}: {target}")
                self.assertTrue((SITE / target.split("#")[0]).is_file(), f"{page.name}: {target}")

    def test_no_inline_script_handlers(self):
        # The pages' content security policy blocks inline handlers, so there must be none.
        for page in PAGES:
            self.assertNotRegex(page.read_text(encoding="utf-8"), r"<[^>]+\son[a-z]+=", page.name)

    def test_only_reserved_sample_contact_details(self):
        for page in PAGES:
            text = page.read_text(encoding="utf-8")
            self.assertLessEqual(set(re.findall(r"[\w.+-]+@[\w-]+\.\w+", text)), {"nora@example.com"}, page.name)
            self.assertLessEqual(set(re.findall(r"\b(?:\d{3}[-. ])?\d{3}[-. ]\d{4}\b", text)), {"555-0100"}, page.name)

    def test_header_footer_and_fragment_coverage(self):
        headers, footers = set(), set()
        for p in PAGES:
            body = p.read_text(encoding="utf8")
            header = re.search("<header>.*?</header>",body,re.S)[0]
            headers.add(header.replace(' aria-current="page"', ''))
            footer = re.search("<footer>.*?</footer>",body,re.S)[0]
            footers.add(footer)
            for link in ("index.html","about.html","services.html","about.html#contact","quote.html",
                         "customer-login.html","employee-login.html"):
                self.assertIn('href="'+link+'"', header)
                self.assertIn('href="'+link+'"', footer)
            for target, anchor in re.findall('href="([^"#]*)#([^"]+)"',body):
                destination = (SITE / target if target else p).read_text(encoding="utf8")
                self.assertIn('id="'+anchor+'"',destination)
            self.assertNotRegex(body.lower(), r'in business since|operated 20|dissolved|\bclosed\b')
            self.assertIn('Founded 2020', footer)
            self.assertIn('Demonstration website made in 2026. The quote form sends nothing.', footer)
            self.assertIn('Dedicated lanes, Midwest to the West Coast.', footer)
            self.assertNotRegex(body.lower(), r'freight operations (?:are )?paused|ceased operations')
        self.assertEqual(len(headers),1)
        self.assertEqual(len(footers),1)

    def test_portal_entrypoints_use_same_origin(self):
        for portal in ("customer", "employee"):
            s = (SITE / (portal+"-login.html")).read_text(encoding="utf8")
            self.assertIn('data-portal="'+portal+'"',s)
            self.assertIn('type="password"',s)
            self.assertIn('method="post"',s)
            self.assertIn("connect-src 'self'",s)
        self.assertIn("fetch('/api/login'", (SITE/"assets"/"site.js").read_text("utf8"))

    def test_navigation_and_mobile_layout_contract(self):
        css = (SITE/"assets"/"site.css").read_text("utf8")
        self.assertIn(".menu[aria-expanded=true]+nav",css)
        self.assertIn(".login[aria-expanded=true]+#logins",css)
        self.assertIn("max-width:980px",css)
        self.assertIn("max-width:760px",(SITE.parent/"web"/"tracking.css").read_text('utf8'))
        for p in PAGES:
            html = p.read_text(encoding="utf8")
            self.assertIn("width=device-width",html)
            self.assertEqual(html.count('id="logins"'),1)
            self.assertEqual(html.count('aria-controls="logins"'),1)


if __name__ == "__main__":
    unittest.main()
