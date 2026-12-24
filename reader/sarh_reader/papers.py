"""The papers we read. Each is two Pydantic models with the same fields:

- what the provider must return: every field, as text exactly as written, "" when blank;
- the checked one: the same text tidied (digits, dates, spaces) and held to its format.

The provider is never shown the formats. A model told "exactly 12 digits" can invent the
missing one; told nothing, it copies the 11 that are there and the driver is asked.
"""

import re
import unicodedata
from datetime import date
from typing import Annotated, Any, Literal

from pydantic import AfterValidator, BaseModel, BeforeValidator, ConfigDict, Field, ValidationError, create_model

# ---- Tidying ---------------------------------------------------------------------------

SEPARATORS = re.compile(r"[\s\-_./\\،,ـ]+")
BLANK = re.compile(r"^[\s\-_./\\،,ـ—–]*$")


def latin_digits(value: str) -> str:
    """٠-٩ and ۰-۹ to 0-9. The forms mix both, sometimes in one value."""
    return "".join(str(unicodedata.digit(c)) if c.isdigit() and not c.isascii() else c for c in value)


def tidy(value: Any) -> str:
    """One line, no direction marks; a dash or a slash on its own means "nothing"."""
    text = "".join(c for c in str(value or "") if unicodedata.category(c) != "Cf")
    text = " ".join(latin_digits(text).split())
    return "" if BLANK.match(text) else text


def code(value: Any) -> str:
    return SEPARATORS.sub("", tidy(value)).upper()


def iso_date(value: Any) -> str:
    """Day first, as Iraqi papers write it, or year first. Anything else stays as written."""
    text = tidy(value)
    parts = [int(part) for part in re.findall(r"\d+", text)]
    if len(parts) != 3:
        return text
    if parts[0] > 31:
        year, month, day = parts
    else:
        day, month, year = parts
    if month > 12 >= day:
        day, month = month, day
    try:
        return date(year, month, day).isoformat() if year > 1900 else text
    except ValueError:
        return text


def reference(value: Any) -> str:
    """A document's number. "12/26" and "1226" are two numbers, so its signs stay."""
    return tidy(value).replace(" ", "").upper()


def seal_list(value: Any) -> str:
    """Seal numbers with one space between them, however they were separated."""
    return " ".join(part for part in re.split(r"[\s,،;؛/\\|+]+", tidy(value)) if any(c.isdigit() for c in part))


# ---- Formats ---------------------------------------------------------------------------


def matches(pattern: str):
    compiled = re.compile(pattern)

    def check(value: str) -> str:
        if value and not compiled.fullmatch(value):
            raise ValueError("format")
        return value

    return AfterValidator(check)


Text = Annotated[str, BeforeValidator(tidy)]
Name = Annotated[str, BeforeValidator(tidy), matches(r"\D{3,}")]
Code = Annotated[str, BeforeValidator(code)]
Date = Annotated[str, BeforeValidator(iso_date), matches(r"\d{4}-\d{2}-\d{2}")]
NationalId = Annotated[str, BeforeValidator(code), matches(r"\d{12}")]
Phone = Annotated[str, BeforeValidator(code), matches(r"(?:\+?964|0)?7\d{9}")]
PlateNumber = Annotated[str, BeforeValidator(code), matches(r"\d{1,7}")]
PlateLetter = Annotated[str, BeforeValidator(code), matches(r"[^\W\d_]{1,3}")]
PlateRegion = Annotated[str, BeforeValidator(code), matches(r"1[1-9]|2\d")]
Year = Annotated[str, BeforeValidator(code), matches(r"(?:19|20)\d{2}")]
# "34810", "34,810" or "34.81", with or without its unit. The application knows tons from kilograms.
Amount = Annotated[str, BeforeValidator(tidy), matches(r"\D*\d[\d,.٫٬ ]*\D*")]
Reference = Annotated[str, BeforeValidator(reference)]
Seals = Annotated[str, BeforeValidator(seal_list)]
# The world standard since 1981: 17 signs, never I, O or Q.
Chassis = Annotated[str, BeforeValidator(code), matches(r"[A-HJ-NPR-Z0-9]{17}")]

Problem = Literal["missing", "unreadable", "check"]


class Paper(BaseModel):
    """A checked paper."""

    model_config = ConfigDict(extra="forbid")


class DriverForm(Paper):
    """استمارة معلومات السائق: the form of about 24 rows drivers fill in."""

    full_name: Name = Field(description="الاسم الرباعي واللقب: the driver's own name")
    birth_date: Date = Field(description="تاريخ الولادة")
    birth_place: Text = Field(description="محل الولادة")
    governorate: Text = Field(description="المحافظة")
    neighbourhood: Text = Field(description="محلة / زقاق / دار")
    address: Text = Field(description="العنوان: محافظة / منطقة / أقرب نقطة دالة")
    ration_card_no: Code = Field(description="رقم البطاقة التموينية")
    national_id: NationalId = Field(description="رقم البطاقة الموحدة، أو رقم الجنسية")
    national_id_issuer: Text = Field(description="جهة إصدار الموحدة أو الهوية")
    civil_register: Text = Field(description="السجل / الصحيفة")
    mother_name: Name = Field(description="اسم الأم الثلاثي")
    wife_name: Name = Field(description="اسم الزوجة الثلاثي")
    plate_number: PlateNumber = Field(description="رقم العجلة: only the long number, without the letter and the two-digit governorate code")
    plate_letter: PlateLetter = Field(description="رقم العجلة: only the letter")
    plate_region_code: PlateRegion = Field(description="رقم العجلة: only the short governorate code (العائدية), usually two digits")
    make: Text = Field(description="نوع العجلة")
    colour: Text = Field(description="لون العجلة")
    model_year: Year = Field(description="موديل العجلة: the year")
    owner_name: Name = Field(description="اسم مالك العجلة، أو اسم المالك في السنوية. Often not the driver")
    chassis_no: Chassis = Field(description="رقم الشاصي")
    registration_no: Code = Field(description="رقم السنوية")
    registration_expires_on: Date = Field(description="تاريخ انتهاء السنوية")
    phone: Phone = Field(description="رقم الهاتف")
    residence_address: Text = Field(description="عنوان السكن")
    residence_card_no: Code = Field(description="رقم بطاقة السكن")
    residence_card_issuer: Text = Field(description="جهة إصدار بطاقة السكن")


class DrivingLicence(Paper):
    """إجازة السوق: an Iraqi driving licence."""

    licence_no: Code = Field(description="رقم الإجازة: the licence number")
    licence_class: Text = Field(description="صنف الإجازة: the class or classes")
    licence_expires_on: Date = Field(description="تاريخ النفاذ: the date the licence runs out")


class LoadingCertificate(Paper):
    """البوجر أو وصل التحميل: the certificate a manufacturer gives a truck driver after loading."""

    certificate_no: Reference = Field(description="رقم البوجر: the certificate's own number, usually printed or stamped at the top. On a government manifest (منافيست) it is the serial number printed at the foot of the form, never the serial of the border post")
    issued_on: Date = Field(description="تاريخ البوجر: the date of the certificate")
    driver_name: Text = Field(description="اسم السائق")
    plate: Text = Field(description="رقم السيارة: the truck's plate, as written")
    region: Text = Field(description="العائدية: the governorate of the plate")
    volume: Amount = Field(description="الحجم أو الوزن باللتر: litres, as written")
    weight: Amount = Field(description="الوزن الصافي: the net weight, as written, never the total or the empty weight beside it. When the paper has only one weight, that one, whatever its label")
    product: Text = Field(description="نوع المنتوج: the product and its grade")
    consignee: Text = Field(description="جهة المرسل إليها: who receives the load")
    seals: Seals = Field(description="أرقام السيلات: every seal number, separated by commas")
    left_at: Text = Field(description="وقت المغادرة: the time the truck left, only when written")


class WeighSlip(Paper):
    """القبان: the slip a factory's weighbridge prints for a loaded truck, with its empty, total and net weight."""

    slip_no: Reference = Field(description="رقم البطاقة أو رقم الوصل: the slip's own number")
    weighed_on: Date = Field(description="the date of the last weighing, beside the total weight; only the day, without the time")
    driver_name: Text = Field(description="اسم السائق")
    plate: Text = Field(description="رقم السيارة: the truck's plate, as written")
    empty: Amount = Field(description="الوزن الفارغ: the empty weight")
    total: Amount = Field(description="الوزن الكلي أو القائم: the weight of the loaded truck")
    net: Amount = Field(description="الوزن الصافي: the net weight, as printed. Never work it out")


# What a file cannot do without. Blank anywhere else is an answer: many have no wife's name.
REQUIRED: dict[type[Paper], frozenset[str]] = {
    DriverForm: frozenset(
        ["full_name", "birth_date", "governorate", "address", "national_id", "plate_number", "plate_letter",
         "plate_region_code", "make", "registration_no", "registration_expires_on"]
    ),
    DrivingLicence: frozenset(["licence_no", "licence_expires_on"]),
    LoadingCertificate: frozenset(["certificate_no", "issued_on", "weight"]),
    WeighSlip: frozenset(["net"]),
}

PAPERS: dict[str, type[Paper]] = {"driver_form": DriverForm, "driving_licence": DrivingLicence, "certificate": LoadingCertificate, "weigh_slip": WeighSlip}


def written(paper: type[Paper]) -> type[BaseModel]:
    """The model the provider fills in: plain text for every field, and nothing optional."""
    fields: dict[str, Any] = {name: (str, Field(description=info.description)) for name, info in paper.model_fields.items()}
    names = Literal[tuple(paper.model_fields)]  # type: ignore[valid-type]
    return create_model(
        f"Written{paper.__name__}",
        __config__=ConfigDict(extra="forbid"),
        is_this_paper=(bool, Field(description="false when the photo does not show this kind of paper")),
        unreadable=(list[names], Field(description="fields with writing you cannot read with certainty")),
        **fields,
    )


def check(paper: type[Paper], answer: BaseModel) -> tuple[dict[str, str], dict[str, Problem]]:
    """The tidied values, and for each doubtful field why the driver should look at it."""
    raw = {name: getattr(answer, name) for name in paper.model_fields}
    unreadable = set(getattr(answer, "unreadable"))
    problems: dict[str, Problem] = {}

    try:
        values = paper.model_validate(raw).model_dump()
    except ValidationError as error:
        wrong = {str(item["loc"][0]) for item in error.errors()}
        problems.update(dict.fromkeys(wrong, "check"))
        # The right fields still come back tidied; a wrong one as it was written.
        good = paper.model_validate({name: "" if name in wrong else value for name, value in raw.items()}).model_dump()
        values = {name: tidy(raw[name]) if name in wrong else good[name] for name in raw}

    for name in paper.model_fields:
        if name in unreadable:
            problems[name] = "unreadable"
        elif not values[name] and name in REQUIRED[paper]:
            problems[name] = "missing"

    return values, problems
