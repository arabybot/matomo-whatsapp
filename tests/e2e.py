#!/usr/bin/env python3
"""Installs a real Matomo in Docker and sends its messages to a stand-in for ArabyBot's API.

    python3 tests/e2e.py 6.0
"""
import http.server
import json
import re
import sys
import threading
import urllib.request

import matomo
from matomo import check, console

KEY = "abk_test_0123456789"
PROVIDER = "WhatsApp (ArabyBot)"
asked, answers, templates = [], [], []


class ArabyBot(http.server.BaseHTTPRequestHandler):
    def do_GET(self):
        self.take({})
        self.answer(200, {"success": True, "templates": templates}) if self.headers["Authorization"] == f"Bearer {KEY}" \
            else self.answer(401, {"success": False, "error_code": "INVALID_KEY", "message": "المفتاح غير صحيح.", "message_en": "The key is wrong."})

    def do_POST(self):
        self.take(json.loads(self.rfile.read(int(self.headers["Content-Length"]))))
        self.answer(*(answers.pop(0) if answers else (200, {"success": True, "id": "m1", "status": "accepted"})))

    def take(self, body):
        asked.append({"path": self.path, "key": self.headers["Authorization"], "type": self.headers["Content-Type"], **body})

    def answer(self, status, body):
        data = json.dumps(body).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def log_message(self, *_):
        pass


def sent():
    new = asked[:]
    asked.clear()
    return new


def refused(answer):
    return answer.get("message", "") if answer.get("result") == "error" else ""


server = http.server.ThreadingHTTPServer(("0.0.0.0", 0), ArabyBot)
threading.Thread(target=server.serve_forever, daemon=True).start()

sara = matomo.start(sys.argv[1] if len(sys.argv) > 1 else "latest", "WhatsAppReports")
matomo.config("WhatsAppReports", api=f"http://host.docker.internal:{server.server_port}/api/v1")
save = lambda **fields: sara.api("MobileMessaging.setSMSAPICredential", provider=PROVIDER, **{f"credentials[{k}]": v for k, v in fields.items()})

# The settings
answer = save(apiKey="")
check("no key is refused", "Enter the ArabyBot send key" in refused(answer) and not sent(), answer)
answer = save(apiKey="abk_wrong")
check("a wrong key is refused, with the reason", "401. The key is wrong." in refused(answer), answer)
answer = save(apiKey=KEY)
check("a missing template is named", "no template named matomo_report in the language en" in refused(answer), answer)
templates.append({"name": "matomo_report", "language": "en", "status": "PENDING"})
answer = save(apiKey=KEY)
check("a template in review is named", "has not approved the template matomo_report (en)" in refused(answer), answer)
templates.append({"name": "matomo_report", "language": "fr", "status": "APPROVED"})
templates[0]["status"] = "APPROVED"
sent()
answer = save(apiKey=KEY)
new = sent()
check("the right key is saved", not refused(answer) and new[0]["path"] == "/api/v1/templates" and new[0]["key"] == f"Bearer {KEY}", (answer, new))
answer = sara.api("MobileMessaging.getCreditLeft")
check("the page says what is connected", "matomo_report (en)" in str(answer), answer)
sent()

# The person's phone
answer = sara.api("MobileMessaging.addPhoneNumber", phoneNumber="+20 100 123 4567")
new = sent()
check("the code that confirms a phone arrives", len(new) == 1 and new[0]["path"] == "/api/v1/messages/template" and new[0]["to"] == "201001234567"
      and new[0]["template"] == "matomo_report" and new[0]["language"] == "en" and new[0]["variables"][0] == "Matomo"
      and "application/json" in new[0]["type"] and "from" not in new[0], (answer, new))
code = re.search(r"\b(?=\w*\d|\w{6}\b)[a-z0-9]{5,6}\b", new[0]["variables"][1].split("To validate")[0].replace("Code is", ""))
check("the message carries a code", code, new)
answer = sara.api("MobileMessaging.validatePhoneNumber", phoneNumber="+201001234567", verificationCode=code[0])
check("the code confirms the phone", answer.get("value") is True, answer)

# A scheduled report
for n in range(3):
    urllib.request.urlopen(f"{matomo.SITE}/matomo.php?idsite=1&rec=1&url=https://shop.example.org/{n}&_id=000000000000000{n}&rand={n}", timeout=30).read()
answer = sara.api("ScheduledReports.addReport", idSite=1, description="Shop & café every day", period="day", hour=8, reportType="mobile",
                  reportFormat="sms", **{"reports[0]": "MultiSites_getOne", "parameters[phoneNumbers][0]": "+201001234567"})
report = answer.get("value")
check("a report to the phone is made", report, answer)
sent()


def send():
    return sara.api("ScheduledReports.sendReport", idReport=report, date="today", force=1)


answer = send()
new = sent()
print("  ", new)
check("the report arrives", len(new) == 1 and new[0]["to"] == "201001234567" and "3" in new[0]["variables"][1], (answer, new))
check("on one line, without HTML", not re.search(r"[\n\t]|  |&amp;|<", "".join(new[0]["variables"])), new)
first = new[0]["reference"]
send()
new = sent()
check("the next report has a reference of its own", len(new) == 1 and new[0]["reference"] != first and len(first) <= 100, (first, new))

# When the API does not take it
answers[:] = [(503, {"success": False, "error_code": "TRY_AGAIN", "message": "مشغول", "message_en": "Busy"}), (200, {"status": "accepted"})]
answer = send()
new = sent()
check("a busy answer is tried again as the same message", len(new) == 2 and new[0] == new[1], (answer, new))
answers[:] = [(202, {"status": "uncertain"})]
answer = send()
new = sent()
check("an uncertain message is not sent twice", len(new) == 1, (answer, new))
answers[:] = [(409, {"success": False, "error_code": "OPTED_OUT", "message": "أوقف العميل هذه الرسائل", "message_en": "The customer turned these messages off"})]
answer = send()
new = sent()
check("a refusal is not repeated, and its reason is shown", len(new) == 1 and "409. The customer turned these messages off" in str(answer), (answer, new))
check("the key is never in the answer", KEY not in str(answer), answer)

# Another template, language and number
answer = save(apiKey=KEY, template="matomo_report", language="fr", **{"from": "+20 155 000 1111"})
new = sent()
check("the templates of that number are read", new[0]["path"] == "/api/v1/templates?from=201550001111", (answer, new))
send()
new = sent()
check("messages leave from that number, in that language", new[0]["from"] == "201550001111" and new[0]["language"] == "fr", new)

# The page itself
sara.web.addheaders = [("Accept-Language", "en")]
page = urllib.request.urlopen(urllib.request.Request(f"{matomo.SITE}/index.php", (
    f"module=API&method=MobileMessaging.getSMSProvider&format=json&token_auth={sara.token}").encode()), timeout=60).read().decode()
check("the chosen provider is ArabyBot", PROVIDER in page, page)
console("plugin:deactivate", "WhatsAppReports")
check("Matomo works after the plugin is turned off", "value" in str(sara.api("API.getMatomoVersion")))
print("all good on Matomo", sara.api("API.getMatomoVersion")["value"])
