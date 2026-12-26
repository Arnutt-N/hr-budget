# -*- coding: utf-8 -*-
"""Provincial justice offices named in the transfer tables of the budget reports.

The codes are the ones migration 123 gave the offices. A report names an office as
"สยจ.ยะลา", "จังหวัดยะลา" or "สำนักงานยุติธรรมจังหวัดยะลา"; code_for() accepts the
three forms and returns None for any other text, so an item description that only
mentions a province is never read as an office.
"""
import re

OFFICE_CODE = {
    "อำนาจเจริญ": "OPS-JP-ACR",
    "อ่างทอง": "OPS-JP-ATG",
    "พระนครศรีอยุธยา": "OPS-JP-AYA",
    "บึงกาฬ": "OPS-JP-BKN",
    "บุรีรัมย์": "OPS-JP-BRM",
    "บุรีรัมย์ สาขานางรอง": "OPS-JP-BRM-NANGRONG",
    "ชลบุรี": "OPS-JP-CBI",
    "ฉะเชิงเทรา": "OPS-JP-CCO",
    "เชียงใหม่": "OPS-JP-CMI",
    "ชัยนาท": "OPS-JP-CNT",
    "ชัยภูมิ": "OPS-JP-CPM",
    "ชุมพร": "OPS-JP-CPN",
    "เชียงราย": "OPS-JP-CRI",
    "เชียงราย สาขาเทิง": "OPS-JP-CRI-THOENG",
    "จันทบุรี": "OPS-JP-CTI",
    "กระบี่": "OPS-JP-KBI",
    "ขอนแก่น": "OPS-JP-KKN",
    "กำแพงเพชร": "OPS-JP-KPT",
    "กาญจนบุรี": "OPS-JP-KRI",
    "กาญจนบุรี สาขาทองผาภูมิ": "OPS-JP-KRI-THONGPHAPHUM",
    "กาฬสินธุ์": "OPS-JP-KSN",
    "เลย": "OPS-JP-LEI",
    "ลำปาง": "OPS-JP-LPG",
    "ลำพูน": "OPS-JP-LPN",
    "ลพบุรี": "OPS-JP-LRI",
    "มุกดาหาร": "OPS-JP-MDH",
    "มหาสารคาม": "OPS-JP-MKM",
    "แม่ฮ่องสอน": "OPS-JP-MSN",
    "น่าน": "OPS-JP-NAN",
    "นนทบุรี": "OPS-JP-NBI",
    "หนองบัวลำภู": "OPS-JP-NBP",
    "หนองคาย": "OPS-JP-NKI",
    "นครราชสีมา": "OPS-JP-NMA",
    "นครพนม": "OPS-JP-NPM",
    "นครปฐม": "OPS-JP-NPT",
    "นครศรีธรรมราช": "OPS-JP-NST",
    "นครสวรรค์": "OPS-JP-NSW",
    "นราธิวาส": "OPS-JP-NWT",
    "นครนายก": "OPS-JP-NYK",
    "เพชรบุรี": "OPS-JP-PBI",
    "เพชรบูรณ์": "OPS-JP-PBN",
    "เพชรบูรณ์ สาขาหล่มสัก": "OPS-JP-PBN-LOMSAK",
    "พิจิตร": "OPS-JP-PCT",
    "ประจวบคีรีขันธ์": "OPS-JP-PKN",
    "ภูเก็ต": "OPS-JP-PKT",
    "พัทลุง": "OPS-JP-PLG",
    "พิษณุโลก": "OPS-JP-PLK",
    "พังงา": "OPS-JP-PNA",
    "แพร่": "OPS-JP-PRE",
    "ปราจีนบุรี": "OPS-JP-PRI",
    "ปัตตานี": "OPS-JP-PTN",
    "ปทุมธานี": "OPS-JP-PTT",
    "พะเยา": "OPS-JP-PYO",
    "ราชบุรี": "OPS-JP-RBR",
    "ร้อยเอ็ด": "OPS-JP-RET",
    "ระนอง": "OPS-JP-RNG",
    "ระยอง": "OPS-JP-RYG",
    "สระบุรี": "OPS-JP-SBR",
    "สงขลา": "OPS-JP-SKA",
    "สมุทรสงคราม": "OPS-JP-SKM",
    "สมุทรสาคร": "OPS-JP-SKN",
    "สระแก้ว": "OPS-JP-SKW",
    "สิงห์บุรี": "OPS-JP-SNI",
    "สกลนคร": "OPS-JP-SNK",
    "สุพรรณบุรี": "OPS-JP-SPB",
    "สมุทรปราการ": "OPS-JP-SPN",
    "สุราษฎร์ธานี": "OPS-JP-SRI",
    "สุรินทร์": "OPS-JP-SRN",
    "ศรีสะเกษ": "OPS-JP-SSK",
    "สุโขทัย": "OPS-JP-STI",
    "สตูล": "OPS-JP-STN",
    "ตาก": "OPS-JP-TAK",
    "ตรัง": "OPS-JP-TRG",
    "ตราด": "OPS-JP-TRT",
    "อุบลราชธานี": "OPS-JP-UBN",
    "อุดรธานี": "OPS-JP-UDN",
    "อุตรดิตถ์": "OPS-JP-UTI",
    "อุทัยธานี": "OPS-JP-UTT",
    "ยะลา": "OPS-JP-YLA",
    "ยะลา สาขาเบตง": "OPS-JP-YLA-BETONG",
    "ยโสธร": "OPS-JP-YST",
}

# Spellings found in the reports.
SPELLING = {
    "อุทัธานี": "อุทัยธานี",
}

_OFFICE_RE = re.compile(
    r"^-?\s*(?:อำเภอ\S+\s*)?(?:สำนักงานยุติธรรมจังหวัด|สยจ\s*\.|จังหวัด)\s*(\S+)"
    r"(?:\s*(สาขา\s*\S+))?\s*$"
)


def code_for(name: str) -> str | None:
    """Office code for a row name, or None when the row is not an office."""
    match = _OFFICE_RE.match(name.strip())
    if not match:
        return None
    province = SPELLING.get(match.group(1), match.group(1))
    branch = re.sub(r"\s+", "", match.group(2) or "")
    # A branch without its own code is part of its provincial office.
    return OFFICE_CODE.get(f"{province} {branch}") or OFFICE_CODE.get(province)
