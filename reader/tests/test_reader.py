"""Every value here is invented. Never paste one from a real paper."""

import json
import threading
from http.server import BaseHTTPRequestHandler, HTTPServer

import pytest

from sarh_reader.__main__ import answer
from sarh_reader.papers import DriverForm, DrivingLicence, LoadingCertificate, WeighSlip, check, iso_date, written

FORM = {
    "full_name": "سائق تجريبي أول المثال", "birth_date": "٥ / ٥ / ١٩٨٥", "birth_place": "البصرة", "governorate": "البصرة / المثال",
    "neighbourhood": "م 100 / ز 10 / د 1", "address": "البصرة - شارع المثال", "ration_card_no": "٠٠٠٠٠١", "national_id": "١٠٠٠ 0000 ٠٠٠١",
    "national_id_issuer": "دائرة المثال", "civil_register": "/", "mother_name": "أم تجريبية أولى", "wife_name": "ــــ",
    "plate_number": "٩٠٠٠١", "plate_letter": "x", "plate_region_code": "١١", "make": "فولفو", "colour": "أبيض", "model_year": "٢٠٠١",
    "owner_name": "مالك تجريبي ثان", "chassis_no": "test0000000000001", "registration_no": "٠٠٠٠٠٠٩", "registration_expires_on": "2031/10/20",
    "phone": "٠٧٧٠ ٠٠٠ ٠٠٠١", "residence_address": "البصرة", "residence_card_no": "00001", "residence_card_issuer": "مكتب المثال",
}


def form(unreadable=(), **change):
    return written(DriverForm)(is_this_paper=True, unreadable=list(unreadable), **{**FORM, **change})


def test_a_good_form_comes_back_whole_and_tidy():
    values, problems = check(DriverForm, form())

    assert problems == {}
    assert set(values) == set(FORM)
    assert values["national_id"] == "100000000001"
    assert values["birth_date"] == "1985-05-05"
    assert values["registration_expires_on"] == "2031-10-20"
    assert values["phone"] == "07700000001"
    assert (values["plate_region_code"], values["plate_letter"], values["plate_number"]) == ("11", "X", "90001")
    assert values["chassis_no"] == "TEST0000000000001"
    assert values["civil_register"] == values["wife_name"] == ""


@pytest.mark.parametrize(
    ("change", "field", "problem"),
    [
        ({"national_id": "10000000001"}, "national_id", "check"),  # 11 digits
        ({"national_id": ""}, "national_id", "missing"),
        ({"chassis_no": "TEST000000000001"}, "chassis_no", "check"),  # 16 signs
        ({"chassis_no": "TESTO000000000001"}, "chassis_no", "check"),  # the letter O
        ({"plate_region_code": "40"}, "plate_region_code", "check"),
        ({"phone": "0770000001"}, "phone", "check"),
        ({"registration_expires_on": "31 / 2 / 2030"}, "registration_expires_on", "check"),
        ({"mother_name": "٥٥"}, "mother_name", "check"),
    ],
)
def test_a_mistake_marks_its_own_field_and_keeps_what_was_written(change, field, problem):
    values, problems = check(DriverForm, form(**change))

    assert problems == {field: problem}
    assert values["full_name"] == FORM["full_name"]
    assert values["plate_number"] == "90001"
    if field == "national_id" and problem == "check":
        assert values[field] == "10000000001"


def test_an_unreadable_field_is_asked_even_when_it_looks_right():
    assert check(DriverForm, form(["owner_name"]))[1] == {"owner_name": "unreadable"}


@pytest.mark.parametrize(
    ("text", "expected"),
    [("21/9/2027", "2027-09-21"), ("2027/9/21", "2027-09-21"), ("٣ - ٨ - ١٩٨٨", "1988-08-03"), ("9/21/2027", "2027-09-21"), ("2027", "2027"), ("", "")],
)
def test_dates(text, expected):
    assert iso_date(text) == expected


def test_the_provider_must_return_every_field_and_sees_no_format():
    schema = written(DriverForm).model_json_schema()

    assert set(schema["required"]) == {*FORM, "is_this_paper", "unreadable"}
    assert "pattern" not in json.dumps(schema)
    assert "12" not in json.dumps(schema)


class FakeApi(BaseHTTPRequestHandler):
    status = 200
    reply: dict = {}
    request: dict = {}

    def do_POST(self):
        FakeApi.request = json.loads(self.rfile.read(int(self.headers["Content-Length"])))
        body = json.dumps(FakeApi.reply).encode()
        self.send_response(FakeApi.status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *args):
        pass


@pytest.fixture
def ask(monkeypatch, tmp_path):
    """Runs the real SDK against a local stand-in for the provider."""
    server = HTTPServer(("127.0.0.1", 0), FakeApi)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    monkeypatch.setenv("ANTHROPIC_API_KEY", "test-key")
    monkeypatch.setenv("ANTHROPIC_BASE_URL", f"http://127.0.0.1:{server.server_port}")
    monkeypatch.setenv("NO_PROXY", "127.0.0.1")
    photo = tmp_path / "photo.jpg"
    photo.write_bytes(b"not a real photo")

    def run(content: dict | None, stop="end_turn", status=200, paper="driver_form"):
        FakeApi.status = status
        FakeApi.reply = {
            "id": "msg_1", "type": "message", "role": "assistant", "model": "test-model", "stop_reason": stop, "stop_sequence": None,
            "content": [] if content is None else [{"type": "text", "text": json.dumps(content, ensure_ascii=False)}],
            "usage": {"input_tokens": 10, "output_tokens": 20},
        }
        return answer({"paper": paper, "photo": str(photo), "media_type": "image/jpeg", "provider": "claude", "model": "test-model", "timeout": 5})

    yield run
    server.shutdown()


def test_claude_is_asked_for_the_whole_model(ask):
    result = ask(form(national_id="10000000001").model_dump())

    assert result["ok"] and result["found"]
    assert result["problems"] == {"national_id": "check"}
    assert (result["model"], result["input_tokens"]) == ("test-model", 10)
    sent = FakeApi.request
    assert set(sent["output_config"]["format"]["schema"]["required"]) == {*FORM, "is_this_paper", "unreadable"}
    assert sent["messages"][0]["content"][0]["source"]["media_type"] == "image/jpeg"


def test_a_licence(ask):
    result = ask({"is_this_paper": True, "unreadable": [], "licence_no": "test 1", "licence_class": "", "licence_expires_on": "١/٢/٢٠٣٠"}, paper="driving_licence")

    assert result["values"] == {"licence_no": "TEST1", "licence_class": "", "licence_expires_on": "2030-02-01"}
    assert result["problems"] == {}
    assert set(result["values"]) == set(DrivingLicence.model_fields)


def test_another_photo_is_not_a_form(ask):
    blank = {**dict.fromkeys(FORM, ""), "is_this_paper": False, "unreadable": []}
    assert ask(blank)["found"] is False


@pytest.mark.parametrize(
    ("content", "stop", "status", "retry"),
    [(None, "refusal", 200, False), (None, "schema_enforcement_failed", 200, True), (None, "end_turn", 401, False), (None, "end_turn", 400, False),
     ({"full_name": "x"}, "end_turn", 200, True)],
)
def test_no_usable_answer(ask, content, stop, status, retry):
    result = ask(content, stop, status)

    assert result["ok"] is False
    assert result["retry"] is retry


CERTIFICATE = {
    "certificate_no": "٧٠٠ / ٢٦ أ", "issued_on": "23/12/2026", "driver_name": "سائق تجريبي أول", "plate": "٩٠٠٠١", "region": "البصرة",
    "volume": "٣٤,٠٠٠ لتر", "weight": "34.81 طن", "product": "قير 60/70", "consignee": "شركة المثال", "seals": "٠٠١ - ٠٠٢، ٠٠٣ / 004", "left_at": "",
}


def certificate(**change):
    return written(LoadingCertificate)(is_this_paper=True, unreadable=[], **{**CERTIFICATE, **change})


def test_a_loading_certificate_keeps_its_number_and_separates_its_seals():
    values, problems = check(LoadingCertificate, certificate())

    assert problems == {}
    assert values["certificate_no"] == "700/26أ"
    assert values["issued_on"] == "2026-12-23"
    assert values["seals"] == "001 002 003 004"
    assert (values["weight"], values["volume"]) == ("34.81 طن", "34,000 لتر")


@pytest.mark.parametrize(
    ("change", "problems"),
    [
        ({"certificate_no": ""}, {"certificate_no": "missing"}),
        ({"weight": "—"}, {"weight": "missing"}),
        ({"weight": "34 / 35"}, {"weight": "check"}),
        ({"issued_on": "31/2/2026"}, {"issued_on": "check"}),
        ({"volume": "", "seals": "", "driver_name": ""}, {}),
    ],
)
def test_a_certificate_needs_a_number_a_date_and_a_weight(change, problems):
    assert check(LoadingCertificate, certificate(**change))[1] == problems


def weigh_slip(**change):
    slip = {"slip_no": "٤١٠٢", "weighed_on": "24/12/2026", "driver_name": "سائق تجريبي أول", "plate": "90001", "empty": "15,200", "total": "49,150", "net": "33,950"}
    return written(WeighSlip)(is_this_paper=True, unreadable=[], **{**slip, **change})


def test_a_weigh_slip_needs_only_its_net_weight():
    values, problems = check(WeighSlip, weigh_slip())
    assert problems == {}
    assert (values["slip_no"], values["net"]) == ("4102", "33,950")
    assert check(WeighSlip, weigh_slip(slip_no="", empty="", total=""))[1] == {}
    assert check(WeighSlip, weigh_slip(net=""))[1] == {"net": "missing"}
