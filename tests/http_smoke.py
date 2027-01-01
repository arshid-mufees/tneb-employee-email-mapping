"""Test actual HTML routes and form handling against a seeded disposable instance."""
import os
import hashlib
import re
from http.cookiejar import CookieJar
from urllib.parse import urlencode
from urllib.request import build_opener, HTTPCookieProcessor, Request
from urllib.error import HTTPError

BASE = os.environ.get("EEMS_TEST_URL", "http://127.0.0.1:8089/")
PASSWORD = "IntegrationDemo!123"

def new_client():
    return build_opener(HTTPCookieProcessor(CookieJar()))

def request(client, path="", data=None):
    req = Request(BASE + path, data=urlencode(data).encode() if data is not None else None)
    try:
        with client.open(req, timeout=10) as r:
            return r.status, r.read().decode("utf-8"), r.headers
    except HTTPError as e:
        return e.code, e.read().decode("utf-8"), e.headers

def token(body):
    return re.search(r'name="csrf" value="([a-f0-9]{64})"', body).group(1)

def check(cond, title):
    assert cond, title
    print("PASS HTTP:", title)

def login(identifier):
    c = new_client()
    status, body, _ = request(c)
    check(status == 200 and "Welcome back" in body, "login page")
    check('src="assets/tnpdcl-logo.php"' in body or 'src="assets/tnpdcl-logo.webp"' in body, "bundled TNPDCL logo is displayed")
    status, body, _ = request(c, "", {"csrf": token(body), "action": "login", "identifier": identifier, "password": PASSWORD})
    check(status == 200 and "Overview" in body, f"{identifier} login through form")
    return c, body

with new_client().open(BASE + "assets/tnpdcl-logo.php", timeout=10) as logo:
    check(logo.status == 200 and logo.headers.get_content_type() == "image/webp", "bundled logo served as WebP")
    check(hashlib.sha256(logo.read()).hexdigest() == "93c3ce8d7f4553c72660100df53389f0b2f6054b82e74efd4c6105eb14fdafec", "logo bytes match supplied original")

employee, home = login("updated0007@example.invalid")
status, body, _ = request(employee, "?page=employees")
check("EMP0007" in body and "EMP0008" not in body, "employee directory isolation")
check(request(employee, "?page=employee&id=8")[0] == 403, "direct record ID is denied")
check(request(employee, "?page=audit")[0] == 403, "audit route denied")
check(request(employee, "?page=add")[0] == 403, "add-account route denied")
check(request(employee, "?page=employee&id=7", {"action":"request", "csrf":"wrong", "employee_id":"7"})[0] == 403, "CSRF token required")
status, body, headers = request(employee, "?page=export")
check(status == 200 and "EMP0007" in body and "EMP0008" not in body and "text/csv" in headers["Content-Type"], "employee CSV scope")

manager, home = login("EMP0003")
status, body, _ = request(manager, "?page=employees")
check("EMP0007" in body and "EMP0008" not in body, "manager team scope")
check(request(manager, "?page=employee&id=8")[0] == 403, "manager cannot open another team")
check(request(manager, "?page=organization")[0] == 403, "manager cannot administer reference data")

admin, home = login("EMP0001")
status, body, _ = request(admin, "?page=employees")
check("EMP0007" in body and "EMP0008" in body and "EMP0100" in body, "admin directory scope")
check(request(admin, "?page=audit")[0] == 200, "admin audit access")
check(request(admin, "?page=organization")[0] == 200, "admin organization access")
check(request(admin, "?page=import")[0] == 200, "admin import page")
check(request(admin, "?page=outbox")[0] == 200, "admin mail queue")
check(request(admin, "?page=export")[0] == 200, "admin CSV export")
status, body, _ = request(admin, "?page=dashboard", {"csrf":token(home),"action":"logout"})
check(status == 200 and "Welcome back" in body, "logout clears session")
check("Welcome back" in request(admin, "?page=audit")[1], "logged out user cannot load admin content")
print("All HTTP smoke checks passed.")
