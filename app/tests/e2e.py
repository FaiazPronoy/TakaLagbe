#!/usr/bin/env python3
import csv, os, re, shutil, subprocess, sys, threading, time
from datetime import date, timedelta
import requests

BASE = os.environ.get("TKL_BASE", "http://127.0.0.1:8080")
DB_USER = os.environ.get("TKL_DB_USER", "root")
DB_PASS = os.environ.get("TKL_DB_PASS", "")
DB_NAME = os.environ.get("TKL_DB", "takalagbe_test")
PASS, FAIL = [], []

TODAY = date.today()
LAST_MONTH = (TODAY.replace(day=1) - timedelta(days=1)).strftime("%B %Y")
SEMESTER = "Fall %d" % TODAY.year


def _client():
    override = os.environ.get("TKL_MYSQL")
    if override:
        return override
    for name in ("mysql", "mariadb"):
        found = shutil.which(name)
        if found:
            return found
    for guess in (r"C:\xampp\mysql\bin\mysql.exe",
                  r"C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe"):
        if os.path.isfile(guess):
            return guess
    sys.exit(
        "Could not find the mysql client.\n"
        "Add it to PATH, or set TKL_MYSQL to its full path, for example:\n"
        r"    set TKL_MYSQL=C:\xampp\mysql\bin\mysql.exe"
    )


MYSQL = _client()


def _args(extra):
    args = [MYSQL, "-u", DB_USER]
    if DB_PASS:
        args.append("-p" + DB_PASS)
    return args + extra


def db(sql):
    out = subprocess.run(_args(["-N", "-B", DB_NAME, "-e", sql]),
                         capture_output=True, text=True)
    if out.returncode:
        raise RuntimeError(out.stderr)
    return [line.split("\t") for line in out.stdout.strip().splitlines() if line]


def run_sql(sql):
    subprocess.run(_args([DB_NAME, "-e", sql]), check=True)


def val(sql):
    r = db(sql)
    return r[0][0] if r else None


def check(name, cond, extra=""):
    (PASS if cond else FAIL).append(name)
    print(("  ok   " if cond else "  FAIL ") + name + (("  -> " + str(extra)) if (extra and not cond) else ""))


def english(session):
    session.cookies.set("tkl_lang", "en")
    return session


class User:
    def __init__(self, phone, pw="secret123", pin="481596"):
        self.s = english(requests.Session())
        self.phone, self.pw, self.pin = phone, pw, pin

    def tokens(self, path):
        html = self.s.get(BASE + "/" + path).text
        csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', html)
        once = re.search(r'name="once" value="([a-f0-9]+)"', html)
        return (csrf.group(1) if csrf else ""), (once.group(1) if once else None)

    def form(self, path, data):
        csrf, once = self.tokens(path)
        data = dict(data, csrf=csrf)
        if once:
            data["once"] = once
        return data

    def post(self, path, data):
        return self.s.post(BASE + "/" + path, data=self.form(path, data), allow_redirects=True)

    def get(self, path):
        return self.s.get(BASE + "/" + path)


def signup(u, first, last, nid, email, dob="1999-05-05", gender="Male"):
    return u.post("signup.php", {
        "Phone": u.phone, "Firstname": first, "Lastname": last, "Nid": nid,
        "Email": email, "Dob": dob, "Gender": gender,
        "Password": u.pw, "ConfirmPassword": u.pw,
        "Pin": u.pin, "PinConfirm": u.pin})


def login(u):
    return u.post("login.php", {"Phone": u.phone, "Password": u.pw})


def reset_db():
    if DB_NAME == "takalagbe":
        sys.exit("Refusing to wipe 'takalagbe'. Set TKL_DB to a scratch database.")
    run_sql("SET FOREIGN_KEY_CHECKS=0;"
            "TRUNCATE transactions; TRUNCATE notifications;"
                    "TRUNCATE login_attempts; TRUNCATE audit_log;"
                    "TRUNCATE favourites; TRUNCATE savings_goals;"
                    "TRUNCATE money_requests; TRUNCATE bill_payments;"
                    "TRUNCATE education_fee; TRUNCATE mobile_recharge;"
                    "TRUNCATE support_messages; TRUNCATE ledger_entries; TRUNCATE otp_codes; TRUNCATE sms_outbox; TRUNCATE risk_flags;"
                    "DELETE FROM account; DELETE FROM user;"
                    "UPDATE organizations SET total_received_amount=0;"
                    "UPDATE institutes SET total_received_amount=0;"
                    "UPDATE merchants SET total_received_amount=0;"
                    "UPDATE agent_details SET cash_in_amount=50000;"
                    "SET FOREIGN_KEY_CHECKS=1;")
    # the schema ships without an admin; this is the test fixture, password admin123
    run_sql("INSERT INTO admin (username, password_hash) VALUES "
            "('admin','$2y$12$2E8zfqahDXux.q98sbq01.N3lqsGxveByWV6p5YbgLbI5aHFw2/Ba') "
            "ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)")


SEEDED = {}


def seed_balance(phone, amount, limit=None):
    sql = "UPDATE account SET balance=%s WHERE phone='%s';" % (amount, phone)
    if limit is not None:
        sql += "UPDATE user SET daily_limit=%s WHERE phone='%s';" % (limit, phone)
    # a balance set by hand needs an opening entry, or the ledger would not match it
    sql += ("SET @d := (SELECT ROUND(balance*100) FROM account WHERE phone='{0}') - "
            "(SELECT COALESCE(SUM(amount_paisa),0) FROM ledger_entries WHERE account='wallet:{0}');"
            "INSERT INTO ledger_entries (trx_id, account, amount_paisa) SELECT 'OPENING','wallet:{0}',@d FROM DUAL WHERE @d<>0;"
            "INSERT INTO ledger_entries (trx_id, account, amount_paisa) SELECT 'OPENING','system:opening_equity',-@d FROM DUAL WHERE @d<>0;").format(phone)
    run_sql(sql)
    SEEDED[phone] = SEEDED.get(phone, 0) + float(amount) - _ledger_balance(phone)


def _ledger_balance(phone):
    total = 0.0
    for frm, to, amt, fee, cb in db("""SELECT transaction_from, transaction_to, amount, fee,
                                              cashback FROM transactions WHERE status='success'"""):
        if frm == phone:
            total += -float(amt) - float(fee) + float(cb)
        if to == phone:
            total += float(amt)
    return round(total, 2)


def main():
    print("\n=== resetting the database ===")
    reset_db()

    print("\n=== sign up and sign in ===")
    a = User("01711111111", pw="faiaz2026", pin="481596")
    b = User("01822222222", pw="rafid2026", pin="334455")
    c = User("01911111111", pw="nabila2026", pin="907152")

    signup(a, "Faiaz", "Abrar", "1234567890", "faiaz@test.com")
    signup(b, "Rafid", "Hasan", "1234567891", "rafid@test.com")
    signup(c, "Nabila", "Rahman", "1234567892", "nabila@test.com")
    check("three users created", val("SELECT COUNT(*) FROM user") == "3")
    check("every user has a wallet", val("SELECT COUNT(*) FROM account") == "3")
    check("passwords are hashed, never stored raw",
          val("SELECT password_hash FROM user WHERE phone='01711111111'").startswith("$2y$"))
    check("PINs are hashed too",
          val("SELECT pin_hash FROM user WHERE phone='01711111111'").startswith("$2y$"))

    r = signup(User("01711111111"), "Copy", "Cat", "9999999999", "copy@test.com")
    check("duplicate number is refused", "already registered" in r.text)

    u = User("01712345678")
    r = signup(u, "Too", "Young", "1234567899", "young@test.com", dob="2015-01-01")
    check("under 18 is refused", "at least 18" in r.text)

    r = login(a)
    check("sign in works", r.url.endswith("account.php"))
    bad = User("01711111111", pw="wrongpass")
    r = login(bad)
    check("wrong password is refused", "Wrong number or password" in r.text)

    login(b); login(c)

    print("\n=== putting money in ===")
    a.post("add_money.php", {"bank": "BRAC Bank", "amount": "20000", "pin": a.pin})
    b.post("add_money.php", {"bank": "City Bank", "amount": "8000", "pin": b.pin})
    c.post("cash_in.php", {"agent_id": "AG1001", "cash_in_amount": "5000", "pin": c.pin})
    check("A has 20000", val("SELECT balance FROM account WHERE phone='01711111111'") == "20000.00")
    check("B has 8000", val("SELECT balance FROM account WHERE phone='01822222222'") == "8000.00")
    check("C has 5000 after cash in", val("SELECT balance FROM account WHERE phone='01911111111'") == "5000.00")
    check("agent float went up",
          val("SELECT cash_in_amount FROM agent_details WHERE agent_id='AG1001'") == "55000.00")

    r = a.post("add_money.php", {"bank": "BRAC Bank", "amount": "99999", "pin": a.pin})
    check("add money cap is enforced", "cannot add more than" in r.text)
    r = a.post("add_money.php", {"bank": "BRAC Bank", "amount": "500", "pin": "000000"})
    check("add money needs the right PIN", "Wrong transaction PIN" in r.text)

    print("\n=== sending money ===")
    r = a.post("send_money.php", {"receiver_phone": "01822222222", "amount": "1500.75",
                                 "note": "lunch", "pin": a.pin, "save_favourite": "1"})
    check("transfer lands on a receipt", "receipt.php" in r.url)
    check("sender debited exactly",
          val("SELECT balance FROM account WHERE phone='01711111111'") == "18499.25")
    check("receiver credited exactly",
          val("SELECT balance FROM account WHERE phone='01822222222'") == "9500.75")
    check("balance after is recorded on the ledger row",
          val("SELECT sender_balance_after FROM transactions WHERE transaction_type='Send Money'") == "18499.25")
    check("favourite saved with the transfer",
          val("SELECT saved_phone FROM favourites WHERE owner_phone='01711111111'") == "01822222222")
    check("receiver was notified",
          val("SELECT COUNT(*) FROM notifications WHERE user_phone='01822222222' "
              "AND title='Money received'") == "1")
    check("sender got their own confirmation",
          val("SELECT COUNT(*) FROM notifications WHERE user_phone='01711111111' "
              "AND title='Send Money'") == "1")

    r = a.post("send_money.php", {"receiver_phone": "01711111111", "amount": "100", "pin": a.pin})
    check("cannot send to yourself", "your own account" in r.text)
    r = a.post("send_money.php", {"receiver_phone": "01700000000", "amount": "100", "pin": a.pin})
    check("unregistered number is refused", "not registered" in r.text)
    r = c.post("send_money.php", {"receiver_phone": "01711111111", "amount": "999999", "pin": c.pin})
    check("per transfer cap is enforced", "cannot send more than" in r.text)
    r = c.post("send_money.php", {"receiver_phone": "01711111111", "amount": "24000", "pin": c.pin})
    check("cannot send money you do not have", "Insufficient balance" in r.text)
    check("the refusal is written to the ledger",
          int(val("SELECT COUNT(*) FROM transactions WHERE status='failed'")) >= 1)

    print("\n=== charges and cashback ===")
    before = float(val("SELECT balance FROM account WHERE phone='01711111111'"))
    a.post("cash_out.php", {"agent_id": "AG1002", "cash_out_amount": "2000", "pin": a.pin})
    after = float(val("SELECT balance FROM account WHERE phone='01711111111'"))
    check("cash out takes amount plus 1.85 percent",
          abs((before - after) - (2000 + 37.00)) < 0.001, before - after)

    before = after
    a.post("mobile_recharge.php", {"rechargePhoneNumber": "01712345678",
                                  "rechargeAmount": "500", "connection": "Prepaid", "pin": a.pin})
    after = float(val("SELECT balance FROM account WHERE phone='01711111111'"))
    check("recharge gives one percent back", abs((before - after) - (500 - 5)) < 0.001, before - after)
    check("operator detected from the prefix",
          val("SELECT operator FROM mobile_recharge") == "Grameenphone")

    before = after
    a.post("pay_merchant.php", {"merchant_id": "M103", "amount": "1000",
                           "reference": "table 7", "pin": a.pin})
    after = float(val("SELECT balance FROM account WHERE phone='01711111111'"))
    check("merchant cashback applied", abs((before - after) - (1000 - 20)) < 0.001, before - after)
    check("merchant total updated",
          val("SELECT total_received_amount FROM merchants WHERE merchant_id='M103'") == "1000.00")

    before = after
    a.post("electricity_bills.php", {"organization_id": "444", "consumer_no": "MTR-9981",
                                     "amount": "1200", "month": LAST_MONTH, "pin": a.pin})
    after = float(val("SELECT balance FROM account WHERE phone='01711111111'"))
    check("bill takes a flat 5 charge", abs((before - after) - 1205) < 0.001, before - after)
    r = a.post("electricity_bills.php", {"organization_id": "444", "consumer_no": "MTR-9981",
                                         "amount": "1200", "month": LAST_MONTH, "pin": a.pin})
    check("the same bill cannot be paid twice", "already paid" in r.text)

    a.post("education_fee.php", {"institute_id": "555", "student_id": "21301234",
                                 "student_name": "faiaz abrar", "semester": SEMESTER,
                                 "amount": "3000", "pin": a.pin})
    check("institute total updated",
          val("SELECT total_received_amount FROM institutes WHERE institute_id='555'") == "3000.00")
    r = a.post("education_fee.php", {"institute_id": "555", "student_id": "21301234",
                                     "student_name": "faiaz abrar", "semester": SEMESTER,
                                     "amount": "3000", "pin": a.pin})
    check("the same semester cannot be paid twice", "already been paid" in r.text)

    print("\n=== limits and velocity ===")
    d = User("01313131313", pw="limit2026", pin="112233")
    signup(d, "Limit", "Test", "1234567893", "limit@test.com"); login(d)
    seed_balance("01313131313", 50000, limit=3000)
    d.post("send_money.php", {"receiver_phone": "01711111111", "amount": "2500", "pin": d.pin})
    r = d.post("send_money.php", {"receiver_phone": "01711111111", "amount": "1000", "pin": d.pin})
    check("daily limit blocks the transfer that would cross it", "daily limit" in r.text)
    check("the balance was not touched by the blocked transfer",
          val("SELECT balance FROM account WHERE phone='01313131313'") == "47500.00")

    print("\n=== savings goals ===")
    a.post("savings.php", {"action": "create", "title": "New laptop",
                           "target_amount": "60000",
                           "deadline": (date.today() + timedelta(days=90)).isoformat()})
    gid = val("SELECT id FROM savings_goals WHERE phone='01711111111'")
    before = float(val("SELECT balance FROM account WHERE phone='01711111111'"))
    a.post("savings.php", {"action": "deposit", "goal_id": gid, "amount": "2000", "pin": a.pin})
    check("saving moves money out of the spendable balance",
          abs(float(val("SELECT balance FROM account WHERE phone='01711111111'")) - (before - 2000)) < 0.001)
    check("the goal holds it", val("SELECT saved_amount FROM savings_goals WHERE id=%s" % gid) == "2000.00")
    r = a.post("savings.php", {"action": "withdraw", "goal_id": gid, "amount": "9999", "pin": a.pin})
    check("cannot take out more than the goal holds", "only holds" in r.text)
    a.post("savings.php", {"action": "close", "goal_id": gid})
    check("closing a goal returns the money",
          abs(float(val("SELECT balance FROM account WHERE phone='01711111111'")) - before) < 0.001)

    print("\n=== requests and split bill ===")
    a.post("requests.php", {"action": "request", "from_phone": "01822222222",
                            "amount": "300", "note": "chai"})
    rid = val("SELECT id FROM money_requests WHERE requester_phone='01711111111'")
    r = b.post("send_money.php", {"receiver_phone": "01711111111", "amount": "300",
                                 "pin": b.pin, "request_id": rid})
    check("paying a request closes it",
          val("SELECT status FROM money_requests WHERE id=%s" % rid) == "paid")

    a.post("requests.php", {"action": "split", "total": "1200",
                            "people": "01822222222, 01911111111", "split_note": "dinner"})
    shares = db("SELECT amount FROM money_requests WHERE split_group IS NOT NULL")
    check("split creates one request per person", len(shares) == 2, shares)
    check("each share is the total divided three ways",
          all(s[0] == "400.00" for s in shares), shares)

    r = a.post("requests.php", {"action": "request", "from_phone": "01711111111", "amount": "50"})
    check("cannot request money from yourself", "from yourself" in r.text)

    print("\n=== security ===")
    fresh = english(requests.Session())
    r = fresh.get(BASE + "/account.php", allow_redirects=False)
    check("dashboard needs a session", r.status_code == 302 and "login" in r.headers.get("Location", ""))
    r = fresh.get(BASE + "/admin_dashboard.php", allow_redirects=False)
    check("admin needs a session", r.status_code == 302 and "admin_login" in r.headers.get("Location", ""))

    r = a.s.post(BASE + "/send_money.php", data={"receiver_phone": "01822222222",
                 "amount": "100", "pin": a.pin, "csrf": "forged"})
    check("a forged CSRF token is rejected", r.status_code == 400)

    injected = "01822222222' OR '1'='1"
    r = a.post("send_money.php", {"receiver_phone": injected, "amount": "10", "pin": a.pin})
    check("SQL injection in a form field does nothing", "valid 11 digit" in r.text)
    r = a.get("history.php?q=" + requests.utils.quote("' OR 1=1 -- "))
    check("SQL injection in the search box does nothing", r.status_code == 200 and "Fatal" not in r.text)
    check("the user table is still there", val("SELECT COUNT(*) FROM user") is not None)

    xss = '<script>alert(1)</script>'
    a.post("send_money.php", {"receiver_phone": "01822222222", "amount": "50",
                             "note": xss, "pin": a.pin})
    r = a.get("history.php")
    check("a script tag in a note is escaped, not executed", "<script>alert(1)</script>" not in r.text)

    victim = User("01414141414", pw="victim2026", pin="778899")
    signup(victim, "Pin", "Victim", "1234567894", "victim@test.com"); login(victim)
    seed_balance("01414141414", 5000)
    for _ in range(5):
        victim.post("send_money.php", {"receiver_phone": "01711111111",
                                      "amount": "100", "pin": "000000"})
    check("five wrong PINs freeze the account",
          val("SELECT status FROM user WHERE phone='01414141414'") == "frozen")

    locked = User("01515151515", pw="whatever")
    for _ in range(6):
        login(locked)
    r = login(locked)
    check("repeated bad sign ins lock the number", "Too many failed attempts" in r.text)

    stranger_trx = val("SELECT trx_id FROM transactions "
                       "WHERE transaction_from='01822222222' AND transaction_to='01711111111' "
                       "AND status='success' LIMIT 1")
    r = c.get("receipt.php?id=" + str(stranger_trx))
    check("you cannot open someone else's receipt",
          r.status_code == 404 and "Nothing here" in r.text, r.status_code)
    r = a.get("receipt.php?id=" + str(stranger_trx))
    check("but a party to it can", r.status_code == 200 and stranger_trx in r.text)

    print("\n=== two transfers at the same moment ===")
    seed_balance("01911111111", 1000, limit=100000)
    results = []
    def race():
        s = User("01911111111", pw="nabila2026", pin="907152")
        login(s)
        rr = s.post("send_money.php", {"receiver_phone": "01711111111",
                                      "amount": "800", "pin": s.pin})
        results.append("receipt.php" in rr.url)
    threads = [threading.Thread(target=race) for _ in range(2)]
    for t in threads: t.start()
    for t in threads: t.join()
    bal = float(val("SELECT balance FROM account WHERE phone='01911111111'"))
    check("only one of two racing transfers went through", sum(results) == 1, results)
    check("the balance never went negative", bal >= 0, bal)
    check("the balance is exactly right", abs(bal - 200) < 0.001, bal)

    print("\n=== the data still makes sense ===")
    check("no balance is negative anywhere",
          val("SELECT COUNT(*) FROM account WHERE balance < 0") == "0")
    check("every transaction id is unique",
          val("SELECT COUNT(*) FROM transactions") ==
          val("SELECT COUNT(DISTINCT trx_id) FROM transactions"))

    print("\n=== admin console ===")
    ad = User("admin")
    r = ad.post("admin_login.php", {"username": "admin", "password": "admin123"})
    check("admin can sign in", r.url.endswith("admin_dashboard.php"))
    r = ad.post("admin_users.php", {"action": "unfreeze", "phone": "01414141414"})
    check("admin can reopen a frozen account",
          val("SELECT status FROM user WHERE phone='01414141414'") == "active")
    check("the unfreeze is in the audit log",
          int(val("SELECT COUNT(*) FROM audit_log WHERE action='user_unfreeze'")) >= 1)

    victim2 = User("01414141414", pw="victim2026", pin="778899")
    check("the reopened user can sign in again", login(victim2).url.endswith("account.php"))

    print("\n=== every page renders ===")
    pages = ["account.php", "send_money.php", "add_money.php", "cash_in.php", "cash_out.php",
             "mobile_recharge.php", "pay_merchant.php", "pay_bill.php", "electricity_bills.php",
             "gas_bills.php", "water_bills.php", "internet_bills.php", "education_fee.php",
             "history.php", "insights.php", "statement.php", "savings.php", "requests.php",
             "favourites.php", "notifications.php", "profile.php", "qr.php",
             "support.php", "currency.php", "about.php"]
    broken = []
    for p in pages:
        rr = a.get(p)
        if rr.status_code != 200 or any(x in rr.text for x in
                ("Fatal error", "Parse error", "Warning:", "Deprecated:", "Notice:")):
            broken.append(p)
    check("all %d customer pages render cleanly" % len(pages), not broken, broken)

    admin_pages = ["admin_dashboard.php", "admin_users.php", "admin_merchants.php",
                   "admin_institutes.php", "admin_support.php", "admin_audit.php"]
    broken = []
    for p in admin_pages:
        rr = ad.get(p)
        if rr.status_code != 200 or any(x in rr.text for x in
                ("Fatal error", "Parse error", "Warning:", "Deprecated:", "Notice:")):
            broken.append(p)
    check("all %d admin pages render cleanly" % len(admin_pages), not broken, broken)

    r = a.get("statement.php?format=csv")
    check("the CSV statement downloads", "text/csv" in r.headers.get("Content-Type", ""))
    check("the CSV has a row per transaction", r.text.count("TKL") >= 5)

    r = a.get("qr.php")
    check("the QR code is drawn inline as SVG", "<svg" in r.text and "viewBox" in r.text)


    print("\n=== awkward inputs ===")

    ad0 = User("adminprobe")
    r = ad0.post("admin_login.php",
                 {"username": "administrator-with-a-long-name", "password": "nope"})
    check("a very long admin username is refused cleanly",
          r.status_code == 200 and "Wrong username" in r.text, r.status_code)

    long_title = "Emergency fund for the whole family"
    a.post("savings.php", {"action": "create", "title": long_title,
                           "target_amount": "100000"})
    gid = val("SELECT id FROM savings_goals ORDER BY id DESC LIMIT 1")
    before = float(val("SELECT balance FROM account WHERE phone='01711111111'"))
    a.post("savings.php", {"action": "deposit", "goal_id": gid,
                           "amount": "500", "pin": a.pin})
    after = float(val("SELECT balance FROM account WHERE phone='01711111111'"))
    check("a goal with a long title still takes a deposit",
          abs((before - after) - 500) < 0.001, before - after)
    check("the long counterparty is stored in full",
          (val("SELECT transaction_to FROM transactions "
               "WHERE transaction_type='Savings' ORDER BY id DESC LIMIT 1") or "")
          == "Savings: " + long_title)
    a.post("savings.php", {"action": "close", "goal_id": gid})

    a.post("pay_merchant.php", {"merchant_id": "M104", "amount": "300", "pin": a.pin})
    check("a merchant payment keeps the merchant's category",
          val("SELECT category FROM transactions WHERE transaction_to='Star Kabab' "
              "ORDER BY id DESC LIMIT 1") == "Food")

    before_rows = int(val("SELECT COUNT(*) FROM transactions "
                          "WHERE transaction_to='01822222222'"))
    a.post("mobile_recharge.php", {"rechargePhoneNumber": "01822222222",
                                  "rechargeAmount": "100",
                                  "connection": "Prepaid", "pin": a.pin})
    after_rows = int(val("SELECT COUNT(*) FROM transactions "
                         "WHERE transaction_to='01822222222'"))
    check("recharging a registered number does not touch their ledger",
          after_rows == before_rows, (before_rows, after_rows))
    recharge_trx = val("SELECT trx_id FROM transactions "
                       "WHERE transaction_type='Mobile Recharge' ORDER BY id DESC LIMIT 1")
    r = b.get("receipt.php?id=" + str(recharge_trx))
    check("and they cannot open the payer's recharge receipt", r.status_code == 404,
          r.status_code)

    failed_before = int(val("SELECT COUNT(*) FROM transactions WHERE status='failed'"))
    c.post("send_money.php", {"receiver_phone": "01822222222", "amount": "24000",
                             "pin": c.pin})
    failed_after = int(val("SELECT COUNT(*) FROM transactions WHERE status='failed'"))
    check("a refused transfer is written to the ledger too",
          failed_after == failed_before + 1, (failed_before, failed_after))

    poor = User("01313000001", pw="poor2026", pin="221133")
    signup(poor, "Velocity", "Probe", "1234567895", "velocity@test.com")
    login(poor)
    seed_balance("01313000001", 5000)
    for _ in range(11):
        poor.post("send_money.php", {"receiver_phone": "01711111111",
                                    "amount": "999999", "pin": poor.pin})
    r = poor.post("send_money.php", {"receiver_phone": "01711111111",
                                    "amount": "100", "pin": poor.pin})
    check("failed attempts do not trip the velocity brake",
          "receipt.php" in r.url, r.url)

    longname = User("01313000002", pw="longer2026", pin="553311")
    signup(longname, "Mohammad" * 5, "Chowdhury" * 5, "1234567896", "long@test.com")
    login(longname)
    seed_balance("01313000002", 3000)
    r = longname.post("send_money.php", {
        "receiver_phone": "01711111111", "amount": "150",
        "note": "x" * 120, "pin": longname.pin, "save_favourite": "1"})
    check("a very long name and note still complete the transfer",
          "receipt.php" in r.url, r.url)
    check("and the favourite is saved without overflowing",
          val("SELECT COUNT(*) FROM favourites WHERE owner_phone='01313000002'") == "1")

    fks = int(val("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS "
                  "WHERE CONSTRAINT_SCHEMA='" + DB_NAME + "' AND CONSTRAINT_TYPE='FOREIGN KEY'"))
    check("the schema declares its relationships as real foreign keys", fks >= 10, fks)

    org_total = float(val("SELECT total_received_amount FROM organizations "
                          "WHERE organization_id='444'") or 0)
    paid = float(val("SELECT COALESCE(SUM(amount),0) FROM bill_payments "
                     "WHERE organization_id='444'") or 0)
    check("the trigger keeps the biller total in step with its payments",
          abs(org_total - paid) < 0.001, (org_total, paid))

    print("\n=== v2 audit regressions ===")

    def balance(u):
        return float(val("SELECT balance FROM account WHERE phone='%s'" % u.phone))

    def failed_count():
        return int(val("SELECT COUNT(*) FROM transactions WHERE status='failed'"))

    seed_balance(a.phone, 30000, limit=100000)
    seed_balance(b.phone, 30000, limit=100000)
    seed_balance(c.phone, 30000, limit=100000)

    before = balance(a)
    data = a.form("mobile_recharge.php", {"rechargePhoneNumber": a.phone, "rechargeAmount": "99",
                                         "connection": "Prepaid", "pin": a.pin})
    a.s.post(BASE + "/mobile_recharge.php", data=data)
    r = a.s.post(BASE + "/mobile_recharge.php", data=data)
    check("a replayed recharge is refused", r.status_code == 409, r.status_code)
    check("and the recharge was only charged once", abs((before - balance(a)) - 98.01) < 0.001,
          before - balance(a))

    for page, fields in [("gas_bills.php", {"organization_id": "111", "consumer_no": "TGL-1001",
                                            "amount": "1080", "month": LAST_MONTH}),
                         ("education_fee.php", {"institute_id": "556", "student_id": "2106001",
                                                "student_name": "rafid hasan", "semester": SEMESTER,
                                                "amount": "5000"})]:
        data = b.form(page, dict(fields, pin=b.pin))
        b.s.post(BASE + "/" + page, data=data)
        r = b.s.post(BASE + "/" + page, data=data)
        check("a replayed %s post is refused" % page, r.status_code == 409, r.status_code)

    a.post("requests.php", {"action": "request", "from_phone": b.phone, "amount": "350",
                            "note": "kacchi at Sultans Dine"})
    rid = val("SELECT id FROM money_requests WHERE requester_phone='%s' AND amount=350 "
              "ORDER BY id DESC LIMIT 1" % a.phone)
    r = b.post("send_money.php?request=%s" % rid, {"receiver_phone": c.phone, "amount": "10",
                                                   "pin": b.pin, "request_id": rid})
    check("sending ten taka to someone else does not settle a request",
          val("SELECT status FROM money_requests WHERE id=%s" % rid) == "pending")
    check("and the page says what the request was for", "That request is for" in r.text)
    b.post("send_money.php?request=%s" % rid, {"receiver_phone": a.phone, "amount": "350",
                                              "pin": b.pin, "request_id": rid})
    check("paying the right person the right amount settles it",
          val("SELECT status FROM money_requests WHERE id=%s" % rid) == "paid")

    n = failed_count()
    poor = User("01313000003", pw="poorer2026", pin="662244")
    signup(poor, "Declined", "Probe", "1234567897", "declined@test.com")
    login(poor)
    seed_balance(poor.phone, 500)
    poor.post("cash_out.php", {"agent_id": "AG1001", "cash_out_amount": "2000", "pin": poor.pin})
    poor.post("gas_bills.php", {"organization_id": "112", "consumer_no": "KGD-2002", "amount": "900",
                                "month": LAST_MONTH, "pin": poor.pin})
    poor.post("pay_merchant.php", {"merchant_id": "M102", "amount": "800", "pin": poor.pin})
    check("declined cash out, bill and payment are all on the ledger", failed_count() == n + 3,
          (n, failed_count()))

    yesterday = (TODAY - timedelta(days=1)).isoformat()
    r = a.get("statement.php?format=csv&from=%s&to=%s"
              % ((TODAY - timedelta(days=30)).isoformat(), yesterday))
    closing = [row for row in csv.reader(r.text.splitlines()) if row[:1] == ["Closing balance"]]
    check("a statement that ends yesterday closes on yesterday's balance, not today's",
          closing == [["Closing balance", "0.00"]], closing)

    c.post("send_money.php", {"receiver_phone": a.phone, "amount": "25000", "pin": c.pin})
    c.post("send_money.php", {"receiver_phone": a.phone, "amount": "9000", "pin": c.pin})
    r = c.get("statement.php?format=csv")
    check("declined attempts are left out of the statement", ",failed" not in r.text)

    r1 = a.get("statement.php?from=zzz&to=yyy")
    r2 = a.get("history.php?from=not-a-date&to=2026-13-45")
    check("nonsense dates fall back to a sensible period",
          r1.status_code == 200 and r2.status_code == 200 and "1970" not in r1.text)

    saver = User("01313000004", pw="saver2026", pin="771155")
    signup(saver, "Saving", "Probe", "1234567898", "saver@test.com")
    login(saver)
    seed_balance(saver.phone, 10000, limit=5000)
    saver.post("savings.php", {"action": "create", "title": "Eid", "target_amount": "8000"})
    gid = val("SELECT id FROM savings_goals WHERE phone='%s'" % saver.phone)
    saver.post("savings.php", {"action": "deposit", "goal_id": gid, "amount": "4500", "pin": saver.pin})
    r = saver.post("send_money.php", {"receiver_phone": a.phone, "amount": "1000", "pin": saver.pin})
    check("money moved into savings does not use up the daily sending limit",
          "receipt.php" in r.url, r.url)

    def questions():
        return int(val("SELECT VARIABLE_VALUE FROM information_schema.GLOBAL_STATUS "
                       "WHERE VARIABLE_NAME='QUESTIONS'"))
    q0 = questions(); a.get("statement.php?from=2000-01-01&to=2000-01-31"); empty = questions() - q0
    q0 = questions(); a.get("statement.php"); full = questions() - q0
    rows = int(val("SELECT COUNT(*) FROM transactions WHERE (transaction_from='%s' OR transaction_to='%s') "
                   "AND status='success'" % (a.phone, a.phone)))
    check("a statement costs the same number of queries whether it has 0 or %d rows" % rows,
          full - empty <= 1, (empty, full))

    out = subprocess.run(_args([DB_NAME, "-e",
                                "UPDATE agent_details SET cash_in_amount=-1 WHERE agent_id='AG1001'"]),
                         capture_output=True, text=True)
    check("the database itself refuses a negative agent float", out.returncode != 0)

    def race(jobs):
        gate = threading.Barrier(len(jobs))
        def go(u, page, data):
            gate.wait()
            u.s.post(BASE + "/" + page, data=data)
        ts = [threading.Thread(target=go, args=j) for j in jobs]
        [t.start() for t in ts]
        [t.join() for t in ts]

    run_sql("UPDATE agent_details SET cash_in_amount=1000 WHERE agent_id='AG1003'")
    race([(u, "cash_out.php", u.form("cash_out.php", {"agent_id": "AG1003", "cash_out_amount": "800",
                                                        "pin": u.pin})) for u in (a, b, c)])
    check("three cash outs at once cannot take more than the agent holds",
          val("SELECT cash_in_amount FROM agent_details WHERE agent_id='AG1003'") == "200.00",
          val("SELECT cash_in_amount FROM agent_details WHERE agent_id='AG1003'"))

    race([(u, "water_bills.php", u.form("water_bills.php", {
        "organization_id": "224", "consumer_no": "KWASA-7007", "amount": "600",
        "month": LAST_MONTH, "pin": u.pin})) for u in (a, b, c)])
    check("three people paying one bill at once pay it once",
          val("SELECT COUNT(*) FROM bill_payments WHERE consumer_no='KWASA-7007'") == "1")

    for sid in ("NIC-7781", "NIC-7782", "NIC-7783"):
        race([(u, "education_fee.php", u.form("education_fee.php", {
            "institute_id": "558", "student_id": sid, "student_name": "sadia islam",
            "semester": SEMESTER, "amount": "1000", "pin": u.pin})) for u in (a, b, c)])
    check("three people paying one semester fee at once pay it once",
          val("SELECT COUNT(*) FROM education_fee WHERE student_id LIKE 'NIC-778%'") == "3")
    check("and nobody lost money to the ones that were refused",
          int(val("SELECT COUNT(*) FROM transactions WHERE status='success' "
                  "AND note LIKE '%NIC-778%'")) == 3)

    if "Apache" in fresh.get(BASE + "/login.php").headers.get("Server", ""):
        r = fresh.get(BASE + "/takalagbe.sql")
        check("the schema file cannot be downloaded", r.status_code == 404, r.status_code)
        r = fresh.get(BASE + "/config/config.php")
        check("the config folder is not reachable", r.status_code == 404, r.status_code)
        r = fresh.get(BASE + "/no-such-page.php")
        check("an unknown address gets the app's own 404",
              r.status_code == 404 and "Nothing here" in r.text, r.status_code)
    else:
        print("  skip file access checks: .htaccess needs Apache")

    a.get("logout.php")
    check("opening logout.php as a link does not sign you out",
          a.s.get(BASE + "/account.php", allow_redirects=False).status_code == 200)
    csrf, _ = a.tokens("account.php")
    a.s.post(BASE + "/logout.php", data={"csrf": csrf})
    check("the sign out button does",
          a.s.get(BASE + "/account.php", allow_redirects=False).status_code == 302)

    r = saver.get("insights.php")
    check("insights do not count money moved into savings as spending",
          '<ul class="legend">' in r.text
          and "Savings" not in r.text.split('<ul class="legend">')[1].split("</ul>")[0])

    money_pages = ["send_money.php", "add_money.php", "cash_in.php", "cash_out.php", "mobile_recharge.php",
                   "pay_merchant.php", "electricity_bills.php", "education_fee.php"]
    no_pin = [p for p in money_pages
              if not re.search(r'<input class="pin" type="password" id="\w+" name="pin"', b.get(p).text)
              or 'type="hidden" name="pin"' in b.get(p).text]
    check("every money form posts its PIN from a real field, not one filled in by script", not no_pin, no_pin)

    dialogs = {"requests.php": ["askMoney", "splitBill"], "savings.php": ["newGoal"], "favourites.php": ["addFav"]}
    missing = [(p, d) for p, ids in dialogs.items() for d in ids
               if 'href="#%s"' % d not in b.get(p).text or '<dialog id="%s"' % d not in b.get(p).text]
    check("every dialog opens from a plain link to its id", not missing, missing)
    check("no inline handler is needed to open anything",
          not any("openModal(" in b.get(p).text for p in dialogs))

    check("history rows are links to their receipts", 'href="receipt.php?id=' in b.get("history.php").text)
    check("the support page does not list a real company's helpline", "16247" not in b.get("support.php").text)

    print("\n=== the books ===")
    check("the whole ledger adds up to zero", val("SELECT COALESCE(SUM(amount_paisa),0) FROM ledger_entries") == "0")
    check("every transaction's entries add up to zero",
          val("SELECT COUNT(*) FROM (SELECT trx_id FROM ledger_entries GROUP BY trx_id HAVING SUM(amount_paisa)<>0) x") == "0")
    unmatched = db("SELECT a.phone FROM account a LEFT JOIN (SELECT account, SUM(amount_paisa) s FROM ledger_entries "
                   "GROUP BY account) l ON l.account=CONCAT('wallet:',a.phone) WHERE ROUND(a.balance*100)<>COALESCE(l.s,0)")
    check("every wallet balance equals its ledger entries", not unmatched, unmatched[:3])
    check("fee revenue on the books equals the fees charged",
          val("SELECT COALESCE(SUM(amount_paisa),0) FROM ledger_entries WHERE account='system:fee_revenue'") ==
          val("SELECT COALESCE(ROUND(SUM(fee)*100),0) FROM transactions WHERE status='success'"))
    check("cashback paid out is on the books as an expense",
          val("SELECT COALESCE(-SUM(amount_paisa),0) FROM ledger_entries WHERE account='system:cashback_expense'") ==
          val("SELECT COALESCE(ROUND(SUM(cashback)*100),0) FROM transactions WHERE status='success'"))
    check("a successful transfer with no entries does not exist",
          val("SELECT COUNT(*) FROM transactions t WHERE status IN ('success','reversed') "
              "AND NOT EXISTS (SELECT 1 FROM ledger_entries l WHERE l.trx_id=t.trx_id)") == "0")

    seed_balance(c.phone, 5000)
    c.post("cash_out.php", {"agent_id": "AG1001", "cash_out_amount": "1234.56", "pin": c.pin})
    check("a charge is rounded to the nearest paisa, never lost in floating point",
          val("SELECT fee FROM transactions WHERE amount=1234.56 AND transaction_type='Cash Out'") == "22.84")

    out = subprocess.run(_args([DB_NAME, "-e", "UPDATE savings_goals SET saved_amount=-1 LIMIT 1"]),
                         capture_output=True, text=True)
    check("the database refuses a negative saved amount", out.returncode != 0)
    out = subprocess.run(_args([DB_NAME, "-e", "DELETE FROM user WHERE phone='%s'" % b.phone]),
                         capture_output=True, text=True)
    check("a person with bill payments cannot be deleted, so the records stay", out.returncode != 0)

    print("\n=== sessions, codes and limits ===")
    s1 = User("01519000001", pw="session2026", pin="246813")
    signup(s1, "Two", "Devices", "1234567001", "devices@test.com")
    login(s1)
    s2 = User(s1.phone, pw=s1.pw, pin=s1.pin)
    login(s2)
    s1.post("profile.php", {"action": "password", "current_password": s1.pw,
                            "new_password": "newsession2026", "confirm_password": "newsession2026"})
    check("changing the password signs out the other device",
          s2.s.get(BASE + "/account.php", allow_redirects=False).status_code == 302)
    check("and keeps this device signed in",
          s1.s.get(BASE + "/account.php", allow_redirects=False).status_code == 200)

    r = signup(User("01519000002", pw="short1"), "Short", "Pass", "1234567002", "short@test.com")
    check("a password under 8 characters is refused at sign up", "at least 8" in r.text)

    fresh_reset = User(s1.phone)
    r = fresh_reset.post("reset_password.php", {"Phone": s1.phone, "Nid": "1234567001", "Dob": "1999-05-05"})
    check("the right details send a code instead of resetting at once",
          "6 digit code" in r.text and int(val("SELECT COUNT(*) FROM sms_outbox WHERE phone='%s'" % s1.phone)) == 1)
    check("the code is stored only as a hash",
          val("SELECT code_hash FROM otp_codes WHERE phone='%s'" % s1.phone).startswith("$2y$"))
    r = fresh_reset.post("reset_password.php", {"Code": "000000", "NewPassword": "resetpass2026", "ConfirmPassword": "resetpass2026"})
    check("a wrong code changes nothing", "wrong or has run out" in r.text)
    code = re.search(r"code (\d{6})", val("SELECT body FROM sms_outbox WHERE phone='%s' ORDER BY id DESC LIMIT 1" % s1.phone)).group(1)
    r = fresh_reset.post("reset_password.php", {"Code": code, "NewPassword": "resetpass2026", "ConfirmPassword": "resetpass2026"})
    check("the right code sets the new password", "Your password has been changed" in r.text)
    check("and ends the session that was still open",
          s1.s.get(BASE + "/account.php", allow_redirects=False).status_code == 302)
    check("and the code cannot be used again", val("SELECT COUNT(*) FROM otp_codes WHERE phone='%s'" % s1.phone) == "0")

    slow = User("01519000003", pw="slowguess2026", pin="135790")
    signup(slow, "Slow", "Guesser", "1234567003", "slow@test.com")
    login(slow)
    run_sql("INSERT INTO login_attempts (kind, identifier, ip, successful, attempted_at) VALUES " +
            ",".join("('pin','%s','1.2.3.4',0,NOW() - INTERVAL %d MINUTE)" % (slow.phone, 30 + 60 * k) for k in range(9)))
    seed_balance(slow.phone, 1000)
    slow.post("send_money.php", {"receiver_phone": a.phone, "amount": "10", "pin": "000000"})
    check("ten wrong PINs in a day freeze the account, however slowly they come",
          val("SELECT status FROM user WHERE phone='%s'" % slow.phone) == "frozen")

    splitter = User("01519000004", pw="splitter2026", pin="864209")
    signup(splitter, "Odd", "Split", "1234567004", "split@test.com")
    login(splitter)
    splitter.post("requests.php", {"action": "split", "total": "100", "people": "%s, %s" % (b.phone, c.phone),
                                   "split_note": "three ways"})
    shares = [r[0] for r in db("SELECT amount FROM money_requests WHERE requester_phone='%s'" % splitter.phone)]
    check("a split never asks for more than the bill: 100 three ways is 33.33 each from the others",
          shares == ["33.33", "33.33"], shares)

    print("\n=== risk flags and disputes ===")
    payee = User("01519000005", pw="payee2026", pin="975310")
    signup(payee, "New", "Payee", "1234567005", "payee@test.com")
    sender = User("01519000006", pw="sender2026", pin="531975")
    signup(sender, "Big", "Sender", "1234567006", "sender@test.com")
    login(sender)
    seed_balance(sender.phone, 40000, limit=100000)
    sender.post("send_money.php", {"receiver_phone": payee.phone, "amount": "12000", "pin": sender.pin})
    first = val("SELECT trx_id FROM transactions WHERE transaction_to='%s' AND amount=12000 ORDER BY id LIMIT 1" % payee.phone)
    check("a large first payment to someone new is flagged",
          val("SELECT status FROM risk_flags WHERE trx_id='%s' AND rule='big_new_payee'" % first) == "open")
    check("the payment itself still went through",
          val("SELECT status FROM transactions WHERE trx_id='%s'" % first) == "success")
    sender.post("send_money.php", {"receiver_phone": payee.phone, "amount": "12000", "pin": sender.pin})
    second = val("SELECT trx_id FROM transactions WHERE transaction_to='%s' AND amount=12000 ORDER BY id DESC LIMIT 1" % payee.phone)
    check("the second payment to the same person is not flagged as new",
          val("SELECT COUNT(*) FROM risk_flags WHERE trx_id='%s' AND rule='big_new_payee'" % second) == "0")
    adr = User("admin")
    adr.post("admin_login.php", {"username": "admin", "password": "admin123"})
    check("the risk page lists the flag", 'data-flag="big_new_payee"' in adr.get("admin_risk.php").text)
    fid = val("SELECT id FROM risk_flags WHERE trx_id='%s'" % first)
    adr.post("admin_risk.php", {"id": fid, "action": "clear"})
    check("an admin can clear it, and that is audited",
          val("SELECT status FROM risk_flags WHERE id=%s" % fid) == "cleared"
          and int(val("SELECT COUNT(*) FROM audit_log WHERE action='risk_cleared'")) == 1)
    check("a customer cannot open the risk page", sender.s.get(BASE + "/admin_risk.php", allow_redirects=False).status_code == 302)

    check("a receipt offers to report a problem", "support.php?trx=%s" % first in sender.get("receipt.php?id=%s" % first).text)
    check("the support form names the payment", "data-dispute" in sender.get("support.php?trx=%s" % first).text)
    sender.post("support.php?trx=%s" % first, {"message": "I sent this to the wrong number by mistake.", "trx_id": first})
    check("the ticket is tied to the payment",
          val("SELECT trx_id FROM support_messages WHERE user_phone='%s' ORDER BY id DESC LIMIT 1" % sender.phone) == first)
    other = val("SELECT trx_id FROM transactions WHERE transaction_from='%s' AND status='success' LIMIT 1" % c.phone)
    r = sender.post("support.php", {"message": "Disputing someone else's payment here.", "trx_id": other})
    check("someone else's payment cannot be disputed", "not found in your history" in r.text)

    print("\n=== reversing a transfer ===")
    ad = User("admin")
    ad.post("admin_login.php", {"username": "admin", "password": "admin123"})
    check("the ledger page says the books balance", 'data-ledger="balanced"' in ad.get("admin_ledger.php").text)
    seed_balance(b.phone, 3000)
    b.post("send_money.php", {"receiver_phone": a.phone, "amount": "700", "pin": b.pin})
    tid = val("SELECT trx_id FROM transactions WHERE transaction_type='Send Money' AND transaction_from='%s' "
              "AND amount=700 ORDER BY id DESC LIMIT 1" % b.phone)
    a_before = val("SELECT balance FROM account WHERE phone='%s'" % a.phone)
    r = ad.post("admin_ledger.php", {"trx_id": tid, "reason": "Sent to the wrong person"})
    check("a reversal marks the original and moves the money back",
          val("SELECT status FROM transactions WHERE trx_id='%s'" % tid) == "reversed"
          and val("SELECT balance FROM account WHERE phone='%s'" % b.phone) == "3000.00", r.url)
    check("the receiver gave back exactly that amount",
          abs(float(a_before) - float(val("SELECT balance FROM account WHERE phone='%s'" % a.phone)) - 700) < 0.001)
    r = ad.post("admin_ledger.php", {"trx_id": tid, "reason": "Trying it again"})
    check("a transfer cannot be reversed twice", "Only a successful transaction" in r.text)
    bill = val("SELECT trx_id FROM transactions WHERE transaction_type='Bill Pay' AND status='success' LIMIT 1")
    r = ad.post("admin_ledger.php", {"trx_id": bill, "reason": "Want the money back"})
    check("a bill payment cannot be reversed from here", "Only Send Money" in r.text)
    check("the reversal is in the audit log", int(val("SELECT COUNT(*) FROM audit_log WHERE action='reversal'")) == 1)
    check("and the books still balance afterwards",
          val("SELECT COALESCE(SUM(amount_paisa),0) FROM ledger_entries") == "0"
          and 'data-ledger="balanced"' in ad.get("admin_ledger.php").text)

    print("\n=== security review, December 2026 ===")
    run_sql("DELETE FROM login_attempts")
    code_dir = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..")

    guess = User("01519000010", pw="guesspin2026", pin="314159")
    signup(guess, "Guess", "Target", "1234567010", "guess@test.com")
    login(guess)
    for _ in range(5):
        guess.post("profile.php", {"action": "pin", "current_pin": "000000",
                                   "new_pin": "271828", "confirm_pin": "271828"})
    check("five wrong PINs in the change PIN form freeze the account too",
          val("SELECT status FROM user WHERE phone='%s'" % guess.phone) == "frozen")

    keep = User("01519000011", pw="keeppass2026", pin="314159")
    signup(keep, "Keep", "Pass", "1234567011", "keep@test.com")
    login(keep)
    for _ in range(5):
        keep.post("profile.php", {"action": "password", "current_password": "not-it-at-all",
                                  "new_password": "stolen2026", "confirm_password": "stolen2026"})
    keep.post("profile.php", {"action": "password", "current_password": keep.pw,
                              "new_password": "stolen2026", "confirm_password": "stolen2026"})
    check("after five wrong current passwords even the right one has to wait",
          login(User(keep.phone, pw=keep.pw)).url.endswith("account.php"))
    keep.post("profile.php", {"action": "pin", "current_pin": keep.pin,
                              "new_pin": "271828", "confirm_pin": "271828"})
    keep.pin = "271828"
    seed_balance(keep.phone, 500)
    r = keep.post("send_money.php", {"receiver_phone": a.phone, "amount": "20", "pin": keep.pin})
    check("the right current PIN still changes the PIN", "receipt.php" in r.url, r.url)

    keep.post("send_money.php", {"receiver_phone": a.phone, "amount": "4321", "pin": keep.pin})
    refused = val("SELECT trx_id FROM transactions WHERE status='failed' AND amount=4321 ORDER BY id DESC LIMIT 1")
    login(a)
    check("the sender still sees a refused transfer and the reason",
          refused in keep.get("history.php").text and "480.00" in keep.get("receipt.php?id=" + refused).text)
    check("the receiver never sees it, because the reason holds the sender's balance",
          "receipt.php?id=" + refused not in a.get("history.php").text
          and "receipt.php?id=" + refused not in a.get("history.php?q=" + refused).text
          and "480.00" not in a.get("receipt.php?id=" + refused).text
          and a.get("receipt.php?id=" + refused).status_code == 404)
    r = a.post("support.php", {"message": "Disputing a transfer I never got.", "trx_id": refused})
    check("and cannot open a dispute about it", "not found in your history" in r.text)

    keep.post("send_money.php", {"receiver_phone": a.phone, "amount": "30", "pin": keep.pin,
                                 "note": '=HYPERLINK("http://evil.example","refund")'})
    cells = [c for row in csv.reader(a.get("statement.php?format=csv").text.splitlines()) for c in row]
    check("a note cannot become a formula in the statement file",
          any("HYPERLINK" in c for c in cells) and not [c for c in cells if c[:1] in ("=", "+", "-", "@")],
          [c for c in cells if c[:1] in ("=", "+", "-", "@")][:2])

    for target in ("/%09/evil.example", "/%0a/evil.example", "//evil.example", "/%5cevil.example"):
        r = fresh.get(BASE + "/language.php?to=en&back=" + target, allow_redirects=False)
        check("the language link stays on this site: " + target, r.headers.get("Location") == "index.php",
              repr(r.headers.get("Location")))
    r = fresh.get(BASE + "/language.php?to=en&back=%2Fhistory.php%3Fq%3Da%2520b", allow_redirects=False)
    check("and still returns to the page it came from", r.headers["Location"] == "/history.php?q=a%20b",
          r.headers["Location"])

    def tried(kind, who):
        return int(val("SELECT COUNT(*) FROM login_attempts WHERE kind='%s' AND identifier='%s'" % (kind, who)))
    run_sql("DELETE FROM login_attempts")
    for kind, page, who, form in (
            ("login", "login.php", b.phone, {"Phone": b.phone, "Password": "wrong-guess"}),
            ("admin", "admin_login.php", "admin", {"username": "admin", "password": "wrong-guess"})):
        guessers = [User(who) for _ in range(16)]
        race([(g, page, g.form(page, form)) for g in guessers])
        check("sixteen %s guesses at once still get only five tries" % kind, tried(kind, who) <= 5, tried(kind, who))
    run_sql("DELETE FROM login_attempts")

    seed_balance(keep.phone, 500)
    a.post("requests.php", {"action": "request", "from_phone": keep.phone, "amount": "55", "note": "race"})
    rid = val("SELECT id FROM money_requests WHERE payer_phone='%s' ORDER BY id DESC LIMIT 1" % keep.phone)
    form = a.form("requests.php", {"action": "cancel", "request_id": rid})
    paying = threading.Thread(target=run_sql, args=(
        "START TRANSACTION; UPDATE money_requests SET status='paid' WHERE id=%s; DO SLEEP(2); COMMIT;" % rid,))
    paying.start()
    time.sleep(0.7)
    a.s.post(BASE + "/requests.php", data=form)
    paying.join()
    check("cancelling a request while it is being paid leaves it paid",
          val("SELECT status FROM money_requests WHERE id=%s" % rid) == "paid")

    old_admin = User("admin")
    old_admin.post("admin_login.php", {"username": "admin", "password": "admin123"})
    check("an admin session works to begin with",
          old_admin.s.get(BASE + "/admin_users.php", allow_redirects=False).status_code == 200)
    run_sql("UPDATE admin SET password_hash=CONCAT(password_hash, 'x') WHERE username='admin'")
    check("a new admin password ends the sessions opened with the old one",
          old_admin.s.get(BASE + "/admin_users.php", allow_redirects=False).status_code == 302)
    run_sql("UPDATE admin SET password_hash=TRIM(TRAILING 'x' FROM password_hash) WHERE username='admin'")

    with open(os.path.join(code_dir, "tools", "seed_demo.php"), encoding="utf-8") as fh:
        seeded = set(re.findall(r"^    '(01\d{9})' => \['", fh.read(), re.M))
    with open(os.path.join(code_dir, "config", "config.php"), encoding="utf-8") as fh:
        listed = fh.read().split("DEMO_ACCOUNTS", 1)[-1].split("];", 1)[0]
    check("every seeded demo account is on the protected list",
          len(seeded) == 12 and seeded == set(re.findall(r"01\d{9}", listed)))

    demo = User("01700000001", pw="demo1234", pin="482915")
    signup(demo, "Demo", "Wallet", "1234567012", "demo@test.com")
    login(demo)
    seed_balance(demo.phone, 1000)
    before = db("SELECT password_hash, pin_hash, email, daily_limit FROM user WHERE phone='%s'" % demo.phone)
    demo.post("profile.php", {"action": "password", "current_password": demo.pw,
                              "new_password": "takenover2026", "confirm_password": "takenover2026"})
    demo.post("profile.php", {"action": "pin", "current_pin": demo.pin, "new_pin": "271828", "confirm_pin": "271828"})
    demo.post("profile.php", {"action": "details", "email": "rude@test.com", "avatar_color": "#1E3A63"})
    r = demo.post("profile.php", {"action": "limit", "daily_limit": "1000", "pin": demo.pin})
    check("a visitor cannot change the shared demo account",
          db("SELECT password_hash, pin_hash, email, daily_limit FROM user WHERE phone='%s'" % demo.phone) == before
          and "shared demo" in r.text)
    for _ in range(6):
        demo.post("send_money.php", {"receiver_phone": b.phone, "amount": "10", "pin": "000000"})
    check("or freeze it with wrong PINs", val("SELECT status FROM user WHERE phone='%s'" % demo.phone) == "active")
    for _ in range(6):
        login(User(demo.phone, pw="wrong-guess"))
    check("or lock the next visitor out of it",
          login(User(demo.phone, pw=demo.pw)).url.endswith("account.php"))
    html = demo.get("profile.php").text
    check("the shared demo does not show one visitor's address to the next",
          "Recent sign ins" in html and "127.0.0.1" not in html and "::1" not in html)
    run_sql("DELETE FROM login_attempts")
    fresh_demo = User(demo.phone)
    fresh_demo.post("reset_password.php", {"Phone": demo.phone, "Nid": "1234567012", "Dob": "1999-05-05"})
    check("and its password cannot be reset", val("SELECT COUNT(*) FROM otp_codes WHERE phone='%s'" % demo.phone) == "0")

    english_month = re.compile(r"\b(Jan|Feb|Mar|Apr|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\b")
    b.s.cookies.set("tkl_lang", "bn")
    for page in ("insights.php", "history.php", "statement.php", "profile.php", "pay_bill.php", "water_bills.php"):
        seen = english_month.findall(re.sub(r'<[^>]*>', ' ', b.get(page).text))
        check("Bangla %s has no English month" % page, not seen, seen[:3])
    b.s.cookies.set("tkl_lang", "en")

    php = shutil.which("php") or r"C:\xampp\php\php.exe"
    if os.path.isfile(os.path.join(code_dir, "config", "local.php")) or not os.path.isfile(php):
        print("  skip the debug switch: needs php and no config/local.php")
    else:
        def debug(**env):
            clean = {k: v for k, v in os.environ.items() if not k.startswith("TKL_")}
            return subprocess.run([php, "-r", "require 'config/config.php'; echo APP_DEBUG ? 'on' : 'off';"],
                                  cwd=code_dir, env=dict(clean, **env), capture_output=True, text=True).stdout
        def months(day, n):
            code = ("require 'config/config.php'; require 'config/helpers.php';"
                    "echo implode(',', array_map(fn($t) => date('Y-m', $t), last_months(%d, strtotime('%s'))));" % (n, day))
            return subprocess.run([php, "-r", code], cwd=code_dir, capture_output=True, text=True).stdout
        for day in ("2026-12-31", "2027-03-30"):
            got = months(day, 12).split(",")
            check("no month is skipped or repeated on %s" % day, len(set(got)) == 12 and got[0] == day[:7], got)

        check("debug output is on for a bare local copy", debug() == "on", debug())
        check("and off once the environment names a database", debug(TKL_DB_HOST="db.example") == "off")
        check("TKL_DEBUG=false really means off", debug(TKL_DEBUG="false") == "off")
        check("TKL_DEBUG=1 turns it on", debug(TKL_DB_HOST="db.example", TKL_DEBUG="1") == "on")

    print("\n" + "=" * 62)
    print("  %d passed, %d failed" % (len(PASS), len(FAIL)))
    if FAIL:
        for f in FAIL:
            print("   FAILED: " + f)
    print("=" * 62)
    return 1 if FAIL else 0


if __name__ == "__main__":
    sys.exit(main())
